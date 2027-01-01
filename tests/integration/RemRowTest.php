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
}
