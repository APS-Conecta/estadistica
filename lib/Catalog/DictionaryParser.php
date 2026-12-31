<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Catalog;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Rem\ZipDirectory;
use OCA\Estadistica\Xlsx\XlsxReader;

/**
 * A year's DICCIONARIO CODIGOS, read into what each código and column means.
 *
 * The dictionary is the REM planilla itself, one sheet per hoja (A01…A34,
 * P1…P13, B, B17, BM18, BM18A, D15, D16), with the código de prestación in column A of every row that
 * reports figures, and a literal «COL01», «COL02»… in the cell where each
 * figure goes. Measured on the 2017, 2020, 2023, 2025 and 2026 dictionaries
 * (design, 2026-09-28), and so these rules:
 *
 * - **A section** starts at a row with no código whose first text reads
 *   «SECCIÓN …» (or «SECCION …»): a row with one is a prestación («Sección de
 *   nervio…», B of 2017 and 2019). Hoja B writes none: there, the row that
 *   names the rows after the header or after a «Total» row is the section.
 * - **Its header** is the rows between that title and its first data row. The
 *   upper levels are merged blocks («RANGO ETARIO Y SEXO» over the age
 *   columns). It holds for the whole section, unless text appears again above
 *   the markers' own columns: that is a new header for the rows below it
 *   (2020 SP, P6 «B. …»).
 * - **A data row** carries a código in column A and at least one «COLnn»
 *   marker. In a hoja with no marker at all (B of 2017), one with a código and
 *   a text is a data row too, with no columns and no label for the metas.
 *   The prestación's label is the text to the left of the first
 *   marker, numbers included (A09's index «0», «1», «2»; B's FONASA code)
 *   except under a «TOTAL» heading, and
 *   a label merged down over several rows belongs to each («Reevaluación»
 *   beside «Normal (desde riesgo)»).
 * - **A group row** has text only to the left of the markers, between data
 *   rows or just above the first. It names the rows that follow, so
 *   04021101 and 04021102 read «Horario continuado › Médico/a» and «Sábado,
 *   Domingo o festivo › Médico/a». A «Total» row closes the group, so does the
 *   end of the group's own merged cell (B17 «III» over its ecografías), and
 *   text to the right of the markers is a note. A row with a number left of
 *   the markers and no «COLnn» is a prestación, not a group: the group above
 *   it holds (BM18A «NEUMOLOGÍA»).
 * - **A column's label** is the header text above its marker, one level per
 *   header row: «RANGO ETARIO Y SEXO › Menos de 7 meses › Hombres».
 * - **A código typed as a number** lost its leading zero in Excel (2026 SA:
 *   6900300 for 06900300), and REM códigos have at least eight characters, so
 *   a numeric one is padded back to eight.
 * - **A código listed twice** keeps its first row (2026 SA repeats two in A08).
 *   A row with a código and no marker is one DEIS lists as eliminated, and a
 *   row with markers and no código reports nothing: neither is a label.
 * - **A marker that contradicts the form** names no column, and its row keeps
 *   its label: a number the row writes twice, or a row typed beside its table
 *   (docs/adr/0015 lists them; HojaReader).
 *
 * Measured with these rules: no two códigos of a year share a label (2 in 2023
 * SA), at most 10 of ≈ 87,000 column labels are empty because the planilla
 * leaves the header cell blank (2025–2026 A04 §H.1), and 0–3 of the códigos
 * the REM rows carry have no label (2017, 2023, 2025, 2026 Serie A; 2026
 * Serie P: 0). The catalogue counts those as «sin descripción».
 *
 * Each entry also keeps where its figures sit: its row (fila) and, per
 * column, the sheet column of its marker (celdas). That is the layout a
 * planilla is read through (PlanillaReader).
 *
 * What the labels lose of a hoja (its titles, its order, its closed rows, its
 * totals) is read beside them: FormStructure. The labels are read as if a
 * closed row were a group row, as they always were, so the ones the metas use
 * do not change (P3 of 2027: «Asperger › Glaucoma»).
 *
 * @psalm-type Entry = array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<int, string>, fila: int, celdas: array<int, int>}
 * @psalm-import-type Hoja from FormStructure
 * @psalm-type Parsed = array{entries: list<Entry>, hojas: array<string, Hoja>, duplicates: int, unreadable: int, skippedSheets: int}
 */
final class DictionaryParser {
	/**
	 * A serie's dictionary DEIS ships inside the year's zip, as a workbook
	 * this app can read (2017 onward): «Diccionarios/DICCIONARIO CODIGOS
	 * SA_26_V1.2.xlsm», «DICCIONARIOS/SA-17_V1.5_CODIGOS.xlsm», «SP_20_V1.0
	 * CODIGOS.xlsm»… The serie's letters after the S (A, BM, BS, D or P) come
	 * before a two-digit year; 2017 writes BM without the S. 2009–2016 mostly ship
	 * BIFF .xls, which is not read: those years borrow their labels
	 * (Catalog).
	 */
	public const MEMBER = '~(?:^|/)diccionarios/(?:[^/]*[\s_-])?(?|s(a|bm|bs|d|p)|(bm))[-_ ]?\d{2}[^/]*\.xls[xm]$~i';

	/** A hoja of a serie: A01, A11a, A30AR, P1, B, B17, BM18A, D15. NOMBRE, Control and MACROS are not. */
	private const SHEET = '/^([APD]\d|B(M?\d|$))/i';

	/** estadistica_code.hoja's length: a longer sheet name cannot be stored, so it is skipped and counted. */
	public const HOJA_MAX = 16;

	/** Where one level of a label ends and the next begins. */
	public const SEPARATOR = ' › ';

	/**
	 * The dictionary of Serie $serie in the zip, or null when the zip has none
	 * this app can read.
	 *
	 * @return ?array{name: string, flags: int, method: int, crc: int, compressedSize: int, size: int, offset: int}
	 * @throws RefusedException the zip has two, and which one holds is not guessed
	 */
	public static function member(ZipDirectory $zip, string $serie): ?array {
		$matches = array_values(array_filter(
			$zip->members(),
			static fn (array $member): bool => preg_match(self::MEMBER, $member['name'], $match) === 1
				&& strtoupper($match[1]) === $serie,
		));

		if (count($matches) > 1) {
			throw new RefusedException(sprintf(
				'El ZIP trae más de un diccionario de la Serie %s (%s): no se sabe cuál usar.',
				$serie,
				implode(', ', array_map(static fn (array $member): string => self::fileName($member['name']), $matches)),
			));
		}

		return $matches[0] ?? null;
	}

	/**
	 * A member's file name, printable. Zip names are CP437 bytes and not
	 * flagged UTF-8 (research: «CαDIGOS»), and this one is shown to people.
	 */
	public static function fileName(string $member): string {
		return (string)preg_replace('/[^\x20-\x7E]/', '?', basename($member));
	}

	/**
	 * @return Parsed
	 * @throws RefusedException
	 */
	public static function parse(XlsxReader $xlsx): array {
		$entries = [];
		$readers = [];
		$duplicates = 0;
		$unreadable = 0;
		$skippedSheets = 0;

		foreach ($xlsx->sheets() as $hoja) {
			if (preg_match(self::SHEET, $hoja) !== 1) {
				continue;
			}
			if (mb_strlen($hoja) > self::HOJA_MAX) {
				$skippedSheets++;
				continue;
			}

			$reader = new HojaReader($xlsx, $hoja);
			foreach ($reader->secciones(closing: false) as $seccion) {
				foreach ($seccion['tablas'] as $tabla) {
					foreach ($tabla['filas'] as $fila) {
						$codigo = $fila['codigo'];
						if (!$fila['marked']) {
							continue;
						}
						if ($codigo === null) {
							// No código at all is DEIS's «reports nothing» row; text that
							// is not one is counted, so the catalogue can say so.
							$unreadable += $reader->unreadable($fila['fila']) ? 1 : 0;
							continue;
						}
						if (isset($entries[$codigo])) {
							$duplicates++;
							continue;
						}

						$celdas = self::celdas($fila['markers']);
						$entries[$codigo] = [
							'codigo' => $codigo,
							'hoja' => $hoja,
							'seccion' => $seccion['titulo'],
							'prestacion' => implode(self::SEPARATOR, $fila['niveles']),
							'columnas' => array_map(static fn (int $column): string => implode(self::SEPARATOR, $reader->heading($tabla['header'], $column)), $celdas),
							'fila' => $fila['fila'],
							'celdas' => $celdas,
						];
					}
				}
			}
			$readers[$hoja] = $reader;
		}

		if ($entries === []) {
			throw new RefusedException('El diccionario no trae ningún código con sus columnas: no tiene la forma de un DICCIONARIO CODIGOS del DEIS.');
		}

		return [
			'entries' => array_values($entries),
			'hojas' => FormStructure::read($readers, $entries),
			'duplicates' => $duplicates,
			'unreadable' => $unreadable,
			'skippedSheets' => $skippedSheets,
		];
	}

	/**
	 * @param array<int, int> $markers column → figure number
	 * @return array<int, int> figure number → column
	 */
	public static function celdas(array $markers): array {
		$celdas = array_flip($markers);
		ksort($celdas);

		return $celdas;
	}

	/** A label, not a figure: the dictionaries' «Total» rows carry formula zeros. */
	public static function isText(string $value): bool {
		return $value !== '' && !is_numeric($value);
	}

	/** Line breaks and runs of spaces inside a cell are layout, not meaning. */
	public static function clean(string $value): string {
		return trim((string)preg_replace('/\s+/u', ' ', $value));
	}
}
