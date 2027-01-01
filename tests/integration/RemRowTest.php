<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\AppFramework\Http;
use OCP\Server;

/** «Consultar el REM» at GET rem/fila: one row, in each of its columns at every date. */
final class RemRowTest extends RemTestCase {
	/** The ages of P6 A.1's main row in June 2026, as COL04 on: hombres and mujeres of each, in turns. */
	private const AGES = [6, 4, 41, 23, 52, 61, 30, 72, 18, 49, 15, 50, 14, 47, 13, 52, 17, 55, 16, 50, 15, 54, 14, 52, 15, 49, 13, 35, 10, 24, 7, 15, 5, 11];

	private static function row(int $anio, string $hoja, string $seccion, string $fila, ?int $de = null, string $serie = 'P'): array {
		$response = Server::get(RemController::class)->fila($anio, $serie, $hoja, $seccion, $fila, $de);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');

		return $response->getData();
	}

	/** @return array<int, array<string, array{?float, string}>> column → date → its figure and what it is */
	private static function cells(array $row): array {
		$cells = [];
		foreach ($row['columnas'] as $one) {
			$cells[$one['columna']] = array_combine(array_column($row['fechas'], 'mes'), array_map(null, $one['cifras'], $one['estados']));
		}

		return $cells;
	}

	public function testTheMainRowHasItsTotalsItsAgesAndTheYearBefore(): void {
		self::junes([2025 => [self::MAIN => [1 => '1440']]]);
		$figures = [1004, 301, 703, ...self::AGES];
		self::loadP(self::deis(6, self::MAIN, array_combine(range(1, count($figures)), array_map(strval(...), $figures))));

		$row = self::row(2026, 'P6', 'A.1', self::MAIN);

		self::assertSame([13, self::MAIN, ['Número de personas en control en el programa'], false], [$row['fila'], $row['codigo'], $row['niveles'], $row['cerrada']]);
		self::assertSame([
			['mes' => '2025-06', 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2025-06'],
			['mes' => '2026-06', 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2026-06'],
		], $row['fechas']);
		$cells = self::cells($row);
		self::assertSame([1004.0, 301.0, 703.0], array_map(static fn (int $columna): ?float => $cells[$columna]['2026-06'][0], $row['totales']));
		self::assertSame([1440.0, 'cifra'], $cells[$row['totales'][0]]['2025-06']);
		self::assertSame([null, 'sin_informar'], $cells[$row['totales'][1]]['2025-06'], 'a blank is no 0');

		self::assertCount(1, $row['grupos']);
		['niveles' => $niveles, 'total' => $total, 'edades' => $edades] = $row['grupos'][0];
		self::assertSame([['RANGO ETARIO Y SEXO'], ['todos' => null, 'hombres' => $row['totales'][1], 'mujeres' => $row['totales'][2]]], [$niveles, $total]);
		self::assertSame(['0 a 4 años', '80 y más años', 17], [$edades[0]['edad'], $edades[16]['edad'], count($edades)]);
		$sum = static fn (string $sexo): float => array_sum(array_map(static fn (array $edad): ?float => $cells[$edad[$sexo]]['2026-06'][0], $edades));
		self::assertSame([301.0, 703.0], [$sum('hombres'), $sum('mujeres')], 'the ages add up to 1.004');
		self::assertSame('Gestantes', array_column($row['columnas'], 'niveles', 'columna')[$row['otras'][0]][0]);
		self::assertCount(11, $row['otras']);
	}

	/** P1 A writes «que padecen» in 2020 and not after; the years before it do not compare either. */
	public function testARowWhoseTextChangedSaysSinceWhenItComparesAndTheOtherText(): void {
		self::junes([2019 => ['P1060010' => [1 => '9']], 2020 => ['P1060010' => [1 => '8']], 2021 => ['P1060010' => [1 => '7']], 2022 => [], 2023 => [], 2024 => [], 2025 => [], 2026 => ['P1060010' => [1 => '5']]]);

		$total = self::row(2026, 'P1', 'A', 'P1060010')['columnas'][0];

		self::assertSame([[null, null, 7.0, 5.0], ['no_comparable', 'no_comparable', 'cifra', 'cifra']], [$total['cifras'], $total['estados']]);
		self::assertSame(['anio' => 2020, 'motivo' => 'otro_texto', 'niveles' => ['Mujeres en control que padecen enfermedad cardiovascular (DM-HTA)']], $total['antes']);
		self::assertNull($total['despues']);
	}

	/** Nobody filled the row in June 2020, a date other rows have. */
	public function testTheMainRowComparesInEveryJuneFrom2019(): void {
		$junes = [2019 => '1127', 2021 => '1872', 2022 => '2263', 2023 => '2146', 2024 => '1777', 2025 => '1440', 2026 => '1004'];
		self::junes([2020 => ['P1010100' => [1 => '9']]] + array_map(static fn (string $figure): array => [self::MAIN => [1 => $figure]], $junes));

		$row = self::row(2026, 'P6', 'A.1', self::MAIN);

		self::assertSame(array_map(static fn (int $anio): string => "$anio-06", range(2019, 2026)), array_column($row['fechas'], 'mes'));
		self::assertSame([1127.0, null, 1872.0, 2263.0, 2146.0, 1777.0, 1440.0, 1004.0], $row['columnas'][0]['cifras']);
		self::assertSame(['cifra', 'sin_informar', ...array_fill(0, 6, 'cifra')], $row['columnas'][0]['estados']);
		self::assertSame([], $row['otras_edades'], 'every one of those forms has the same ages');
	}

	/**
	 * P1 A counts «55 y más años» up to 2020; from 2021 to 2024 it has fewer of the ages of 2026, and none of its own. In P4 C
	 * every column is an age, and 2020 has none of the ones of 2024. P9 A says «Adolescentes 10 a 14 años» up to 2024 and
	 * «10 a 14 años» in 2026: the same age.
	 */
	public function testItSaysWhichYearsHadAgesTheFormInUseDoesNot(): void {
		self::junes(array_fill_keys([2018, 2019, 2020, 2021, 2022, 2023, 2024, 2025, 2026], ['P1010100' => [1 => '9'], 'P4201500' => [1 => '9'], 'P9100100' => [1 => '9']]));

		self::assertSame([2018, 2019, 2020], self::row(2026, 'P1', 'A', 'P1010100')['otras_edades']);
		self::assertSame([2021, 2022, 2023, 2024, 2025, 2026], self::row(2020, 'P1', 'A', 'P1010100')['otras_edades']);
		self::assertSame([2020], self::row(2024, 'P4', 'C', 'P4201500')['otras_edades'], 'the year it stops comparing at; none is followed past it');
		self::assertSame([], self::row(2026, 'P9', 'A', 'P9100100')['otras_edades'], 'the same ages in other words');
	}

	public function testARowWithNoFigureAndOneWithOnlyZerosOpen(): void {
		self::junes([2025 => [self::MAIN => [1 => '1440'], 'P6241200' => [1 => '0']]]);
		self::loadP(self::deis(6, 'P6241200', [1 => '0', 2 => '0']));

		$blank = self::row(2026, 'P6', 'A.1', 'P6241210');
		self::assertSame([[null, null], ['sin_informar', 'sin_informar']], [$blank['columnas'][0]['cifras'], $blank['columnas'][0]['estados']]);
		self::assertSame([0.0, 0.0], self::row(2026, 'P6', 'A.1', 'P6241200')['columnas'][0]['cifras']);
	}

	public function testARowOfAFormNoLongerInUseOpensInItsYearAndTheNextOneSaysItHasNone(): void {
		self::junes([2019 => ['P6230600' => [1 => '4']], 2026 => [self::MAIN => [1 => '1004']]]);

		$row = self::row(2019, 'P6', 'A.1', 'P6230600');
		self::assertSame([[4.0, null], ['cifra', 'no_comparable']], [$row['columnas'][0]['cifras'], $row['columnas'][0]['estados']]);
		self::assertSame('sin_formulario', $row['columnas'][0]['despues']['motivo'], 'the instance of this test holds no form of 2020');

		self::assertRefused('Esa fila no está en la sección del formulario de 2026.', 2026, 'P', 'P6', 'A.1', 'P6230600', 2019);
	}

	/** The form gives a total no código: its number names it, in the form of the year the address says. */
	public function testATotalIsNamedByItsNumberInTheFormOfAYear(): void {
		$moved = static fn (string $total): string => (string)file_get_contents(XlsxFixture::workbook(['D15' => [
			1 => ['B' => 'SECCIÓN A: MOVIMIENTO'],
			2 => ['B' => 'PRODUCTO', 'C' => 'Hombres', 'D' => 'Mujeres'],
			3 => ['A' => '15000010', 'B' => 'Fila', 'C' => 'COL01', 'D' => 'COL02'],
			4 => ['B' => $total, 'C' => ['C3', 0], 'D' => ['D3', 0]],
		]]));
		self::load(2024, 'D', $moved('TOTAL GENERAL'), ZipFixture::row(2024, 6, '900001', '15000010', [1 => '9']));
		self::load(2025, 'D', $moved('TOTAL'), ZipFixture::row(2025, 6, '900001', '15000010', [1 => '3', 2 => '1']));
		self::load(2026, 'D', self::yearForm('Hombres', 'Fila'), self::deis(6, '15000010', [1 => '1']), self::deis(6, '15000020', [1 => '4']));

		foreach ([self::row(2026, 'D15', 'A', '5', serie: 'D'), self::row(2026, 'D15', 'A', '4', 2025, 'D')] as $row) {
			self::assertSame([5, null, [null, 3.0, 5.0], ['no_comparable', 'cifra', 'cifra']], [$row['fila'], $row['codigo'], $row['columnas'][0]['cifras'], $row['columnas'][0]['estados']]);
		}
		self::assertRefused('Esa fila no está en la sección del formulario de 2026.', 2026, 'D', 'D15', 'A', '4', 2024);
	}

	/** «Abuso sexual» is closed in 2026: it has no código and no column. */
	public function testAClosedRowHasNoColumn(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));

		$row = self::row(2026, 'P6', 'A.1', '21');

		self::assertSame([true, [], [], [], []], [$row['cerrada'], $row['columnas'], $row['totales'], $row['grupos'], $row['otras']]);
	}

	/** @return array<string, array{list<mixed>, string}> */
	public static function absent(): array {
		return [
			'a código of another sección' => [[2026, 'P', 'P6', 'A.1', 'P1206010'], 'Esa fila no está en la sección del formulario de 2026.'],
			'a heading' => [[2026, 'P', 'P6', 'A.1', '14'], 'Esa fila no está en la sección del formulario de 2026.'],
			'the number of a row with a código' => [[2026, 'P', 'P6', 'A.1', '13'], 'Esa fila no está en la sección del formulario de 2026.'],
			'a sección' => [[2026, 'P', 'P6', 'Z', self::MAIN], 'La hoja P6 de 2026 no tiene esa sección.'],
		];
	}

	/** @dataProvider absent */
	public function testARowTheFormDoesNotHaveIsRefusedWithASentence(array $arguments, string $sentence): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));

		self::assertRefused($sentence, ...$arguments);
	}

	private static function assertRefused(string $sentence, mixed ...$arguments): void {
		$response = Server::get(RemController::class)->fila(...$arguments);

		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => $sentence]], [$response->getStatus(), $response->getData()]);
	}

	/** GET rem/fila with marcar, each of its cosas and of its faltan in words: the headings and the newest figure of a column. */
	private static function marked(string $marcar, int $anio = 2026, ?int $de = null): array {
		$response = Server::get(RemController::class)->fila($anio, 'P', 'P6', 'A.1', self::MAIN, $de, $marcar);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');
		['marcas' => $marks, 'columnas' => $columnas] = $response->getData();
		$of = array_column($columnas, null, 'columna');
		$say = static fn (int $columna): string => implode(' › ', $of[$columna]['niveles']) . ' ' . json_encode(array_slice($of[$columna]['cifras'], -1)[0]);

		return [array_map(static fn (array $cosa): array => array_map($say, $cosa), $marks['cosas']), $marks['faltan'], $marks['edades']];
	}

	/** DEIS writes 15 to 19 in COL10 and COL11, and «Migrantes» in COL42 and COL43. */
	public function testWhatIsAskedOfTheMainRowIsItsOwnFiguresAndNeverAnEstimate(): void {
		self::junes([2026 => [self::MAIN => [1 => '1004', 2 => '301', 3 => '703', 10 => '45', 11 => '83', 42 => '7', 43 => '12']]]);
		$row = self::row(2026, 'P6', 'A.1', self::MAIN);
		self::assertSame(['cosas' => [], 'faltan' => [], 'edades' => []], $row['marcas'], 'nothing is asked');
		$migrantes = implode('.', array_column(array_filter($row['columnas'], static fn (array $one): bool => $one['niveles'][0] === 'Migrantes'), 'columna'));
		$age = ['RANGO ETARIO Y SEXO › 15 a 19 años › Hombres 45', 'RANGO ETARIO Y SEXO › 15 a 19 años › Mujeres 83'];

		self::assertSame([[$age], [], []], self::marked('15 a 19 anos'));
		self::assertSame([[[$age[1]]], [], []], self::marked('15 a 19 años,mujeres'), 'with its accent too');
		self::assertSame([[['T O T A L › Mujeres 703']], [], []], self::marked('mujeres'));
		self::assertSame([[$age, ['Migrantes › Hombres 7', 'Migrantes › Mujeres 12']], [], []], self::marked("15 a 19 anos,$migrantes"), 'the form does not cross them');
		[$cosas, $faltan, $edades] = self::marked('12 a 13 anos');
		self::assertSame([[], ['12 a 13 anos'], 17, '0 a 4 años', '80 y más años'], [$cosas, $faltan, count($edades), $edades[0], $edades[16]]);
	}

	/**
	 * The columns of marcar are of the form that names the row; the year shown has them in its own places: «Plan Cuidado
	 * Integral Elaborado» is COL45 in 2022 and COL46 in 2026. Until 2022 «Migrantes» had another title, so it is not the same.
	 */
	public function testWhatIsAskedIsFoundInTheFormOfEachYear(): void {
		self::junes([2022 => [self::MAIN => [1 => '9', 10 => '4', 11 => '5', 45 => '6']], 2026 => []]);
		$columns = static fn (int $anio, string $level): array => array_column(array_filter(self::row($anio, 'P6', 'A.1', self::MAIN)['columnas'], static fn (array $one): bool => $one['niveles'][0] === $level), 'columna');
		$plan = $columns(2026, 'Plan Cuidado Integral Elaborado');
		self::assertNotSame($plan, $columns(2022, 'Plan Cuidado Integral Elaborado'), 'this test needs it in another place');

		$age = 'GRUPO DE EDAD (en años) › 15 a 19 años';
		self::assertSame([[["$age › Hombres 4", "$age › Mujeres 5"], ['Plan Cuidado Integral Elaborado 6']], [], []], self::marked('15 a 19 anos,' . $plan[0], 2022, 2026));
		$migrantes = implode('.', $columns(2026, 'Migrantes'));
		self::assertSame([[], [$migrantes], []], self::marked($migrantes, 2022, 2026));
	}

	public function testAMarkThatIsNoneIsRefused(): void {
		self::junes([2026 => []]);
		foreach (['xqzt', '15 a 19 anos,', '1.', '2026', 'mujeres,otra'] as $marcar) {
			$response = Server::get(RemController::class)->fila(2026, 'P', 'P6', 'A.1', self::MAIN, null, $marcar);
			$isNumber = $marcar === '2026';
			self::assertSame($isNumber ? Http::STATUS_OK : Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus(), $marcar);
			self::assertSame($isNumber ? ['2026'] : 'La app no entiende qué marcar en esa fila.', $isNumber ? $response->getData()['marcas']['faltan'] : $response->getData()['message'], $marcar);
		}
	}
}
