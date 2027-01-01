<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Consult;

use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Consult\Comparison;
use OCA\Estadistica\Consult\RemForm;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\TestCase;

/**
 * Up to which year a row and a column of the REM are the same: on DEIS's own
 * diccionarios, and on small forms for what those do not hold.
 */
final class ComparisonTest extends TestCase {
	/** The diccionarios in tests/fixtures: a year of a serie not named here has no form. */
	private const YEARS = ['P' => [2017, 2018, 2019, 2020, 2021, 2022, 2023, 2024, 2025, 2026, 2027], 'A' => [2026, 2027], 'BS' => [2018, 2021]];

	/** @var array<string, array<int, array>> serie → year → its hojas, parsed once */
	private static array $official = [];

	public static function tearDownAfterClass(): void {
		self::$official = [];
	}

	private static function official(string $serie, int $anio): array {
		return self::$official[$serie][$anio] ??= in_array($anio, self::YEARS[$serie], true)
			? DictionaryParser::parse(XlsxReader::open(XlsxFixture::official($serie, ...($anio === 2027 ? [] : [$anio]))))['hojas']
			: [];
	}

	/**
	 * One cell of the form of $anio through every year from $desde to $hasta.
	 *
	 * @param array<int, array>|string $forms year → hojas, or a serie of DEIS's own
	 * @param string|int $row its código, or its row in the form
	 * @param ?int $columna the first of its table when null
	 * @return array{list<int>, array<int, array<string, mixed>>, ?array, ?array} the years it is the same in, its cell in each, and where it stops before and after
	 */
	private static function follow(array|string $forms, int $anio, string $hoja, string $seccion, string|int $row, ?int $columna = null, int $desde = 2017, int $hasta = 2027): array {
		$year = is_string($forms) ? static fn (int $one): array => self::official($forms, $one) : static fn (int $one): array => $forms[$one] ?? [];
		foreach (RemForm::keyed($year($anio)[$hoja])[$seccion]['tablas'] as $tabla) {
			foreach ($tabla['filas'] as $fila) {
				if ($row === $fila['codigo'] || $row === $fila['fila']) {
					$columna ??= array_key_first($tabla['columnas']);
					$n = $fila['fila'];
				}
			}
		}
		$followed = Comparison::follow($year, $anio, $hoja, $seccion, [$n => [$columna]], $desde, $hasta);
		ksort($followed['anios']);

		return [
			array_keys($followed['anios']),
			array_map(static fn (array $rows): array => $rows[$n][$columna], $followed['anios']),
			$followed['antes'][$n][$columna] ?? null,
			$followed['despues'][$n][$columna] ?? null,
		];
	}

	/** @return array{letra: string, titulo: string, fila: int, tablas: list<array>} a sección whose row i is $rows[i]: its código, '' for a total, and its niveles */
	private static function seccion(string $letra, array $columnas, array $rows, int $fila = 1): array {
		$filas = [];
		foreach ($rows as $i => [$codigo, $niveles]) {
			$filas[] = ['fila' => $fila + $i, 'niveles' => $niveles, 'codigo' => $codigo ?: null, 'cerrada' => false, 'celdas' => $codigo === '' ? [] : [1 => 3], 'totales' => $codigo === '' ? [3 => [['P1', 1, 1]]] : []];
		}

		return ['letra' => $letra, 'titulo' => '', 'fila' => $fila, 'tablas' => [['columnas' => $columnas, 'filas' => $filas]]];
	}

	/** @return array<string, array> the hojas of a form with the hoja P1 alone */
	private static function form(array ...$secciones): array {
		return ['P1' => ['titulo' => '', 'secciones' => $secciones]];
	}

	/** P6 of 2025 leaves out «Trastornos del humor (afectivos)», between the first heading and the row. */
	public function testDepresionLeveComparesFrom2017To2027(): void {
		foreach ([2027, 2025, 2017] as $anio) {
			[$years, , $before, $after] = self::follow('P', $anio, 'P6', 'A.1', 'P6221600');

			self::assertSame([range(2017, 2027), null, null], [$years, $before, $after], "from the form of $anio");
		}
	}

	/** The form of 2025 leaves the people with an infarct or a stroke out of the row, with the same código. */
	public function testAntecedentesEcvStopsAt2025(): void {
		[$years, , $before, $after] = self::follow('P', 2027, 'P4', 'B', 'P4190930');
		self::assertSame([[2025, 2026, 2027], null], [$years, $after]);
		self::assertSame(['anio' => 2024, 'motivo' => 'otro_texto', 'niveles' => ['PERSONAS BAJO CONTROL con antecedentes Enfermedad Cardiovascular (ECV)', 'En tratamiento con Antiagregantes plaquetarios']], $before);

		[$years, , , $after] = self::follow('P', 2024, 'P4', 'B', 'P4190930');
		self::assertSame(2024, end($years));
		self::assertSame([2025, 'otro_texto', 'Personas bajo control con antecedentes enfermedad cardiovascular (ECV), excepto IAM y ACV'], [$after['anio'], $after['motivo'], $after['niveles'][0]], 'and forward');
	}

	/** One código whose text changes its limit, and a pair of rows with a código each. */
	public function testLdlUnder100DoesNotFollowIntoLdlUnder70(): void {
		[$years, , , $after] = self::follow('P', 2024, 'P4', 'B', 'P4190920');
		self::assertSame([range(2017, 2024), 2025, 'otro_texto'], [$years, $after['anio'], $after['motivo']]);
		self::assertStringEndsWith('LDL < 70 mg/dl', $after['niveles'][1]);

		self::assertSame(['anio' => 2025, 'motivo' => 'sin_fila', 'niveles' => []], self::follow('P', 2024, 'P4', 'B', 'P4180500')[3]);
		self::assertSame(['anio' => 2024, 'motivo' => 'sin_fila', 'niveles' => []], self::follow('P', 2027, 'P4', 'B', 'P4401012')[2]);
	}

	public function testA26StopsBetween2026And2027(): void {
		$stop = static fn (int $anio, string $ages): array => ['anio' => $anio, 'motivo' => 'otro_texto', 'niveles' => ["Familia con niños/as de $ages años con problemas y/o trastornos de salud mental"]];

		[$years, , $before] = self::follow('A', 2027, 'A26', 'A', '26300110', desde: 2026);
		self::assertSame([[2027], $stop(2026, '5 a 9')], [$years, $before]);
		[$years, , , $after] = self::follow('A', 2026, 'A26', 'A', '26300110', desde: 2026);
		self::assertSame([[2026], $stop(2027, '0 a 9')], [$years, $after]);
	}

	/** P9 B of 2026 was P9 A until 2024, whose own B is another one. */
	public function testARowIsFollowedToTheSeccionItWasIn(): void {
		[$years, $cells] = self::follow('P', 2027, 'P9', 'B', 30);

		self::assertSame(range(2017, 2027), $years);
		self::assertSame([$cells[2027]['fila']['codigo'], $cells[2027]['fila']['codigo']], [$cells[2024]['fila']['codigo'], $cells[2017]['fila']['codigo']]);
	}

	/** «RANGO ETARIO › 15 a 19 años» was «GRUPO DE EDAD (en años) › 15 a 19 años»; the row, «D.I.U. T con Cobre», was «de Cobre» in 2017. */
	public function testAColumnIsTheSameWithoutTheFirstLevelOfItsHeading(): void {
		[$years, $cells] = self::follow('P', 2027, 'P1', 'A', 'P1010100', 6);

		self::assertSame(range(2018, 2027), $years);
		self::assertSame(['GRUPO DE EDAD (en años)', '15 a 19 años'], $cells[2018]['tabla']['columnas'][$cells[2018]['columna']]);
	}

	/** P1 A ends in a «Total» the form computes: it has no código. */
	public function testATotalIsFollowedByItsSeccionAndItsText(): void {
		[$years, $cells] = self::follow('P', 2027, 'P1', 'A', 25);

		self::assertSame(range(2017, 2027), $years);
		self::assertSame([null, 'TOTAL'], [$cells[2017]['fila']['codigo'], mb_strtoupper(end($cells[2017]['fila']['niveles']))]);
	}

	/** P2 A writes «Indicador Talla/Edad › Total» twice, and A09 F.1 two columns «Implantes dentales». */
	public function testWhatTheFormWritesTwiceIsNotGuessed(): void {
		foreach ([27, 30] as $fila) {
			self::assertSame(['anio' => 2026, 'motivo' => 'fila_repetida', 'niveles' => []], self::follow('P', 2027, 'P2', 'A', $fila)[2]);
		}
		$codigo = RemForm::keyed(self::official('A', 2027)['A09'])['F.1']['tablas'][0]['filas'][0]['codigo'];
		foreach ([7, 13] as $columna) {
			self::assertSame(['anio' => 2026, 'motivo' => 'columna_repetida', 'niveles' => []], self::follow('A', 2027, 'A09', 'F.1', $codigo, $columna)[2]);
		}
		self::assertNull(self::follow('A', 2027, 'A09', 'F.1', $codigo, 3, 2026)[2], 'the column beside them compares');
	}

	/** A year with no form, or whose file names no column, as B17 of BS of 2018: the years beyond it are not looked at. */
	public function testAYearThatCannotBeReadStopsTheWalk(): void {
		$form = self::form(self::seccion('A', [3 => ['TOTAL']], [['P1', ['Fila']]]));

		[$years, , $before, $after] = self::follow([2019 => $form, 2021 => $form, 2022 => $form, 2024 => $form], 2022, 'P1', 'A', 'P1');
		self::assertSame([[2021, 2022], ['anio' => 2020, 'motivo' => 'sin_formulario', 'niveles' => []], ['anio' => 2023, 'motivo' => 'sin_formulario', 'niveles' => []]], [$years, $before, $after]);

		$unnamed = self::form(self::seccion('A', [], [['P1', ['Fila']]]));
		self::assertSame(['anio' => 2021, 'motivo' => 'sin_columna', 'niveles' => []], self::follow([2020 => $form, 2021 => $unnamed, 2022 => $form], 2022, 'P1', 'A', 'P1')[2]);
		self::assertSame([], RemForm::keyed(self::official('BS', 2018)['B17'])['8']['tablas'][0]['columnas']);
	}

	/** @return array<string, array{list<string>, list<string>, bool}> */
	public static function texts(): array {
		return [
			'case, accents and punctuation' => [['Médico(a), «general»'], ['MEDICO A GENERAL'], true],
			'a heading above it left out' => [['Controles', 'Primero básico'], ['PRIMERO BÁSICO'], true],
			'the other way round' => [['Primero básico'], ['Controles', 'Primero básico'], true],
			'the ending of a text in one level' => [['Resolución de especialidad'], ['Programa: resolución de especialidad'], true],
			'a heading left out between two both have' => [['Salud mental', 'Depresión leve'], ['Salud mental', 'Trastornos del humor', 'Depresión leve'], true],
			'the same under another heading' => [['Hombres', 'Depresión leve'], ['Mujeres', 'Depresión leve'], false],
			'another text with a heading left out' => [['Salud mental', 'Depresión leve'], ['Salud mental', 'Trastornos del humor', 'Depresión grave'], false],
			'an ending that cuts a word' => [['Total'], ['Subtotal'], false],
			'the beginning of the other' => [['Con antecedentes'], ['Con antecedentes, excepto IAM'], false],
			'another sign' => [['HbA1c < 7 %'], ['HbA1c ≥ 7 %'], false],
			'a text and none' => [['Total'], ['—'], false],
		];
	}

	/** @dataProvider texts */
	public function testWhenTwoTextsAreTheSame(array $one, array $other, bool $isSame): void {
		$forms = [2021 => self::form(self::seccion('A', [3 => ['TOTAL']], [['P1', $one]])), 2022 => self::form(self::seccion('A', [3 => ['TOTAL']], [['P1', $other]]))];

		self::assertSame($isSame ? null : ['anio' => 2021, 'motivo' => 'otro_texto', 'niveles' => $one], self::follow($forms, 2022, 'P1', 'A', 'P1', desde: 2021)[2]);
	}

	/** Each year is set beside the form in use, and the text of its row also beside the year before in the walk. */
	public function testTwoYearsThatDifferAreNotJoinedByATextThatEndsBoth(): void {
		$form = static fn (string ...$niveles): array => self::form(self::seccion('A', [3 => ['TOTAL']], [['P1', $niveles]]));
		$forms = [2020 => $form('Matrona', 'Infertilidad'), 2021 => $form('Médico', 'Infertilidad'), 2022 => $form('Infertilidad')];

		self::assertSame([2020, 'otro_texto'], array_slice(array_values(self::follow($forms, 2022, 'P1', 'A', 'P1')[2]), 0, 2));
		$forms = [2020 => $form('Infertilidad', 'Matrona'), 2021 => $form('Matrona'), 2022 => $form('Médico', 'Matrona')];
		self::assertSame([2022, 'otro_texto'], array_slice(array_values(self::follow($forms, 2020, 'P1', 'A', 'P1')[3]), 0, 2));
	}

	/** @return array<string, array{list<array>, list<array>, ?string}> the total in row 2 of the form in use, and the rows of the other year */
	public static function totals(): array {
		$total = ['', ['Mujeres', 'Total']];

		return [
			'equal before an ending' => [[$total], [['', ['Total']], $total], null],
			'the only ending' => [[$total], [['', ['Total']]], null],
			'two endings' => [[$total], [['', ['Total']], ['', ['total']]], 'fila_repetida'],
			'two of its own form for one' => [[$total, ['', ['Hombres', 'Total']]], [['', ['Total']]], 'fila_repetida'],
			'one that another total has word for word' => [[$total, ['', ['Total']]], [['', ['Total']]], 'sin_fila'],
			'none' => [[$total], [['', ['Subtotal']]], 'sin_fila'],
			'a row with a código' => [[$total], [['P9', ['Mujeres', 'Total']]], 'sin_fila'],
		];
	}

	/** @dataProvider totals */
	public function testATotalIsTheOnlyOneItCouldBe(array $own, array $other, ?string $reason): void {
		$columnas = [3 => ['TOTAL']];
		$forms = [2021 => self::form(self::seccion('A', $columnas, [['P1', ['Fila']], ...$other])), 2022 => self::form(self::seccion('A', $columnas, [['P1', ['Fila']], ...$own]))];

		self::assertSame($reason, self::follow($forms, 2022, 'P1', 'A', 2, desde: 2021)[2]['motivo'] ?? null);
	}

	/** A total of another sección with the same text is another total, and so is every one of a hoja the year did not have. */
	public function testATotalIsNotLookedForInAnotherSeccion(): void {
		$columnas = [3 => ['TOTAL']];
		$use = self::form(self::seccion('A', $columnas, [['P1', ['Fila']], ['', ['Total']]]));
		$elsewhere = self::form(self::seccion('A', $columnas, [['P1', ['Fila']]]), self::seccion('B', $columnas, [['P2', ['Fila']], ['', ['Total']]], 5));

		self::assertSame('sin_fila', self::follow([2021 => $elsewhere, 2022 => $use], 2022, 'P1', 'A', 2)[2]['motivo']);
		self::assertSame('sin_fila', self::follow([2021 => ['P2' => $use['P1']], 2022 => $use], 2022, 'P1', 'A', 2)[2]['motivo']);
	}

	/** @return array<string, array{array<int, list<string>>, array<int, list<string>>, int|string}> column 3 of the form in use */
	public static function columns(): array {
		return [
			'its whole heading, in another place' => [[3 => ['EDAD', '5 a 9 años']], [3 => ['EDAD', '0 a 4 años'], 7 => ['Edad:', '5 a 9 AÑOS']], 7],
			'its whole heading before one without the first level' => [[3 => ['EDAD', 'Total']], [3 => ['SEXO', 'Total'], 4 => ['EDAD', 'Total']], 4],
			'without the first level' => [[3 => ['EDAD', '5 a 9 años']], [5 => ['RANGO ETARIO', '5 a 9 años']], 5],
			'another has it in the other year' => [[3 => ['EDAD', 'Total']], [5 => ['SEXO', 'Total'], 6 => ['PUEBLO', 'Total']], 'sin_columna'],
			'another has it in the form in use' => [[3 => ['EDAD', 'Total'], 4 => ['SEXO', 'Total']], [5 => ['RANGO ETARIO', 'Total']], 'sin_columna'],
			'one level, and it is another' => [[3 => ['Hombres']], [3 => ['Mujeres']], 'sin_columna'],
			'an ending is not enough' => [[3 => ['EDAD', 'RANGO', 'Total']], [3 => ['Total']], 'sin_columna'],
			'twice in the other year' => [[3 => ['EDAD']], [3 => ['EDAD'], 4 => ['EDAD']], 'columna_repetida'],
			'twice in the form in use' => [[3 => ['EDAD'], 4 => ['EDAD']], [3 => ['EDAD']], 'columna_repetida'],
			'no heading at all' => [[3 => []], [3 => []], 'sin_columna'],
		];
	}

	/** @dataProvider columns */
	public function testWhenTwoColumnsAreTheSame(array $own, array $other, int|string $found): void {
		$rows = [['P1', ['Fila']]];
		[, $cells, $before] = self::follow([2021 => self::form(self::seccion('A', $other, $rows)), 2022 => self::form(self::seccion('A', $own, $rows))], 2022, 'P1', 'A', 'P1', desde: 2021);

		self::assertSame($found, $before['motivo'] ?? $cells[2021]['columna']);
	}

	/** Two rows and two columns of one sección, each with its own reach. */
	public function testEachCellStopsOnItsOwn(): void {
		$forms = [
			2021 => self::form(self::seccion('A', [3 => ['Hombres']], [['P1', ['Fila']], ['P2', ['Otra']]])),
			2022 => self::form(self::seccion('A', [3 => ['Hombres'], 4 => ['Mujeres']], [['P1', ['Fila']], ['P2', ['Segunda']]])),
		];

		$followed = Comparison::follow(static fn (int $anio): array => $forms[$anio] ?? [], 2022, 'P1', 'A', [1 => [3, 4], 2 => [3]], 2021, 2022);

		self::assertSame([1 => [3]], array_map(array_keys(...), $followed['anios'][2021]));
		self::assertSame([1 => [4 => 'sin_columna'], 2 => [3 => 'otro_texto']], array_map(static fn (array $row): array => array_map(static fn (array $end): string => $end['motivo'], $row), $followed['antes']));
		self::assertSame([], $followed['despues']);
	}
}
