<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use APS\Common\Text;
use Closure;
use OCA\Estadistica\Catalog\FormStructure;

/**
 * When a row and a column of the REM are the same in two years of a serie, and
 * up to which year they stay so (docs/adr/0015). What could be two is none:
 * nothing is guessed. It is not the metas' «comparable» (Resumen::sameLabel),
 * which reads the diccionario's labels and folds plurals.
 *
 * @psalm-import-type Fila from FormStructure
 * @psalm-import-type Tabla from FormStructure
 * @psalm-import-type Hoja from FormStructure
 * @psalm-type Seccion = array{letra: string, titulo: string, fila: int, tablas: list<Tabla>}
 * @psalm-type Lugar = array{fila: Fila, tabla: Tabla, seccion: Seccion}
 * @psalm-type Celda = array{fila: Fila, tabla: Tabla, columna: int}
 * @psalm-type Fin = array{anio: int, motivo: string, niveles: list<string>}
 */
final class Comparison {
	/** Why a cell stops at a year: it has no form of the serie. */
	public const NO_FORM = 'sin_formulario';

	/** No row has its código or, for a total, its text in its sección. */
	public const NO_ROW = 'sin_fila';

	/** The row is there with another text. */
	public const OTHER_TEXT = 'otro_texto';

	/** More than one total could be it. */
	public const MANY_ROWS = 'fila_repetida';

	/** The row's table has no such column, or DEIS's file names none. */
	public const NO_COLUMN = 'sin_columna';

	/** More than one column has its heading. */
	public const MANY_COLUMNS = 'columna_repetida';

	/**
	 * The cells of a sección in every year where they mean the same as in
	 * $anio, whose form is the one in use. The years are taken one by one from
	 * it, down to $desde and up to $hasta; each is set beside it, and the text
	 * of its row also beside the year before in that walk. A cell stops at the
	 * first that fails: antes and despues say which and why, with the other
	 * text when the row has one. filas are the rows with the same text, those
	 * left with no column included.
	 *
	 * @param Closure(int): array<array-key, Hoja> $forms a year's hojas; none when it has no form
	 * @param string $seccion its name in the form of $anio (RemForm::keyed())
	 * @param array<int, list<int>> $cells the columns to follow of each row, by the row's number
	 * @return array{anios: array<int, array<int, array<int, Celda>>>, filas: array<int, array<int, Lugar>>, antes: array<int, array<int, Fin>>, despues: array<int, array<int, Fin>>} each by row and, but for filas, column of $anio
	 */
	public static function follow(Closure $forms, int $anio, string $hoja, string $seccion, array $cells, int $desde, int $hasta): array {
		$own = RemForm::keyed($forms($anio)[$hoja])[$seccion];
		$rows = [];
		foreach (self::rows($own) as $row) {
			$rows[$row['fila']['fila']] = $row;
		}
		$followed = ['anios' => [], 'filas' => [], 'antes' => [], 'despues' => []];
		foreach ($cells as $n => $columnas) {
			foreach ($columnas as $columna) {
				$followed['anios'][$anio][$n][$columna] = self::cell($rows[$n], $columna);
			}
		}
		foreach (['antes' => -1, 'despues' => 1] as $side => $step) {
			$left = $cells;
			$last = $rows;
			for ($year = $anio + $step; $left !== [] && $year >= $desde && $year <= $hasta; $year += $step) {
				$hojas = $forms($year);
				$codigos = self::codigos($hojas);
				$there = isset($hojas[$hoja]) ? RemForm::keyed($hojas[$hoja])[RemForm::counterpart($own, $hojas[$hoja])] ?? null : null;
				foreach ($left as $n => $columnas) {
					$fila = $rows[$n]['fila'];
					$row = self::beside($fila, $own, $there, $codigos);
					$isSame = is_array($row) && self::isSameText($fila, $row['fila']) && self::isSameText($last[$n]['fila'], $row['fila']);
					if ($isSame) {
						$followed['filas'][$year][$n] = $row;
					}
					foreach ($columnas as $i => $columna) {
						$column = match (true) {
							$hojas === [] => self::NO_FORM,
							is_string($row) => $row,
							!$isSame => self::OTHER_TEXT,
							default => self::column($columna, $rows[$n], $row),
						};
						if (is_string($column)) {
							$followed[$side][$n][$columna] = ['anio' => $year, 'motivo' => $column, 'niveles' => $column === self::OTHER_TEXT ? $row['fila']['niveles'] : []];
							unset($left[$n][$i]);
						} else {
							$followed['anios'][$year][$n][$columna] = self::cell($row, $column);
						}
					}
					$last[$n] = $row;
				}
				$left = array_filter($left);
			}
		}

		return $followed;
	}

	/**
	 * Whether the form of another year has the row, with the same text. $codigos
	 * are codigos() of that form.
	 *
	 * @param Fila $fila a row of $own
	 * @param Seccion $own
	 * @param ?Seccion $there the one of that form that is $own (RemForm::counterpart())
	 * @param array<array-key, Lugar> $codigos
	 */
	public static function isIn(array $fila, array $own, ?array $there, array $codigos): bool {
		$row = self::beside($fila, $own, $there, $codigos);

		return is_array($row) && self::isSameText($fila, $row['fila']);
	}

	/**
	 * The row of another year's form that could be $fila: the one of its código
	 * or, for a total, of its text in the sección $there.
	 *
	 * @param Fila $fila a row of $own
	 * @param Seccion $own
	 * @param ?Seccion $there
	 * @param array<array-key, Lugar> $codigos
	 * @return Lugar|string or why none is
	 */
	private static function beside(array $fila, array $own, ?array $there, array $codigos): array|string {
		return $fila['codigo'] === null
			? self::total($fila, self::rows($own), $there === null ? [] : self::rows($there))
			: $codigos[$fila['codigo']] ?? self::NO_ROW;
	}

	/**
	 * The column of the sección $there that is $columna of $own, the same
	 * sección in another year, by the rule follow() sets a cell beside another
	 * with; null when none is.
	 *
	 * @param Seccion $own
	 * @param Seccion $there
	 */
	public static function columnIn(int $columna, array $own, array $there): ?int {
		foreach ($own['tablas'] as $tabla) {
			foreach (isset($tabla['columnas'][$columna]) ? $there['tablas'] : [] as $other) {
				$found = self::column($columna, ['tabla' => $tabla, 'seccion' => $own], ['tabla' => $other, 'seccion' => $there]);
				if (is_int($found)) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * @param Lugar $row
	 * @return Celda
	 */
	private static function cell(array $row, int $columna): array {
		return ['fila' => $row['fila'], 'tabla' => $row['tabla'], 'columna' => $columna];
	}

	/**
	 * @param Seccion $seccion
	 * @return list<Lugar>
	 */
	private static function rows(array $seccion): array {
		$rows = [];
		foreach ($seccion['tablas'] as $tabla) {
			foreach ($tabla['filas'] as $fila) {
				$rows[] = ['fila' => $fila, 'tabla' => $tabla, 'seccion' => $seccion];
			}
		}

		return $rows;
	}

	/**
	 * @param array<array-key, Hoja> $hojas
	 * @return array<array-key, Lugar> the row of each código, in whatever hoja it is
	 */
	public static function codigos(array $hojas): array {
		$rows = [];
		foreach (array_merge(...array_column($hojas, 'secciones')) as $seccion) {
			foreach (self::rows($seccion) as $row) {
				if ($row['fila']['codigo'] !== null) {
					$rows[$row['fila']['codigo']] = $row;
				}
			}
		}

		return $rows;
	}

	/**
	 * The total of the other year's sección that is $fila: the only one it
	 * could be, and the other way round.
	 *
	 * @param Fila $fila
	 * @param list<Lugar> $own its sección's rows
	 * @param list<Lugar> $there
	 * @return Lugar|string or why none is
	 */
	private static function total(array $fila, array $own, array $there): array|string {
		$found = self::alike($fila, $there);
		$back = $found === [] ? [] : self::alike($found[0]['fila'], $own);

		return match (true) {
			count($found) > 1 || count($back) > 1 => self::MANY_ROWS,
			$back === [] || $back[0]['fila']['fila'] !== $fila['fila'] => self::NO_ROW,
			default => $found[0],
		};
	}

	/**
	 * The totals with the text of $fila or, when none has it, those with a text
	 * isSameText() takes for it.
	 *
	 * @param Fila $fila
	 * @param list<Lugar> $rows
	 * @return list<Lugar>
	 */
	private static function alike(array $fila, array $rows): array {
		$totals = array_filter($rows, static fn (array $row): bool => FormStructure::isTotal($row['fila']));
		$equal = array_filter($totals, static fn (array $row): bool => self::words($row['fila']['niveles']) === self::words($fila['niveles']));

		return array_values($equal ?: array_filter($totals, static fn (array $row): bool => self::isSameText($fila, $row['fila'])));
	}

	/**
	 * Whether the texts of two rows, each with the headings above it, are equal
	 * or one is the ending of the other, in whole words. Headings left out below
	 * one both have count too: between «Factores de riesgo…» and «Depresión
	 * leve», P6 of 2025 does not write «Trastornos del humor».
	 *
	 * @param array{niveles: list<string>, ...} $a
	 * @param array{niveles: list<string>, ...} $b
	 */
	public static function isSameText(array $a, array $b): bool {
		[$short, $long] = count($a['niveles']) < count($b['niveles']) ? [$a['niveles'], $b['niveles']] : [$b['niveles'], $a['niveles']];
		[$x, $y] = [self::words($short), self::words($long)];
		if ($x === $y || ($x !== '' && $y !== '' && (str_ends_with($x, $y) || str_ends_with($y, $x)))) {
			return true;
		}
		$shared = 0;
		while ($shared < count($short) - 1 && self::words([$short[$shared]]) === self::words([$long[$shared]])) {
			$shared++;
		}

		return $shared > 0 && self::words(array_slice($short, $shared)) === self::words(array_slice($long, $shared - count($short)));
	}

	/**
	 * The column of $there's table that is $columna of $row's: the one with its
	 * whole heading or, when none has it, the one with its heading below the
	 * first level, if in both secciones it is the only one.
	 *
	 * @param array{tabla: Tabla, seccion: Seccion, ...} $row
	 * @param array{tabla: Tabla, seccion: Seccion, ...} $there
	 * @return int|string its number, or why none is
	 */
	private static function column(int $columna, array $row, array $there): int|string {
		$heading = $row['tabla']['columnas'][$columna];
		$whole = self::headed($heading, 0, [$there['tabla']]);
		if ($whole !== []) {
			return count($whole) > 1 || count(self::headed($heading, 0, [$row['tabla']])) > 1 ? self::MANY_COLUMNS : $whole[0];
		}
		$below = self::headed($heading, 1, [$there['tabla']]);
		$isOnly = count(self::headed($heading, 1, $there['seccion']['tablas'])) === 1 && count(self::headed($heading, 1, $row['seccion']['tablas'])) === 1;

		return $below !== [] && $isOnly ? $below[0] : self::NO_COLUMN;
	}

	/**
	 * The columns with the same heading from level $from on; none when that is
	 * empty.
	 *
	 * @param list<string> $heading
	 * @param list<Tabla> $tablas
	 * @return list<int>
	 */
	private static function headed(array $heading, int $from, array $tablas): array {
		$words = self::words(array_slice($heading, $from));
		$found = [];
		foreach ($words === '' ? [] : $tablas as $tabla) {
			foreach ($tabla['columnas'] as $columna => $niveles) {
				if (self::words(array_slice($niveles, $from)) === $words) {
					$found[] = $columna;
				}
			}
		}

		return $found;
	}

	/**
	 * A text as it is compared, a space before each word: no case, accents or
	 * punctuation. A sign of comparison is a word: «< 7 %» is not «≥ 7 %».
	 *
	 * @param list<string> $niveles
	 */
	private static function words(array $niveles): string {
		static $known = [];
		$text = implode(' ', $niveles);
		if (!isset($known[$text])) {
			preg_match_all('/[\p{L}\p{N}]+|\p{Sm}/u', Text::fold($text), $words);
			$known[$text] = implode(array_map(static fn (string $word): string => " $word", $words[0]));
		}

		return $known[$text];
	}
}
