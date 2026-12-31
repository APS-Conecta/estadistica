<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Catalog;

use OCA\Estadistica\Xlsx\XlsxReader;

/**
 * One hoja of a DICCIONARIO CODIGOS, read into its secciones, their tables
 * and their rows, by the rules DictionaryParser states.
 *
 * @psalm-type Line = array{fila: int, codigo: ?string, cerrada: bool, niveles: list<string>, marked: bool, markers: array<int, int>, nameColumn: int}
 * @psalm-type Tabla = array{header: list<int>, filas: list<Line>}
 * @psalm-type Seccion = array{titulo: string, fila: int, tablas: list<Tabla>}
 */
final class HojaReader {
	/** «COL01»; Serie BS of 2018 also writes «Col1», «col15» and «Col 35». */
	private const MARKER = '/^COL ?(\d{1,2})$/i';

	/** The word and the letter: «SECCIÓN A.1», «SECCION B2», «SECCIÓN:G.2». */
	public const SECTION_LETTER = 'SECCI[OÓ]N[\s:]*([A-Z](?:\.?\d+)*)';

	private const SECTION = '/^SECCI[OÓ]N\b.*$/iu';

	/** A sección may also start after other text, «B. ATENCIÓN DE ESPECIALIDADES SECCION B.1: …» (P6 until 2024): the colon after its letter tells it from a mention. */
	private const SECTION_WITHIN = '/^SECCI[OÓ]N\b.*$|\b' . self::SECTION_LETTER . '\s*:.*$/iu';

	/** The sheet's own title, above its first section: «REM-A03. APLICACIÓN Y RESULTADOS…». */
	private const TITLE = '/^REM[\s.-]/i';

	private const CODIGO = '/^[0-9A-Z]{6,16}$/i';

	private const TOTAL = '/^(sub)?total\b/i';

	/** @var array<int, array<int, string>> row → column → value */
	private array $cells;

	/** @var list<array{int, int, int, int}> */
	private array $merges;

	/** @var array<string, array{int, int}> "row:column" of every cell a merged range covers → the range's first cell, the only one that holds the value */
	private array $origins = [];

	/** @var array<int, array<int, true>> the cells filled with grey */
	private array $shaded;

	/** @var array<int, array<int, array{string, int, int}>> XlsxReader::formulas() */
	public readonly array $formulas;

	public function __construct(XlsxReader $xlsx, string $hoja) {
		$this->cells = iterator_to_array($xlsx->rows($hoja));
		$this->merges = $xlsx->merges($hoja);
		$this->shaded = $xlsx->shaded($hoja);
		$this->formulas = $xlsx->formulas($hoja);
		foreach ($this->merges as [$firstRow, $firstColumn, $lastRow, $lastColumn]) {
			for ($row = $firstRow; $row <= $lastRow; $row++) {
				for ($column = $firstColumn; $column <= $lastColumn; $column++) {
					$this->origins["$row:$column"] = [$firstRow, $firstColumn];
				}
			}
		}
	}

	/** The hoja's official title, or '' when it writes none (hoja B until 2024). */
	public function title(): string {
		foreach ($this->cells as $values) {
			[, $texts] = self::split($values);
			$first = reset($texts) ?: '';
			if (preg_match(self::SECTION, $first) === 1) {
				break;
			}
			if (preg_match(self::TITLE, $first) === 1) {
				return $first;
			}
		}

		return '';
	}

	public function value(int $row, int $column): string {
		return DictionaryParser::clean($this->cells[$row][$column] ?? '');
	}

	/** Whether column A of $row holds something that is not a código. */
	public function unreadable(int $row): bool {
		return trim($this->cells[$row][1] ?? '') !== '' && $this->codigo($row) === null;
	}

	/**
	 * The heading of $column under the header rows $header, by levels, top
	 * first. What a formula writes there is the workbook's own check, not a
	 * heading.
	 *
	 * @param list<int> $header
	 * @return list<string>
	 */
	public function heading(array $header, int $column): array {
		return self::levels(array_map(function (int $row) use ($column): string {
			[$first, $from] = $this->origins["$row:$column"] ?? [$row, $column];

			return isset($this->formulas[$first][$from]) ? '' : $this->at($row, $column);
		}, $header));
	}

	/**
	 * The hoja's secciones in order, each with its tables: a table is a header
	 * and the rows under it.
	 *
	 * $closing says whether a closed row, or one with a código and no mark, is
	 * told from a group row, and whether a sección may start after other text.
	 * The labels the metas use are read without it, so that they stay as they
	 * were stored (P3 of 2027: «Asperger › Glaucoma»).
	 *
	 * What DEIS's marks contradict is left out either way (docs/adr/0015): the
	 * markers of a line are the ones that name a column, and marked says
	 * whether the row carries any.
	 *
	 * @return list<Seccion>
	 */
	public function secciones(bool $closing): array {
		$sectionPattern = $closing ? self::SECTION_WITHIN : self::SECTION;
		$secciones = [];
		$seccion = ['titulo' => '', 'fila' => 0, 'tablas' => []];
		$filas = [];
		$title = false;
		$header = [];
		$collecting = true;
		$group = [];
		$groupRow = 0;
		$groupEnd = PHP_INT_MAX;
		$named = 0;
		/** @var list<int> $pending the rows with no text since the last one with marks: a total may have no name (A03 of 2027, over «Obesa») */
		$pending = [];
		// A hoja with no «SECCIÓN …» row (B) titles its sections like groups.
		$titled = array_filter($this->cells, function (array $values, int $row) use ($sectionPattern): bool {
			[$markers, $texts] = self::split($values);

			return $markers === [] && $this->codigo($row) === null && preg_match($sectionPattern, (string)reset($texts)) === 1;
		}, ARRAY_FILTER_USE_BOTH) !== [];
		// With no mark in the whole hoja (B of 2017), the código says which rows report figures.
		$unmarked = array_filter($this->cells, static fn (array $values): bool => self::split($values)[0] !== []) === [];
		$closed = true;
		/** @var array<int, true> $markerColumns the columns this section's markers sit in */
		$markerColumns = [];

		$endTable = function () use (&$seccion, &$filas, &$header, &$pending, &$collecting, $closing): void {
			if ($filas !== []) {
				if (array_filter(array_column($filas, 'codigo')) !== []) {
					$filas = array_map(static fn (array $fila): array => ['markers' => self::once($fila['markers'])] + $fila, $filas);
				} elseif ($header !== []) {
					// With no código, the marks may start past its first
					// columns (D15 E of 2027): its first cell says which name a row.
					$name = $this->corner($header[0])[1];
					$filas = array_map(static fn (array $fila): array => ['nameColumn' => min($name, $fila['nameColumn'])] + $fila, $filas);
				}
				$seccion['tablas'][] = ['header' => $header, 'filas' => $filas];
			} elseif ($collecting && $header !== [] && $seccion['titulo'] !== '' && $seccion['tablas'] === []) {
				$seccion['tablas'] = $this->unmarked($header, $closing);
			}
			$filas = [];
			$pending = [];
		};
		$startSection = static function (string $titulo, int $row) use (&$secciones, &$seccion, $endTable, $titled): void {
			$endTable();
			// Without titles, one with no row is the list of códigos DEIS keeps at the foot of B (2018, 2023).
			if ($seccion['tablas'] !== [] || ($titled && $seccion['titulo'] !== '')) {
				$secciones[] = $seccion;
			}
			$seccion = ['titulo' => $titulo, 'fila' => $row, 'tablas' => []];
		};

		foreach ($this->cells as $row => $values) {
			[$markers, $texts] = self::split($values);
			$isMarked = $markers !== [];
			$markers = $this->isShifted($markers, $header) ? [] : $markers;
			$reports = $isMarked || ($unmarked && $texts !== [] && $this->codigo($row) !== null);
			if ($reports && $markers === [] && $markerColumns === [] && $header !== []) {
				// Its figures start at the header's first «TOTAL», or right of its first cell.
				$total = array_key_first(preg_grep(self::TOTAL, self::split($this->cells[$header[0]])[1]));
				$markerColumns = [$total ?? $this->corner($header[0])[1] + 1 => true];
			}
			$firstMarker = $markers === [] ? ($markerColumns === [] ? 0 : min(array_keys($markerColumns))) : min(array_keys($markers));
			$isClosed = $closing && $this->isClosed($row, $firstMarker);

			if (!$reports) {
				$first = reset($texts) ?: '';
				if ($seccion['titulo'] === '' && !$title && preg_match(self::TITLE, $first) === 1) {
					// What came above the title is the planilla's own form
					// (SERVICIO DE SALUD, COMUNA, MES…), not a header.
					$title = true;
					$header = [];
				} elseif ($this->codigo($row) === null && preg_match($sectionPattern, $first, $match) === 1) {
					$startSection($match[0], $row);
					$header = [];
					$collecting = true;
					$group = [];
					$markerColumns = [];
				} elseif ($texts === []) {
					$pending[] = $row;
				} elseif ($isClosed) {
					// It keeps its place, and names nothing.
					$filas[] = $this->line($row, $firstMarker, $header, $row > $groupEnd ? [] : $group, $groupRow, closed: true);
				} elseif ($collecting) {
					$header[] = $row;
				} elseif ($closing && $this->codigo($row) !== null) {
					$filas[] = $this->line($row, $firstMarker, $header, $row > $groupEnd ? [] : $group, $groupRow);
				} elseif (array_intersect_key($texts, $markerColumns) !== []) {
					// Text above the markers' own columns: a new header,
					// for the rows that follow (SP P6 §A.3 «B. …»).
					$endTable();
					$header = [$row];
					$collecting = true;
					$group = [];
				} elseif (self::isPrestacion($values, $firstMarker)) {
					// A prestación DEIS gives no column to report: not a group.
					$filas[] = $this->line($row, $firstMarker, $header, $group, $groupRow);
				} else {
					// Text only to the left of the markers names the rows
					// that follow («Sábado, Domingo o festivo»); a «Total»
					// row closes the group. Text to the right is a note.
					$left = array_filter($texts, static fn (int $column): bool => $column < $firstMarker, ARRAY_FILTER_USE_KEY);
					$group = self::group($left);
					$groupRow = $row;
					$end = $this->mergedUntil($row, (int)array_key_first($left))[0] ?? $row;
					$groupEnd = $end > $row ? $end : PHP_INT_MAX;
					if (self::isTotal($left)) {
						$closed = true;
					} elseif (!$titled && $closed && $group !== []) {
						$startSection(implode(DictionaryParser::SEPARATOR, $group), $row);
						[$group, $closed] = [[], false];
						continue;
					}
					if ($left !== []) {
						$filas[] = $this->line($row, $firstMarker, $header);
					}
				}
				continue;
			}

			if ($collecting) {
				// The header's last rows, when their text sits only to the
				// left of the markers, name the first rows' group rather
				// than any column («Horario continuado»).
				$above = [];
				while ($header !== []) {
					$last = $header[array_key_last($header)];
					$left = self::split($this->cells[$last])[1];
					if ($left === [] || max(array_keys($left)) >= $firstMarker) {
						break;
					}
					array_pop($header);
					if ($group === [] && !($closing && ($this->codigo($last) !== null || $this->isClosed($last, $firstMarker)))) {
						$group = self::group($left);
						$named = $last;
					}
					array_unshift($above, $last);
				}
				$collecting = false;
				if (!$titled && $group !== []) {
					$startSection(implode(DictionaryParser::SEPARATOR, $group), $named);
					$above = array_diff($above, [$named]);
					[$group, $closed] = [[], false];
				}
				$pending = [...$above, ...$pending];
				sort($pending);
			}
			foreach ($pending as $last) {
				$filas[] = $this->line($last, $firstMarker, $header, closed: $closing && $this->isClosed($last, $firstMarker));
			}
			$pending = [];
			$markerColumns += array_fill_keys(array_keys($markers), true);

			if ($row > $groupEnd) {
				$group = [];
				$groupEnd = PHP_INT_MAX;
			}
			if ($this->codigo($row) !== null) {
				$closed = false;
			} elseif (self::isTotal($texts)) {
				// A «Total» row with markers and no código closes its block too.
				[$group, $closed] = [[], true];
			}
			$filas[] = ['marked' => $isMarked] + $this->line($row, $firstMarker, $header, $group, $groupRow, $isClosed ? [] : $markers, $isClosed);
		}
		$startSection('', 0);

		return $secciones;
	}

	/**
	 * The table of a sección with no mark at all: a closed one (A28 A.7 of
	 * 2027), or one the diccionario gives no código (D15 E). Its first cell
	 * spans the header's rows and the columns that name a row.
	 *
	 * @param list<int> $rows the sección's rows with text
	 * @return list<Tabla> none when there is no row under the header
	 */
	private function unmarked(array $rows, bool $closing): array {
		[$lastRow, $lastColumn] = $this->corner($rows[0]);
		$header = array_values(array_filter($rows, static fn (int $row): bool => $row <= $lastRow));
		$filas = [];
		foreach (array_diff($rows, $header) as $row) {
			if (array_key_first(self::split($this->cells[$row])[1]) <= $lastColumn) {
				$filas[] = $this->line($row, $lastColumn + 1, $header, closed: $closing && $this->isClosed($row, $lastColumn + 1));
			}
		}

		return $filas === [] ? [] : [['header' => $header, 'filas' => $filas]];
	}

	/** @return array{int, int} the last row and column $row's first text spans */
	private function corner(int $row): array {
		$column = (int)array_key_first(self::split($this->cells[$row])[1]);

		return $this->mergedUntil($row, $column) ?? [$row, $column];
	}

	/**
	 * A row as the form draws it: its text by levels, those of its group and
	 * of the cells left of $firstMarker.
	 *
	 * @param list<int> $header
	 * @param list<string> $group
	 * @param array<int, int> $markers
	 * @return Line
	 */
	private function line(int $row, int $firstMarker, array $header, array $group = [], int $groupRow = 0, array $markers = [], bool $closed = false): array {
		$codigo = $this->codigo($row);
		// The zeros of a «Total» row's formulas name nothing.
		$texts = self::split($this->cells[$row])[1];
		$numbers = $codigo !== null || !self::isTotal($texts);
		// A cell merged down from the group's row is already said by $group; one
		// merged down from the header names no row that has no text of its own.
		$said = [...($group === [] ? [] : [$groupRow]), ...($texts === [] ? $header : [])];

		return [
			'fila' => $row,
			'codigo' => $codigo,
			'cerrada' => $closed,
			'niveles' => self::levels([...$group, ...array_map(
				fn (int $column): string => in_array($this->origins["$row:$column"][0] ?? $row, $said, true)
					? ''
					// A number under a «TOTAL» heading is a figure (2026 SA A21), not a label.
					: $this->at($row, $column, $numbers && preg_grep(self::TOTAL, array_map(fn (int $headerRow): string => $this->at($headerRow, $column), $header)) === []),
				range(2, max(2, $firstMarker - 1)),
			)]),
			'marked' => $markers !== [],
			'markers' => $markers,
			'nameColumn' => $firstMarker - 1,
		];
	}

	/**
	 * Whether a row's marks were typed beside its figures: they start under the
	 * table's headings and most of them run past the last one (hoja B of 2021:
	 * 30 of 36). One or two past it are columns with no heading (39 there,
	 * A08 of 2018), and a table whose marks meet no heading writes none (BM18A
	 * C of 2017).
	 *
	 * @param array<int, int> $markers
	 * @param list<int> $header
	 */
	private function isShifted(array $markers, array $header): bool {
		krsort($markers);
		$past = 0;
		foreach (array_keys($markers) as $column) {
			if ($this->heading($header, $column) !== []) {
				return $past > count($markers) / 2;
			}
			$past++;
		}

		return false;
	}

	/**
	 * The marks that name one column: a number written twice names neither (A25 of 2026).
	 *
	 * @param array<int, int> $markers
	 * @return array<int, int>
	 */
	private static function once(array $markers): array {
		$times = array_count_values($markers);

		return array_filter($markers, static fn (int $number): bool => $times[$number] === 1);
	}

	/** Whether DEIS closed $row: it has no código, and its name, the last text left of $firstMarker, sits on grey. */
	private function isClosed(int $row, int $firstMarker): bool {
		$names = array_filter(self::split($this->cells[$row])[1], static fn (int $column): bool => $column < $firstMarker, ARRAY_FILTER_USE_KEY);

		return $names !== [] && $this->codigo($row) === null && isset($this->shaded[$row][array_key_last($names)]);
	}

	/**
	 * A row's «COLnn» markers (column → figure number) and its text (column →
	 * text, column A left out: that is the código's).
	 *
	 * @param array<int, string> $values
	 * @return array{array<int, int>, array<int, string>}
	 */
	private static function split(array $values): array {
		$markers = [];
		$texts = [];
		foreach ($values as $column => $value) {
			$value = DictionaryParser::clean($value);
			if (preg_match(self::MARKER, $value, $match) === 1) {
				$markers[$column] = (int)$match[1];
			} elseif ($column > 1 && DictionaryParser::isText($value)) {
				$texts[$column] = $value;
			}
		}
		ksort($texts);

		return [$markers, $texts];
	}

	/**
	 * A number left of the markers, which split() keeps out of the texts, is a
	 * prestación's own. A «Total» row's formula zeros are not.
	 *
	 * @param array<int, string> $values
	 */
	private static function isPrestacion(array $values, int $firstMarker): bool {
		return !self::isTotal(self::split($values)[1]) && array_filter(
			$values,
			static fn (string $value, int $column): bool => $column > 1 && $column < $firstMarker && is_numeric(DictionaryParser::clean($value)),
			ARRAY_FILTER_USE_BOTH,
		) !== [];
	}

	public static function isMark(string $value): bool {
		return preg_match(self::MARKER, $value) === 1;
	}

	/** @param array<int, string> $texts */
	private static function isTotal(array $texts): bool {
		return preg_match(self::TOTAL, (string)reset($texts)) === 1;
	}

	/** @return ?array{int, int} the last row and column of the merged range starting at (row, column), or null when no range does */
	private function mergedUntil(int $row, int $column): ?array {
		foreach ($this->merges as [$firstRow, $firstColumn, $lastRow, $lastColumn]) {
			if ($firstRow === $row && $firstColumn === $column) {
				return [$lastRow, $lastColumn];
			}
		}

		return null;
	}

	/**
	 * A group's name, or none for a «Total» row: that closes a group.
	 *
	 * @param array<int, string> $texts
	 * @return list<string>
	 */
	private static function group(array $texts): array {
		return self::isTotal($texts) ? [] : self::levels(array_values($texts));
	}

	/**
	 * The text a person sees at (row, column): a merged block shows its first
	 * cell's value everywhere it spans. A number is one only where $numbers
	 * says it labels a row.
	 */
	private function at(int $row, int $column, bool $numbers = false): string {
		[$row, $column] = $this->origins["$row:$column"] ?? [$row, $column];
		$value = DictionaryParser::clean($this->cells[$row][$column] ?? '');

		return ($numbers || DictionaryParser::isText($value)) && !self::isMark($value) ? $value : '';
	}

	/**
	 * The levels written, top first, a level repeated by a merged block said
	 * once.
	 *
	 * @param list<string> $levels
	 * @return list<string>
	 */
	private static function levels(array $levels): array {
		$said = [];
		foreach ($levels as $level) {
			if ($level !== '' && end($said) !== $level) {
				$said[] = $level;
			}
		}

		return $said;
	}

	private function codigo(int $row): ?string {
		$value = trim($this->cells[$row][1] ?? '');
		if (ctype_digit($value) && strlen($value) < 8) {
			$value = str_pad($value, 8, '0', STR_PAD_LEFT);
		}

		return preg_match(self::CODIGO, $value) === 1 ? strtoupper($value) : null;
	}
}
