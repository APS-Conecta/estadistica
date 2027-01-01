<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use Closure;
use OCA\Estadistica\Catalog\FormStructure;

/**
 * Whose months may be added from January (docs/adr/0016): what the reviewed
 * list, seeds/lectura-rem.json, says of a cell of a listed form, or of the same
 * cell (Comparison) in the nearest one. What it does not cover is not added.
 *
 * @psalm-import-type Hoja from FormStructure
 * @psalm-import-type Celda from Comparison
 * @psalm-type Lectura = array{suma: bool, motivo?: string, no_suman?: array<string, array{codigos?: list<string>, columnas?: list<int>}>, pagina: int}
 * @psalm-type Reglas = array<array-key, array{lectura: Lectura, celdas: array<int, int>}>
 */
final class AddedMonths {
	/** Why a cell is not added: a form newer than the list has its row, or the row's text, for the first time. */
	public const NEW_ROW = 'nueva';

	/** Its row or its column is not the same in the listed form nearest to its year. */
	public const NOT_REVIEWED = 'sin_revisar';

	private const LIST = __DIR__ . '/../../seeds/lectura-rem.json';

	/**
	 * Why the months of each cell of a sección are not added; null where they
	 * are. A total's are when those of every cell it adds are, in a form of another
	 * year than the listed one those it adds there too.
	 *
	 * @param Closure(int): array<array-key, Hoja> $forms a year's hojas of $serie; none when it has no form
	 * @param string $seccion its name in the form of $anio (RemForm::keyed())
	 * @param array<int, list<int>> $cells the columns of each row, by the row's number
	 * @return array<int, array<int, ?string>> by row and column
	 */
	public static function of(Closure $forms, int $anio, string $serie, string $hoja, string $seccion, array $cells): array {
		$forms = self::once($forms);
		$list = json_decode((string)file_get_contents(self::LIST), true, flags: JSON_THROW_ON_ERROR)['formularios'];
		$listed = max(min(array_keys($list)), min(max(array_keys($list)), $anio));
		$followed = Comparison::follow($forms, $anio, $hoja, $seccion, $cells, min($anio, $listed), max($anio, $listed));
		$rules = self::rules($forms($listed), $list[$listed][$serie]);

		$reasons = [];
		foreach ($cells as $n => $columnas) {
			foreach ($columnas as $columna) {
				$cell = $followed['anios'][$listed][$n][$columna] ?? null;
				$isNew = in_array($followed['antes'][$n][$columna]['motivo'] ?? '', [Comparison::NO_ROW, Comparison::OTHER_TEXT], true);
				$reasons[$n][$columna] = match (true) {
					$cell !== null => self::reason($cell, $rules),
					$isNew => self::NEW_ROW,
					default => self::NOT_REVIEWED,
				};
			}
		}

		$totals = $anio !== $listed ? array_filter($followed['anios'][$anio] ?? [], static fn (array $row): bool => end($row)['fila']['codigo'] === null) : [];
		foreach ($totals === [] ? [] : self::totalsWithANewTerm($totals, $forms, $anio, $serie) as $n => $row) {
			foreach ($row as $columna => $reason) {
				$reasons[$n][$columna] ??= $reason;
			}
		}

		return $reasons;
	}

	/**
	 * of() for the cells of a sección in several years: a total's reason is the
	 * one of each year's own form, which may add other rows; any other cell's is
	 * the one of the form of $anio, where it is the same.
	 *
	 * @param Closure(int): array<array-key, Hoja> $forms
	 * @param array<int, list<int>> $cells
	 * @param array<int, array<int, array<int, Celda>>> $anios the years asked, of Comparison::follow()'s
	 * @return array<int, array<int, array<int, ?string>>> by year and, of the form of $anio, row and column
	 */
	public static function ofYears(Closure $forms, int $anio, string $serie, string $hoja, string $seccion, array $cells, array $anios): array {
		$forms = self::once($forms);
		$own = self::of($forms, $anio, $serie, $hoja, $seccion, $cells);
		$reasons = [];
		foreach ($anios as $year => $rows) {
			$totals = $year === $anio ? [] : array_filter($rows, static fn (array $row): bool => end($row)['fila']['codigo'] === null);
			$there = [];
			foreach ($totals as $row) {
				$there[end($row)['fila']['fila']] = array_values(array_column($row, 'columna'));
			}
			$theirs = $there === [] ? [] : self::of($forms, $year, $serie, $hoja, RemForm::counterpart(RemForm::keyed($forms($anio)[$hoja])[$seccion], $forms($year)[$hoja]), $there);
			foreach ($rows as $n => $row) {
				foreach ($row as $columna => $cell) {
					$reasons[$year][$n][$columna] = isset($totals[$n]) ? $theirs[$cell['fila']['fila']][$cell['columna']] : $own[$n][$columna];
				}
			}
		}

		return $reasons;
	}

	/**
	 * $forms reading each year's once: a total is read from its own form and
	 * from the one of every row it adds.
	 * shortcut: all stay in memory, some 20 MB each of Serie A; keep only the hojas asked for when that is too much.
	 *
	 * @param Closure(int): array<array-key, Hoja> $forms
	 * @return Closure(int): array<array-key, Hoja>
	 */
	private static function once(Closure $forms): Closure {
		$read = [];

		return static function (int $anio) use ($forms, &$read): array {
			return $read[$anio] ??= $forms($anio);
		};
	}

	/**
	 * The cells of these totals of a form of another year than the listed one, older
	 * or newer, that add in it one whose months are not added: the list read the same
	 * total without it.
	 *
	 * @param array<int, array<int, Celda>> $totals
	 * @param Closure(int): array<array-key, Hoja> $forms
	 * @return array<int, array<int, string>> each NOT_REVIEWED
	 */
	private static function totalsWithANewTerm(array $totals, Closure $forms, int $anio, string $serie): array {
		$terms = array_map(static fn (array $row): array => array_map(static fn (array $cell): array => RemForm::termsOf(...$cell), $row), $totals);
		$wanted = [];
		foreach (array_merge(...array_merge(...array_map(array_values(...), $terms))) as [$codigo, $n]) {
			$wanted[$codigo][$n] = true;
		}
		$added = [];
		foreach ($forms($anio) as $hoja => $form) {
			foreach (RemForm::keyed($form) as $key => $seccion) {
				$asked = [];
				foreach (array_merge(...array_column($seccion['tablas'], 'filas')) as $fila) {
					if (isset($wanted[$fila['codigo'] ?? ''])) {
						$asked[$fila['fila']] = [$fila['codigo'], array_intersect_key($fila['celdas'], $wanted[$fila['codigo']])];
					}
				}
				$reasons = $asked === [] ? [] : self::of($forms, $anio, $serie, (string)$hoja, (string)$key, array_map(static fn (array $row): array => array_values($row[1]), $asked));
				foreach ($asked as $fila => [$codigo, $celdas]) {
					$added[$codigo] = array_map(static fn (int $columna): bool => $reasons[$fila][$columna] === null, $celdas);
				}
			}
		}
		$isAdded = static fn (array $term): bool => $added[$term[0]][$term[1]] ?? false;

		return array_map(static fn (array $row): array => array_map(
			static fn (): string => self::NOT_REVIEWED,
			array_filter($row, static fn (array $cell): bool => array_filter($cell, $isAdded) !== $cell),
		), $terms);
	}

	/**
	 * @param array<array-key, Hoja> $hojas
	 * @param array<array-key, array<array-key, Lectura>> $listed by hoja and sección
	 * @return Reglas by código
	 */
	private static function rules(array $hojas, array $listed): array {
		$rules = [];
		foreach ($hojas as $hoja => $form) {
			foreach (RemForm::keyed($form) as $key => $seccion) {
				foreach (isset($listed[$hoja][$key]) ? array_merge(...array_column($seccion['tablas'], 'filas')) : [] as $fila) {
					if ($fila['codigo'] !== null) {
						$rules[$fila['codigo']] = ['lectura' => $listed[$hoja][$key], 'celdas' => $fila['celdas']];
					}
				}
			}
		}

		return $rules;
	}

	/**
	 * @param Celda $cell of a listed form
	 * @param Reglas $rules
	 */
	private static function reason(array $cell, array $rules): ?string {
		$terms = RemForm::termsOf(...$cell);
		foreach ($terms as [$codigo, $n]) {
			['lectura' => $lectura, 'celdas' => $celdas] = $rules[$codigo] ?? ['lectura' => ['suma' => false], 'celdas' => []];
			if (!$lectura['suma']) {
				return $lectura['motivo'] ?? self::NOT_REVIEWED;
			}
			foreach ($lectura['no_suman'] ?? [] as $motivo => $named) {
				if (in_array((string)$codigo, $named['codigos'] ?? [], true) || in_array($celdas[$n], $named['columnas'] ?? [], true)) {
					return $motivo;
				}
			}
		}

		return $terms === [] ? self::NOT_REVIEWED : null;
	}
}
