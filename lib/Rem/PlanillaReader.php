<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Rem;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Xlsx\XlsxReader;

/**
 * The establishment's planilla: DEIS's own REM form (.xlsm or .xlsx) for one
 * serie and one month, read cell by cell through the diccionario of the
 * version it says it is (docs/adr/0010). Measured on DEIS's 2026 forms and
 * dictionaries, Series A and P (2026-11-05):
 *
 * - **The diccionario is the form with the código inserted as column A.** Every
 *   other cell sits one column to its right, row for row: 15,209 of 15,209
 *   Serie A labels and 2,794 of 2,795 Serie P ones read the same there (the
 *   other is a renamed P4 label, at the same address). So each figure is read
 *   one column left of its «COLnn» marker.
 * - **NOMBRE says who, when and which form**: the establishment's code one
 *   digit per cell in C3:H3, the month by name in B6, the year in B7, the
 *   version in A9 («Versión 1.2: Febrero 2026», as the dictionary's own A9
 *   writes it) and the serie in B17 («SERIE A»).
 * - **A row counts when one of its figures is not 0.** The form's totals are
 *   formulas, so every row it leaves untouched still carries zeros, and DEIS
 *   publishes no row without a figure (2026, both series). Such a row is not
 *   kept, and its cells read as sin informar. A blank cell is null, never 0,
 *   and so is a total whose cells are all blank: the 0 it shows was not
 *   written by anyone.
 *
 * Macros never run: only the workbook's XML is read (XlsxReader), so the
 * formulas count as the values Excel last saved, and vbaProject.bin is never
 * opened.
 *
 * @psalm-import-type Row from RemReader
 * @psalm-type Layout = array{name: string, entries: list<array{codigo: string, hoja: string, fila: int, celdas: array<int, int>}>}
 * @psalm-type Form = array{serie: string, anio: int, version: string, codigo: string, mes: ?int}
 * @psalm-type Planilla = array{serie: string, anio: int, mes: int, estab: int, rows: list<Row>}
 */
final class PlanillaReader {
	/** How a serie is named, «Serie BM»: a regex fragment. */
	public const SERIE = 'Serie (BM|BS|A|D|P)\b';

	private const NOT_A_FORM = 'El archivo no es un formulario REM del DEIS: su hoja NOMBRE no dice la serie (A, BM, BS, D o P), el año y la versión del formulario.';

	/**
	 * A formula's cell or range, with its sheet when it names another, quoted or
	 * not, also before the range's last cell: «F11», «F11:N11», «B!C60»,
	 * «B!AN1459:'B'!AN1460». A range is read on the sheet its first cell names.
	 */
	private const REFERENCE = '/(?:\'?\b([A-Z]\w*)\'?!)?(\$?)\b([A-Z]{1,3})(\$?)(\d+)(?::(?:\'?[A-Z]\w*\'?!)?(\$?)([A-Z]{1,3})(\$?)(\d+))?/';

	/** The rows and cells one planilla's formulas may make the reader look at. DEIS's largest 2027 form (SBS) needs 2.2 million. */
	private const MAX_LOOKS = 10_000_000;

	/** A file waiting for its version keeps it in `context`, 64 characters: «SBM_27_V», the version, a space and 32 of a hash. */
	private const MAX_VERSION = 20;

	/** How NOMBRE's A9 writes the form's version («Versión 1.2: Febrero 2026»). */
	private const VERSION = '/^Versi[oó]n (\d+(?:\.\d+)*)/iu';

	/** A file name that starts with a year and a month, «2027-01 …». */
	public const NAMED = '/^(20\d{2})-(0[1-9]|1[0-2])(?![^\W_])/';

	private const MONTHS = [
		'ENERO' => 1, 'FEBRERO' => 2, 'MARZO' => 3, 'ABRIL' => 4, 'MAYO' => 5, 'JUNIO' => 6,
		'JULIO' => 7, 'AGOSTO' => 8, 'SEPTIEMBRE' => 9, 'OCTUBRE' => 10, 'NOVIEMBRE' => 11, 'DICIEMBRE' => 12,
	];

	/**
	 * Which form a workbook's NOMBRE sheet says it is: serie (B17), year (B7)
	 * and version (A9), or null when it does not say them. With them, what it
	 * says of who filled it: the digits of codigo (C3:H3) and mes (B6), ''
	 * and null on DEIS's blank form.
	 *
	 * @return ?Form
	 */
	public static function form(XlsxReader $xlsx): ?array {
		if (!in_array('NOMBRE', $xlsx->sheets(), true)) {
			return null;
		}
		$rows = iterator_to_array($xlsx->rows('NOMBRE'));
		$cell = static fn (int $row, int $column): string => trim($rows[$row][$column] ?? '');

		if (preg_match('/^' . self::SERIE . '/i', $cell(17, 2), $serie) !== 1
			|| preg_match('/^20\d{2}$/', $cell(7, 2)) !== 1
			|| preg_match(self::VERSION, $cell(9, 1), $version) !== 1
			|| strlen($version[1]) > self::MAX_VERSION) {
			return null;
		}

		return [
			'serie' => strtoupper($serie[1]),
			'anio' => (int)$cell(7, 2),
			'version' => $version[1],
			'codigo' => implode('', array_map(static fn (int $column): string => $cell(3, $column), range(3, 8))),
			'mes' => self::MONTHS[mb_strtoupper($cell(6, 2))] ?? null,
		];
	}

	/** The month the name of the file $name says it is, or null when it does not start with one. */
	public static function namedMonth(string $name): ?int {
		return preg_match(self::NAMED, $name, $match) === 1 ? (int)$match[2] : null;
	}

	/**
	 * @param string $establishment the configured six-digit code, '' when there is none
	 * @param callable(int, string, string): ?Layout $layout the diccionario of (año, serie, versión), or null when this install holds none of that version
	 * @param string $name the file's name: one that starts with a month must be NOMBRE's
	 * @return ?Planilla null for DEIS's blank form, which nobody has filled: no code, no month and no figure
	 * @throws RefusedException the planilla is refused whole, with the Spanish reason
	 */
	public static function read(XlsxReader $xlsx, string $establishment, callable $layout, string $name = ''): ?array {
		$form = self::form($xlsx);
		if ($form === null) {
			throw new RefusedException(self::NOT_A_FORM);
		}
		['serie' => $serie, 'anio' => $anio, 'version' => $version, 'codigo' => $code, 'mes' => $mes] = $form;
		$dictionary = $layout($anio, $serie, $version);
		if ($code === '' && $mes === null && ($dictionary === null || self::rows($xlsx, $dictionary['entries'], 0, 0) === [])) {
			return null;
		}
		if (preg_match('/^\d{6}$/', $code) !== 1) {
			throw new RefusedException('La planilla no trae el código del establecimiento (hoja NOMBRE, un dígito en cada celda de C3 a H3).');
		}
		if ($establishment === '') {
			throw new RefusedException('No hay establecimiento configurado en esta instalación, así que ninguna planilla se puede leer como suya.');
		}
		if ($code !== $establishment) {
			throw new RefusedException(sprintf('La planilla es del establecimiento %s, no del configurado en esta instalación (%s).', $code, $establishment));
		}

		if ($mes === null) {
			throw new RefusedException('La planilla no dice su mes (hoja NOMBRE, celda B6).');
		}

		$named = self::namedMonth($name);
		if ($named !== null && $named !== $mes) {
			throw new RefusedException(sprintf(
				'La planilla dice %s, pero está guardada como %s.',
				mb_strtolower((string)array_search($mes, self::MONTHS, true)), mb_strtolower((string)array_search($named, self::MONTHS, true)),
			));
		}

		if ($dictionary === null) {
			throw new RefusedException(sprintf(
				'No hay diccionario de la versión %s del formulario de %d de la Serie %s, así que la planilla no se puede leer.',
				$version, $anio, $serie,
			));
		}

		return ['serie' => $serie, 'anio' => $anio, 'mes' => $mes, 'estab' => (int)$code, 'rows' => self::rows($xlsx, $dictionary['entries'], $mes, (int)$code)];
	}

	/**
	 * @param list<array{codigo: string, hoja: string, fila: int, celdas: array<int, int>}> $entries
	 * @return list<Row>
	 * @throws RefusedException
	 */
	private static function rows(XlsxReader $xlsx, array $entries, int $mes, int $estab): array {
		$byHoja = [];
		foreach ($entries as $entry) {
			$byHoja[$entry['hoja']][] = $entry;
		}

		$sheets = [];
		$sheet = static function (string $hoja) use ($xlsx, &$sheets): array {
			return $sheets[$hoja] ??= [iterator_to_array($xlsx->rows($hoja)), null];
		};
		// Parsed only for a sheet where a kept row shows a 0.
		$formulas = static function (string $hoja) use ($xlsx, &$sheets): array {
			return $sheets[$hoja][1] ??= $xlsx->formulas($hoja);
		};
		$known = [];
		$looked = 0;

		$rows = [];
		foreach ($byHoja as $hoja => $hojaEntries) {
			[$cells] = $sheet($hoja);
			foreach ($hojaEntries as $entry) {
				$figures = array_fill(1, RemReader::COLUMNS, null);
				$written = false;
				foreach ($entry['celdas'] as $col => $column) {
					$value = trim($cells[$entry['fila']][$column - 1] ?? '');
					if ($col <= RemReader::COLUMNS && is_numeric($value)) {
						$figures[$col] = $value;
						$written = $written || (float)$value !== 0.0;
					}
				}
				if ($written) {
					foreach ($entry['celdas'] as $col => $column) {
						if (!isset($figures[$col]) || (float)$figures[$col] !== 0.0) {
							continue;
						}
						$asked = [];
						if (self::blank($sheet, $formulas, $known, $asked, $looked, $hoja, $entry['fila'], $column - 1)) {
							// Nobody wrote anywhere it reaches, so that holds for every cell on the way.
							$known += $asked;
							$figures[$col] = null;
						}
					}
					$rows[] = [$mes, $estab, $entry['codigo'], ...array_values($figures)];
				}
			}
		}

		return $rows;
	}

	/**
	 * Whether nobody wrote in the cell: it is empty or, showing 0, it is a total
	 * of cells that nobody wrote in. A formula is never recalculated.
	 *
	 * @param callable(string): array{array<int, array<int, string>>, mixed} $sheet
	 * @param callable(string): array<int, array<int, array{string, int, int}>> $formulas
	 * @param array<string, bool> $known the answers that hold whichever cell is asked first
	 * @param array<string, true> $asked the cells this question has reached: one met again adds nothing, so a circular formula ends
	 * @param int $looked the rows and cells looked at so far in this planilla
	 * @throws RefusedException
	 */
	private static function blank(callable $sheet, callable $formulas, array &$known, array &$asked, int &$looked, string $hoja, int $row, int $column): bool {
		$key = "$hoja:$row:$column";
		if (isset($known[$key])) {
			return $known[$key];
		}
		if (isset($asked[$key])) {
			return true;
		}
		$asked[$key] = true;

		[$cells] = $sheet($hoja);
		$value = trim($cells[$row][$column] ?? '');
		if ($value !== '' && !(is_numeric($value) && (float)$value === 0.0)) {
			return $known[$key] = false;
		}
		$formula = $formulas($hoja)[$row][$column] ?? null;
		if ($formula === null) {
			return $known[$key] = $value === '';
		}

		[$text, $down, $right] = $formula;
		preg_match_all(self::REFERENCE, $text, $references, PREG_SET_ORDER);
		foreach ($references as $reference) {
			[, $other, $fixedColumn, $firstColumn, $fixedRow, $firstRow] = $reference;
			$from = [(int)$firstRow + ($fixedRow === '' ? $down : 0), XlsxReader::column($firstColumn) + ($fixedColumn === '' ? $right : 0)];
			$to = isset($reference[9])
				? [(int)$reference[9] + ($reference[8] === '' ? $down : 0), XlsxReader::column($reference[7]) + ($reference[6] === '' ? $right : 0)]
				: $from;
			$target = $other === '' ? $hoja : $other;
			[$targetCells] = $sheet($target);
			$targetFormulas = $formulas($target);
			// A range stops at the sheet's last row, however far the formula says it runs.
			$last = min($to[0], max(array_key_last($targetCells) ?? 0, array_key_last($targetFormulas) ?? 0));
			for ($r = $from[0]; $r <= $last; $r++) {
				self::look($looked);
				foreach (array_keys(($targetCells[$r] ?? []) + ($targetFormulas[$r] ?? [])) as $c) {
					self::look($looked);
					if ($c >= $from[1] && $c <= $to[1] && !self::blank($sheet, $formulas, $known, $asked, $looked, $target, $r, $c)) {
						return $known[$key] = false;
					}
				}
			}
		}

		// A formula of no cell at all is a figure the form itself writes.
		if ($references === []) {
			return $known[$key] = false;
		}

		// Not kept: a circular formula may still lead to a written cell.
		return true;
	}

	/** @throws RefusedException */
	private static function look(int &$looked): void {
		if (++$looked > self::MAX_LOOKS) {
			throw new RefusedException('Las fórmulas de la planilla hacen mirar más de 10.000.000 de filas y celdas, así que no se puede leer.');
		}
	}
}
