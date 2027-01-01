<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Consult;

use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Consult\AddedMonths;
use OCA\Estadistica\Consult\Comparison;
use OCA\Estadistica\Consult\RemForm;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whose months may be added: the reviewed list beside DEIS's ten forms of 2026
 * and 2027, and what it says of a form it does not have.
 */
final class AddedMonthsTest extends TestCase {
	/** @var array<string, array> a form's hojas, parsed once */
	private static array $official = [];

	public static function tearDownAfterClass(): void {
		self::$official = [];
	}

	/** @return array<string, array> DEIS's own hojas; none of a year not in tests/fixtures */
	private static function official(string $serie, int $anio): array {
		return self::$official["$serie $anio"] ??= in_array($anio, [2026, 2027], true)
			? DictionaryParser::parse(XlsxReader::open(XlsxFixture::official($serie, $anio)))['hojas']
			: [];
	}

	private static function list(): array {
		return json_decode((string)file_get_contents(__DIR__ . '/../../../seeds/lectura-rem.json'), true, flags: JSON_THROW_ON_ERROR);
	}

	/** @return iterable<string, array{string, int}> */
	public static function forms(): iterable {
		foreach ([2026, 2027] as $anio) {
			foreach (['A', 'BM', 'BS', 'D', 'P'] as $serie) {
				yield "$serie $anio" => [$serie, $anio];
			}
		}
	}

	/** @return array<int, list<int>> the cells of a sección that may have a figure, by row */
	private static function cells(array $seccion): array {
		$cells = [];
		foreach (array_merge(...array_column($seccion['tablas'], 'filas')) as $fila) {
			$cells[$fila['fila']] = array_values($fila['codigo'] === null ? array_keys($fila['totales']) : $fila['celdas']);
		}

		return array_filter($cells);
	}

	/** Each cell of a sección: null where its months are added, else why not. $extra are forms in the place of DEIS's. */
	private static function of(string $serie, int $anio, string $hoja, string $seccion, array $extra = []): array {
		$forms = static fn (int $year): array => $extra[$year] ?? self::official($serie, $year);

		return AddedMonths::of($forms, $anio, $serie, $hoja, $seccion, self::cells(RemForm::keyed($forms($anio)[$hoja])[$seccion]));
	}

	/** @return array<int, list<?string>> the different reasons of each column */
	private static function byColumn(array $reasons): array {
		$columns = [];
		foreach ($reasons as $row) {
			foreach ($row as $columna => $reason) {
				$columns[$columna][] = $reason;
			}
		}
		ksort($columns);

		return array_map(static fn (array $all): array => array_values(array_unique($all)), $columns);
	}

	private static function row(array $hojas, string $hoja, string $codigo): int {
		foreach (array_merge(...array_column(array_merge(...array_column($hojas[$hoja]['secciones'], 'tablas')), 'filas')) as $fila) {
			if ($fila['codigo'] === $codigo) {
				return $fila['fila'];
			}
		}
		self::fail("No $codigo in $hoja");
	}

	#[DataProvider('forms')]
	public function testEverySeccionIsInTheListWithWhatItsFormHas(string $serie, int $anio): void {
		['documentos' => $documents, 'formularios' => $forms] = self::list();
		$listed = $forms[$anio][$serie];
		$hojas = self::official($serie, $anio);

		self::assertSame(array_keys($hojas), array_keys($listed));
		foreach ($hojas as $hoja => $form) {
			$secciones = RemForm::keyed($form);
			self::assertSame(array_keys($secciones), array_keys($listed[$hoja]), $hoja);
			foreach ($secciones as $key => $seccion) {
				$entry = $listed[$hoja][$key];
				$filas = array_merge(...array_column($seccion['tablas'], 'filas'));
				$codigos = array_filter(array_column($filas, 'codigo'));
				self::assertContains($entry['pagina'], range(1, $documents[$anio][$serie]['paginas']), "$hoja $key: a page of its manual");
				self::assertSame($codigos === [], ($entry['motivo'] ?? '') === 'sin_codigos', "$hoja $key");
				self::assertSame($entry['suma'], !isset($entry['motivo']), "$hoja $key: one that is not added says why");
				foreach ($entry['no_suman'] ?? [] as $named) {
					self::assertSame([], array_diff($named['codigos'] ?? [], $codigos), "$hoja $key names a código it does not have");
					self::assertSame([], array_diff($named['columnas'] ?? [], ...array_column($filas, 'celdas')), "$hoja $key names a column it does not have");
				}
			}
		}
	}

	/** A row and a column that are the same in both forms are read the same way, but for a total with a formula in one alone. */
	#[DataProvider('forms')]
	public function testTheTwoFormsOfTheListAgree(string $serie, int $anio): void {
		$other = $anio === 2026 ? 2027 : 2026;
		$forms = static fn (int $year): array => self::official($serie, $year);
		$there = [];
		foreach ($forms($other) as $hoja => $form) {
			foreach (RemForm::keyed($form) as $key => $seccion) {
				$codigos = array_column(array_merge(...array_column($seccion['tablas'], 'filas')), 'codigo', 'fila');
				foreach (self::of($serie, $other, (string)$hoja, (string)$key) as $n => $row) {
					$there[$codigos[$n] ?? "$hoja $n"] = $row;
				}
			}
		}
		$differ = [];
		foreach ($forms($anio) as $hoja => $form) {
			foreach (RemForm::keyed($form) as $key => $seccion) {
				$here = self::of($serie, $anio, (string)$hoja, (string)$key);
				$followed = Comparison::follow($forms, $anio, (string)$hoja, (string)$key, self::cells($seccion), min($anio, $other), max($anio, $other));
				foreach ($followed['anios'][$other] ?? [] as $n => $columnas) {
					foreach ($columnas as $columna => $cell) {
						$row = $there[$cell['fila']['codigo'] ?? "$hoja {$cell['fila']['fila']}"] ?? [];
						$reasons = [$here[$n][$columna], array_key_exists($cell['columna'], $row) ? $row[$cell['columna']] : AddedMonths::NOT_REVIEWED];
						if (!in_array(AddedMonths::NOT_REVIEWED, $reasons, true) && $reasons[0] !== $reasons[1]) {
							$differ[] = "$hoja $key $n $columna";
						}
					}
				}
			}
		}

		self::assertSame([], $differ);
	}

	public function testNoRowOfSeriePIsAdded(): void {
		foreach ([2026, 2027] as $anio) {
			foreach (self::official('P', $anio) as $hoja => $form) {
				foreach (RemForm::keyed($form) as $key => $seccion) {
					self::assertNotContains(null, array_merge([], ...self::of('P', $anio, (string)$hoja, (string)$key)), "$hoja $key of $anio");
				}
			}
		}
	}

	/** A06 C.2 counts the informes and the times someone went to a tribunal, and the profesionales who did. */
	public function testATotalIsAddedWhereAllItAddsIs(): void {
		$cells = self::of('A', 2027, 'A06', 'C.2');
		$total = array_key_last($cells);

		self::assertSame([3 => null, 4 => null, 5 => null, 6 => 'personas', 7 => null], $cells[$total]);
		self::assertSame(array_fill(3, 4, 'personas') + [7 => 'personas', 8 => 'personas', 9 => null, 10 => null, 11 => 'capacidad'], self::of('A', 2027, 'A21', 'J')[self::row(self::official('A', 2027), 'A21', '21900249')]);
	}

	/** What the manual counts as people, or does not settle, and what it adds beside them. */
	public function testAnExceptionOfTheListIsOfItsColumnsAlone(): void {
		foreach ([2026, 2027] as $anio) {
			$of = static fn (string $hoja, string $seccion): array => self::byColumn(self::of('A', $anio, $hoja, $seccion));
			$read = [$of('A06', 'J'), $of('A26', 'H'), $of('A31', 'D')];

			self::assertSame([3 => [null], 4 => ['personas']], $read[0], "A06 J of $anio");
			self::assertSame([3 => [null]] + array_fill(4, 17, ['personas']), $read[1], "A26 H of $anio");
			self::assertSame(array_fill(3, 12, [null]) + array_fill(15, 3, ['no_consta']) + array_fill(18, 4, [null]), $read[2], "A31 D of $anio");
			foreach ([['A09', 'J'], ['A27', 'M']] as [$hoja, $seccion]) {
				self::assertSame([['personas']], array_values(array_unique($of($hoja, $seccion), SORT_REGULAR)), "$hoja $seccion of $anio");
			}
		}
	}

	/** The form of 2027 taken for the one of 2028, with one row changed. */
	public function testARowOfANewerFormIsNewUntilSomeoneReviewsIt(): void {
		$form = self::official('A', 2027);
		$n = self::row($form, 'A01', '01031000');
		$edit = static function (callable $change) use ($form): array {
			foreach ($form['A01']['secciones'] as &$seccion) {
				foreach ($seccion['tablas'] as &$tabla) {
					$tabla['filas'] = array_map($change, $tabla['filas']);
				}
			}

			return $form;
		};
		$same = self::of('A', 2028, 'A01', 'E', [2028 => $form]);
		self::assertSame([null, 'no_consta'], [$same[$n][3], $same[$n][6]], 'the same row follows the list');

		foreach (['another text' => ['niveles' => ['Prekínder']], 'another código' => ['codigo' => '01039999']] as $name => $change) {
			$changed = self::of('A', 2028, 'A01', 'E', [2028 => $edit(static fn (array $fila): array => $fila['fila'] === $n ? $change + $fila : $fila)]);
			self::assertSame([AddedMonths::NEW_ROW], array_values(array_unique($changed[$n])), $name);
			self::assertNull($changed[$n + 1][3], "$name: the row below is the one it was");
		}
	}

	/** DEIS's form of $anio with another text in one row that A06 A.1 «TOTAL» adds. */
	private static function withAnotherTerm(int $anio): array {
		$form = self::official('A', $anio);
		$n = self::row($form, 'A06', '06020208');
		foreach ($form['A06']['secciones'] as &$seccion) {
			foreach ($seccion['tablas'] as &$tabla) {
				$tabla['filas'] = array_map(static fn (array $fila): array => $fila['fila'] === $n ? ['niveles' => ['OTRO', 'Texto']] + $fila : $fila, $tabla['filas']);
			}
		}

		return $form;
	}

	/** A06 A.1 «TOTAL» is the row it was, but adds one the list has not. */
	public function testATotalOfANewerFormIsNotAddedWhereItAddsANewRow(): void {
		$form = self::withAnotherTerm(2027);
		$total = 22;

		self::assertNull(self::of('A', 2027, 'A06', 'A.1')[$total][4]);
		self::assertSame([null, AddedMonths::NOT_REVIEWED], [
			self::of('A', 2028, 'A06', 'A.1', [2028 => self::official('A', 2027)])[$total][4],
			self::of('A', 2028, 'A06', 'A.1', [2028 => $form])[$total][4],
		]);
		$forms = static fn (int $year): array => $year === 2028 ? $form : self::official('A', $year);
		self::assertSame([$total => [4 => AddedMonths::NOT_REVIEWED]], AddedMonths::of($forms, 2028, 'A', 'A06', 'A.1', [$total => [4]]), 'asked alone too');
	}

	/** The same in the form of 2026 taken for the one of 2025. */
	public function testATotalOfAnOlderFormIsNotAddedWhereItAddsARowTheListDoesNotHave(): void {
		$of = static fn (array $form): ?string => self::of('A', 2025, 'A06', 'A.1', [2025 => $form])[22][4];

		self::assertSame([null, AddedMonths::NOT_REVIEWED], [$of(self::official('A', 2026)), $of(self::withAnotherTerm(2026))]);
	}

	/** The form of 2026 taken for the one of 2025: a row with another text is not the one the list read, and no new one either. */
	public function testARowOfAnOlderFormFollowsTheListOnlyWhenItIsTheSame(): void {
		$form = self::official('A', 2026);
		$n = self::row($form, 'A01', '01031000');
		self::assertNull(self::of('A', 2025, 'A01', 'E', [2025 => $form])[$n][3]);

		foreach ($form['A01']['secciones'] as &$seccion) {
			foreach ($seccion['tablas'] as &$tabla) {
				$tabla['filas'] = array_map(static fn (array $fila): array => $fila['fila'] === $n ? ['niveles' => ['Prekínder']] + $fila : $fila, $tabla['filas']);
			}
		}
		self::assertSame([AddedMonths::NOT_REVIEWED], array_values(array_unique(self::of('A', 2025, 'A01', 'E', [2025 => $form])[$n])));
	}
}
