<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Form;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Rem\PlanillaReader;
use OCA\Estadistica\Xlsx\XlsxReader;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\ITempManager;

/**
 * The versiones de formulario this install holds (docs/adr/0012): DEIS's blank
 * form and its DICCIONARIO CODIGOS, kept in app data as published, with their
 * checksums. One folder per version, and its SHA256SUMS is written last, so a
 * folder without it is not held. A version is added, never replaced.
 *
 * A pair comes in only when both files say the same serie, year and version,
 * and every figure the diccionario points to sits on a row of the form with
 * the same text. The diccionario is the form with the código inserted as
 * column A, so each cell is compared one column apart. The form may add words
 * to a label (2027 SBM: «Toma de muestra de PAP o VPH»), never drop or change
 * the diccionario's.
 *
 * @psalm-type Identity = array{name: string, serie: string, anio: int, version: string}
 * @psalm-import-type Parsed from DictionaryParser
 */
class FormVersions {
	public const SERIES = ['A', 'BM', 'BS', 'D', 'P'];

	/** The name DEIS gives a form, without its extension: SA_27_V1.0, SBM_27_V1.0… */
	public const NAME = 'S(A|BM|BS|D|P)_(\d{2})_V(\d+(?:\.\d+)*)';

	private const FOLDER_PREFIX = 'form-';

	private const SUMS = 'SHA256SUMS';

	private IAppData $appData;

	public function __construct(
		IAppDataFactory $appDataFactory,
		private ITempManager $tempManager,
	) {
		$this->appData = $appDataFactory->get(Application::APP_ID);
	}

	public static function formFile(string $name): string {
		return $name . '.xlsm';
	}

	public static function dictionaryFile(string $name): string {
		return 'DICCIONARIO CODIGOS ' . $name . '.xlsm';
	}

	/**
	 * Keeps the pair, once checked. $name is the version they were published
	 * under.
	 *
	 * @return bool false when that version is already held, which changes nothing
	 * @throws RefusedException with the Spanish reason; nothing is stored
	 */
	public function add(string $name, string $formPath, string $dictionaryPath): bool {
		if ($this->holds($name)) {
			return false;
		}
		self::check($name, $formPath, $dictionaryPath);

		$folder = $this->folder($name) ?? $this->appData->newFolder(self::FOLDER_PREFIX . $name);
		$sums = '';
		foreach ([self::formFile($name) => $formPath, self::dictionaryFile($name) => $dictionaryPath] as $file => $path) {
			$content = (string)file_get_contents($path);
			$folder->newFile($file)->putContent($content);
			$sums .= hash('sha256', $content) . '  ' . $file . "\n";
		}
		$folder->newFile(self::SUMS)->putContent($sums);

		return true;
	}

	/** The name DEIS gives version $version of the form of $serie and $anio. */
	public static function nameOf(string $serie, int $anio, string $version): string {
		return sprintf('S%s_%02d_V%s', $serie, $anio % 100, $version);
	}

	/**
	 * Where the diccionario of $name puts each código's figures, or null when
	 * this install does not hold that version.
	 *
	 * @return ?array{name: string, entries: list<array{codigo: string, hoja: string, fila: int, celdas: array<int, int>}>}
	 * @throws RefusedException
	 */
	public function layout(string $name): ?array {
		return $this->holds($name) ? ['name' => self::dictionaryFile($name), 'entries' => $this->dictionary($name)['entries']] : null;
	}

	/**
	 * The diccionario of $name, a held version, read whole.
	 *
	 * @return Parsed
	 * @throws RefusedException
	 */
	public function dictionary(string $name): array {
		$path = (string)$this->tempManager->getTemporaryFile('.xlsm');
		try {
			file_put_contents($path, $this->folder($name)?->getFile(self::dictionaryFile($name))->getContent());

			return DictionaryParser::parse(XlsxReader::open($path));
		} finally {
			unlink($path);
		}
	}

	/** The blank form of $name, a held version, as DEIS published it. */
	public function form(string $name): string {
		return $this->appData->getFolder(self::FOLDER_PREFIX . $name)->getFile(self::formFile($name))->getContent();
	}

	public function holds(string $name): bool {
		return $this->folder($name)?->fileExists(self::SUMS) === true;
	}

	/**
	 * The newest version held of each serie, or null where there is none.
	 *
	 * @return list<array{serie: string, name: ?string, since: ?int}>
	 */
	public function inUse(): array {
		return array_map(function (string $serie): array {
			$name = $this->newest($serie);

			return [
				'serie' => $serie,
				'name' => $name,
				'since' => $name === null ? null : $this->folder($name)?->getFile(self::SUMS)->getMTime(),
			];
		}, self::SERIES);
	}

	/** @return list<string> the name of every version held */
	public function held(): array {
		$names = [];
		foreach ($this->appData->getDirectoryListing() as $folder) {
			$name = substr($folder->getName(), strlen(self::FOLDER_PREFIX));
			if (str_starts_with($folder->getName(), self::FOLDER_PREFIX) && $this->holds($name)) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/** The newest version held of $serie, of $anio alone when given, or null. */
	public function newest(string $serie, ?int $anio = null): ?string {
		$newest = null;
		foreach ($this->held() as $name) {
			$identity = self::identity($name);
			if ($identity['serie'] === $serie && ($anio === null || $identity['anio'] === $anio)
				&& ($newest === null || self::newer($name, $newest))) {
				$newest = $name;
			}
		}

		return $newest;
	}

	/** Whether $name is a later year, or a later version of the same year, than $than. */
	public static function newer(string $name, string $than): bool {
		$a = self::identity($name);
		$b = self::identity($than);

		return $a['anio'] === $b['anio'] ? version_compare($a['version'], $b['version'], '>') : $a['anio'] > $b['anio'];
	}

	/** @return Identity */
	public static function identity(string $name): array {
		preg_match('/^' . self::NAME . '$/', $name, $match);

		return ['name' => $name, 'serie' => $match[1], 'anio' => 2000 + (int)$match[2], 'version' => $match[3]];
	}

	/**
	 * @throws RefusedException
	 */
	private static function check(string $name, string $formPath, string $dictionaryPath): void {
		$form = XlsxReader::open($formPath);
		$dictionary = XlsxReader::open($dictionaryPath);

		foreach (['El formulario' => $form, 'El diccionario' => $dictionary] as $what => $workbook) {
			$says = self::says($workbook);
			if ($says !== $name) {
				throw new RefusedException(sprintf(
					'%s publicado como %s dice ser %s (hoja NOMBRE).',
					$what, $name, $says ?? 'ninguna versión de un formulario REM',
				));
			}
		}

		$byHoja = [];
		foreach (DictionaryParser::parse($dictionary)['entries'] as $entry) {
			$byHoja[$entry['hoja']][] = $entry;
		}
		foreach ($byHoja as $hoja => $entries) {
			$formRows = iterator_to_array($form->rows($hoja));
			$dictionaryRows = iterator_to_array($dictionary->rows($hoja));
			foreach ($entries as $entry) {
				$row = $entry['fila'];
				for ($column = 2; $column < min($entry['celdas'] ?: [0]); $column++) {
					if (!self::sameText($dictionaryRows[$row][$column] ?? '', $formRows[$row][$column - 1] ?? '')) {
						throw new RefusedException(sprintf(
							'El diccionario no calza con el formulario: en la hoja %s, fila %d, no dicen lo mismo.',
							$hoja, $row,
						));
					}
				}
			}
		}
	}

	/** The version a workbook's NOMBRE sheet says it is, as DEIS names it, or null. */
	private static function says(XlsxReader $workbook): ?string {
		$form = PlanillaReader::form($workbook);

		return $form === null ? null : self::nameOf($form['serie'], $form['anio'], $form['version']);
	}

	/** Both cells have no label, or the form's holds the diccionario's words, in order. */
	private static function sameText(string $dictionary, string $form): bool {
		$words = static function (string $value): array {
			$value = DictionaryParser::clean($value);

			return DictionaryParser::isText($value) ? explode(' ', $value) : [];
		};
		$wanted = $words($dictionary);
		$found = $words($form);
		if (($wanted === []) !== ($found === [])) {
			return false;
		}
		foreach ($found as $word) {
			if ($word === ($wanted[0] ?? null)) {
				array_shift($wanted);
			}
		}

		return $wanted === [];
	}

	private function folder(string $name): ?ISimpleFolder {
		try {
			return $this->appData->getFolder(self::FOLDER_PREFIX . $name);
		} catch (NotFoundException) {
			return null;
		}
	}
}
