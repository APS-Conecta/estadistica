<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use APS\Common\XlsxReader;
use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\ITempManager;
use OCP\Server;

/**
 * «Excel» of «Consultar el REM» at GET rem/excel, each file read back with
 * aps-common's reader: a number is a float here, text a string, a blank null.
 */
final class RemWorkbookTest extends RemTestCase {
	private const GREY = 'Donde dice «no comparable»: en esa fecha, o en un año entre ella y 2026, la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario.';

	private static function answer(int $anio, int $mes, string $serie, string $hoja, string $seccion, mixed ...$more): DataDownloadResponse|DataResponse {
		return Server::get(RemController::class)->excel($anio, $mes, $serie, $hoja, $seccion, ...$more);
	}

	/** @return list<list<string|float|null>> the lines of the file */
	private static function lines(int $anio, int $mes, string $serie, string $hoja, string $seccion, mixed ...$more): array {
		$response = self::answer($anio, $mes, $serie, $hoja, $seccion, ...$more);
		self::assertInstanceOf(DataDownloadResponse::class, $response, json_encode($response instanceof DataResponse ? $response->getData() : null) ?: '');
		$path = (string)tempnam(sys_get_temp_dir(), 'rem');
		try {
			file_put_contents($path, $response->render());
			$rows = XlsxReader::typedRows($path);
		} finally {
			unlink($path);
		}

		return array_map(static fn (array $row): array => array_map(static fn (array $cell): string|float|null => match ($cell['type']) {
			'number' => (float)$cell['text'],
			'text' => $cell['text'],
			'blank' => null,
		}, $row), $rows);
	}

	/** @return list<list<string|float|null>> the lines from the one that starts with $first to the next blank one */
	private static function table(array $lines, string $first): array {
		$from = (int)array_search($first, array_column($lines, 0), true);
		$table = [];
		for ($i = $from; isset($lines[$i]) && $lines[$i] !== [null]; $i++) {
			$table[] = $lines[$i];
		}

		return $table;
	}

	/** @return list<string> the lines over the first table */
	private static function top(array $lines): array {
		return array_column(array_slice($lines, 0, (int)array_search([null], $lines, true)), 0);
	}

	public function testTheSeccionAtADateHasItsFiguresAsNumbersUnderTheFormsHeadings(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004', 2 => '301', 3 => '703']));

		$lines = self::lines(2026, 6, 'P', 'P6', 'A.1');

		self::assertStringStartsWith('REM-P6. POBLACIÓN EN CONTROL PROGRAMA DE SALUD MENTAL', (string)$lines[0][0]);
		self::assertSame(
			['Sección A.1: POBLACIÓN EN CONTROL EN APS AL CORTE', 'Establecimiento 900001', '30 de junio de 2026', 'Fuente: datos públicos DEIS, con cifras hasta junio de 2026.', 'Formulario de 2026: Serie P, hoja P6, sección A.1.', 'Lo que está sin informar queda en blanco, nunca en 0.'],
			array_slice(self::top($lines), 1),
		);
		$table = self::table($lines, 'Fila');
		self::assertSame([['Fila', 'TOTAL', 'TOTAL', 'TOTAL', 'RANGO ETARIO Y SEXO'], [null, 'Ambos sexos', 'Hombres', 'Mujeres', '0 a 4 años'], [null, null, null, null, 'Hombres']], array_map(static fn (array $row): array => array_slice($row, 0, 5), array_slice($table, 0, 3)));
		self::assertSame(['Número de personas en control en el programa', 1004.0, 301.0, 703.0], $table[3]);
		self::assertCount(49, $table[0]);
		self::assertSame(
			['Número de personas en control en el programa', 'FACTORES DE RIESGO Y CONDICIONANTES DE LA SALUD MENTAL'],
			array_slice(array_column($table, 0), 3, 2),
			'a heading of the rows below it is a line of its own',
		);
		self::assertContains(['Abuso sexual (cerrada)'], $table);
	}

	/** The groups of columns and «Solo filas con datos» of the page; a heading with no row left goes. */
	public function testTheColumnsChosenAndTheRowsWithFiguresAloneAreWhatTheFileHas(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004', 2 => '301', 3 => '703']), self::deis(6, 'P6241200', [1 => '0']), self::deis(6, 'P6241300', [4 => '8']));

		$lines = self::lines(2026, 6, 'P', 'P6', 'A.1', columnas: '4,5,6', con_datos: true);

		self::assertSame(['Columnas: TOTAL.', 'Solo filas con datos.'], array_slice(self::top($lines), 6, 2));
		self::assertSame([
			['Fila', 'TOTAL', 'TOTAL', 'TOTAL'],
			[null, 'Ambos sexos', 'Hombres', 'Mujeres'],
			['Número de personas en control en el programa', 1004.0, 301.0, 703.0],
			['FACTORES DE RIESGO Y CONDICIONANTES DE LA SALUD MENTAL'],
			['Violencia física'],
			['Victima', 0.0],
		], self::table($lines, 'Fila'), 'a written zero is 0, and a figure in another column keeps no row');

		self::assertContains(['Ninguna fila tiene cifras.'], self::lines(2026, 6, 'P', 'P6', 'A.2', con_datos: true));
		self::assertContains('El centro no informó esta sección en esa fecha.', self::top(self::lines(2026, 12, 'P', 'P6', 'A.1')));
	}

	/** Every row of A04 N is closed, and so it has no column. */
	public function testASeccionWithNoColumnKeepsItsRows(): void {
		self::load(2026, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), self::deis(1, '19201036', [1 => '2']));

		$closed = [['Muestras procesadas para diagnóstico de Tuberculosis Pulmonar mediante bacteriología (cerrada)']];
		self::assertSame([['Fila'], ...$closed], self::table(self::lines(2026, 1, 'A', 'A04', 'N'), 'Fila'));
		self::assertSame($closed, array_slice(self::table(self::lines(2026, 1, 'A', 'A04', 'N', comparar: '2026'), 'Fila'), -1));
	}

	/** The row «Fila» is another one in 2024, and «Otra» was blank in 2025. */
	public function testTheYearsSideBySideSayWhichDoesNotCompareAndTheChange(): void {
		self::load(2024, 'D', self::yearForm('Hombres', 'Otro texto'), ZipFixture::row(2024, 6, '900001', '15000010', [1 => '9']), ZipFixture::row(2024, 6, '900001', '15000020', [1 => '1']));
		self::load(2025, 'D', self::yearForm('Hombres', 'Fila'), ZipFixture::row(2025, 6, '900001', '15000010', [1 => '3.5']));
		self::load(2026, 'D', self::yearForm('Hombres', 'Fila'), self::deis(6, '15000010', [1 => '1']), self::deis(6, '15000020', [1 => '4']));

		$lines = self::lines(2026, 6, 'D', 'D15', 'A', comparar: '2026,2024,2025');

		self::assertSame(
			['Junio de 2024, 2025 y 2026', 'Fuente (2024): datos públicos DEIS, con cifras hasta junio de 2024.', 'Fuente (2025): datos públicos DEIS, con cifras hasta junio de 2025.', 'Fuente (2026): datos públicos DEIS, con cifras hasta junio de 2026.'],
			array_slice(self::top($lines), 2, 4),
		);
		self::assertContains(self::GREY, self::top($lines));
		self::assertSame([
			['Fila', 'Hombres', 'Hombres', 'Hombres', 'Cambio 2024 a 2026'],
			[null, '2024', '2025', '2026'],
			['Fila', 'no comparable', 3.5, 1.0],
			['Otra', 1.0, null, 4.0, 3.0],
			['TOTAL', 10.0, 3.5, 5.0, -5.0],
		], self::table($lines, 'Fila'));
		self::assertSame([['Fila', 'Mujeres'], [null, '2026'], ['Fila'], ['Otra'], ['TOTAL']], self::table(self::lines(2026, 6, 'D', 'D15', 'A', comparar: '2026', columnas: '4'), 'Fila'), 'one year has no change');
	}

	/** P6 A.1 is the same in 2017 and 2026, and the app has no form of a year between. */
	public function testAYearBehindAFormTheAppHasNotIsExplained(): void {
		self::junes([2017 => [self::MAIN => [1 => '900']], 2026 => [self::MAIN => [1 => '1004']]]);

		$lines = self::lines(2026, 6, 'P', 'P6', 'A.1', comparar: '2017,2026');

		self::assertContains(['Número de personas en control en el programa', 'no comparable', 1004.0], self::table($lines, 'Fila'));
		self::assertContains(self::GREY, self::top($lines));
	}

	/** A19b A: a month with no figure, a column whose months are not added, and a planilla of one of the months. */
	public function testSinceJanuaryTheFileAddsWhatTheYearsSideBySideAdd(): void {
		self::load(2026, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), self::deis(1, '19201036', [1 => '2', 7 => '9']), self::deis(3, '19201036', [1 => '3', 7 => '8']), self::deis(3, '19201037', [7 => '1']));
		$this->db()->executeStatement(
			"INSERT INTO *PREFIX*estadistica_planilla (file_id, name, mtime, context, serie, anio, mes, estab, checked_at) VALUES (-300, 'p.xlsm', ?, 'test', 'A', 2026, 2, 900001, 0)",
			[(int)strtotime('2026-03-02 12:00 UTC')],
		);

		$lines = self::lines(2026, 3, 'A', 'A19b', 'A', columnas: '3,9', desde_enero: true, con_datos: true);

		self::assertSame(
			['Enero a marzo de 2026', 'Fuente (enero y marzo): datos públicos DEIS, con cifras hasta marzo de 2026.', 'Fuente (febrero): planilla del establecimiento, guardada el 2 de marzo de 2026.'],
			array_slice(self::top($lines), 3, 3),
		);
		self::assertSame(['Trato no amable, digno ni respetuoso', 5.0, 'no se suma'], self::table($lines, 'Fila')[2]);
		self::assertSame(['Meses sin cifra, que no suman nada: febrero de 2026.'], end($lines));

		$years = self::lines(2026, 3, 'A', 'A19b', 'A', comparar: '2026', columnas: '3', desde_enero: true, con_datos: true);
		self::assertSame(['Trato no amable, digno ni respetuoso', 5.0], self::table($years, 'Fila')[3]);
		self::assertContains('Fuente: datos públicos DEIS y planilla del establecimiento.', self::top($years));
		self::assertSame(['Meses sin cifra, que no suman nada: febrero de 2026.'], end($years));
	}

	public function testTheRowHasEveryColumnWithTheYearBeforeAndThenItsTotalAtEveryDate(): void {
		self::junes([2025 => [self::MAIN => [1 => '1440', 4 => '7']]]);
		self::loadP(self::deis(6, self::MAIN, [1 => '1004', 2 => '301', 3 => '703', 4 => '6']));

		$lines = self::lines(2026, 6, 'P', 'P6', 'A.1', fila: self::MAIN);

		self::assertSame(
			[
				'Fila: Número de personas en control en el programa', 'Establecimiento 900001', '30 de junio de 2026',
				'Fuente (30 de junio de 2026): datos públicos DEIS, con cifras hasta junio de 2026.', 'Fuente (30 de junio de 2025): datos públicos DEIS, con cifras hasta junio de 2025.',
				'Formulario de 2026: Serie P, hoja P6, sección A.1, fila 13, código P6221000.',
			],
			array_slice(self::top($lines), 2, 6),
		);
		$table = self::table($lines, 'Columna');
		self::assertSame([
			['Columna', null, null, '30 de junio de 2026', '30 de junio de 2025'],
			['TOTAL', 'Ambos sexos', null, 1004.0, 1440.0],
			['TOTAL', 'Hombres', null, 301.0],
			['TOTAL', 'Mujeres', null, 703.0],
			['RANGO ETARIO Y SEXO', '0 a 4 años', 'Hombres', 6.0, 7.0],
		], array_slice($table, 0, 5));
		self::assertCount(49, $table);
		self::assertSame([
			['En cada corte', 'TOTAL, Ambos sexos', 'Fuente'],
			['30 de junio de 2025', 1440.0, 'datos públicos DEIS, con cifras hasta junio de 2025'],
			['30 de junio de 2026', 1004.0, 'datos públicos DEIS, con cifras hasta junio de 2026'],
		], self::table($lines, 'En cada corte'));
	}

	/** Its form of 2020 has other ages than the one of 2026. */
	public function testTheRowByYearsHasItsChangeAndSaysWhichYearHadOtherAges(): void {
		self::junes([2020 => ['P1010100' => [1 => '150']], 2021 => [], 2022 => [], 2023 => [], 2024 => [], 2025 => [], 2026 => ['P1010100' => [1 => '200', 2 => '5']]]);

		$lines = self::lines(2026, 6, 'P', 'P1', 'A', fila: 'P1010100', comparar: '2020,2026');

		self::assertSame([['Columna', '2020', '2026', 'Cambio 2020 a 2026'], ['TOTAL', 150.0, 200.0, 50.0]], array_map(array_values(...), array_map(static fn (array $row): array => array_filter($row, static fn (string|float|null $cell): bool => $cell !== null), array_slice(self::table($lines, 'Columna'), 0, 2))));
		self::assertContains('En 2020 el formulario tenía otras edades, que aquí no se muestran: las columnas son las del formulario de 2026.', self::top($lines));
	}

	/** A19b A over two years: the months of each, and those its total has no figure in, though another column has one. */
	public function testTheRowSinceJanuaryAddsItsMonthsAndListsThemOneByOne(): void {
		foreach ([2025 => 4, 2026 => 2] as $anio => $figure) {
			self::load($anio, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), ZipFixture::row($anio, 1, '900001', '19201036', [1 => (string)$figure, 7 => '9']), ZipFixture::row($anio, 2, '900001', '19201037', [1 => '1']), ZipFixture::row($anio, 2, '900001', '19201036', [4 => '1']), ZipFixture::row($anio, 3, '900001', '19201036', [1 => '3', 7 => '8']));
		}

		$lines = self::lines(2026, 3, 'A', 'A19b', 'A', fila: '19201036', desde_enero: true);

		$table = self::table($lines, 'Columna');
		self::assertSame(['Enero a marzo de 2026', 'Enero a marzo de 2025'], array_slice($table[0], -2));
		self::assertSame([5.0, 7.0], array_slice($table[1], -2));
		self::assertSame(['no se suma', 'no se suma'], array_slice($table[7], -2));
		self::assertContains('Meses sin cifra, que no suman nada: febrero de 2025 y febrero de 2026.', self::top($lines));
		self::assertSame([4.0, null, 3.0, 2.0, null, 3.0], array_slice(array_column(self::table($lines, 'Mes a mes'), 1), 1));
	}

	/** A06 C.2: its second column has a figure in the month the first lacks, and none in the others. */
	public function testARowWithNoTotalNamesTheMonthsItsFirstColumnIsWithout(): void {
		self::load(2026, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), self::deis(1, '06905500', [1 => '2']), self::deis(2, '06905500', [2 => '1']), self::deis(3, '06905500', [1 => '3']));

		self::assertContains('Meses sin cifra, que no suman nada: febrero de 2026.', self::top(self::lines(2026, 3, 'A', 'A06', 'C.2', fila: '06905500', desde_enero: true)));
	}

	public function testARowWithNothingToShowSaysWhy(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));

		foreach ([
			'El formulario de 2026 tiene cerrada esta fila.' => [6, '21'],
			'El centro no tiene cifras de la Serie P en esa fecha.' => [12, self::MAIN],
		] as $sentence => [$mes, $fila]) {
			$lines = self::lines(2026, $mes, 'P', 'P6', 'A.1', fila: $fila);

			self::assertContains([$sentence], $lines);
			self::assertNotContains([null], $lines, 'and has no table');
		}
	}

	/** A hoja made up for this: what a total adds from another hoja and takes away, one with no formula, and one DEIS's file leaves without a cell. */
	public function testATotalSaysWhatItAddsAndWhereItCannotBeRead(): void {
		self::load(2026, 'D', (string)file_get_contents(XlsxFixture::workbook([
			'D15' => [
				1 => ['B' => 'SECCIÓN A: MOVIMIENTO'],
				2 => ['B' => 'PRODUCTO', 'C' => 'Kilos', 'D' => 'Cajas'],
				3 => ['A' => '15000010', 'B' => 'Recibido', 'C' => 'COL01', 'D' => 'COL02'],
				4 => ['A' => '15000020', 'B' => 'Entregado', 'C' => 'COL01', 'D' => 'COL02'],
				5 => ['B' => 'Saldo', 'C' => ['C3+D16!C3-C4', 0], 'D' => ['D4', 0]],
				6 => ['B' => 'TOTAL'],
				7 => ['B' => 'TOTAL DE TODO', 'C' => ['C3+C4', 0], 'D' => ['D3+D4', 0]],
			],
			'D16' => [
				1 => ['B' => 'SECCIÓN A: OTRA'],
				2 => ['B' => 'PRODUCTO', 'C' => 'Kilos', 'D' => 'Cajas'],
				3 => ['A' => '16000010', 'B' => 'Donado', 'C' => 'COL01', 'D' => 'COL02'],
				4 => ['A' => '16000020', 'B' => 'Sin su columna', 'D' => 'COL02'],
				5 => ['B' => 'TOTAL', 'C' => ['C3+C4', 0], 'D' => ['D3+D4', 0]],
			],
		])), self::deis(2, '15000010', [1 => '10', 2 => '1']), self::deis(2, '15000020', [1 => '4']), self::deis(2, '16000010', [1 => '3']));

		$lines = self::lines(2026, 2, 'D', 'D15', 'A');
		self::assertSame([['Fila', 'Kilos', 'Cajas'], ['Recibido', 10.0, 1.0], ['Entregado', 4.0], ['Saldo', 9.0], ['TOTAL', 'el archivo del DEIS no permite saberlo', 'el archivo del DEIS no permite saberlo'], ['TOTAL DE TODO', 14.0, 1.0]], self::table($lines, 'Fila'));
		self::assertSame([['«Saldo» suma estas filas: «Recibido», «Entregado», «Donado» (hoja D16, sección A); resta estas filas: «Entregado»; suma menos filas en estas columnas: «Cajas».']], array_slice($lines, -1));

		$row = self::top(self::lines(2026, 2, 'D', 'D15', 'A', fila: '7'));
		self::assertSame(['Esta fila es un total del formulario y no tiene código.', 'Suma todas las filas de su tabla.'], array_slice($row, 6, 2));

		$other = self::lines(2026, 2, 'D', 'D16', 'A');
		self::assertContains('En las filas con †, el archivo del DEIS de 2026 no dice en qué columna va una cifra, y esa cifra queda en blanco.', self::top($other));
		self::assertSame([['Donado', 3.0], ['Sin su columna †'], ['TOTAL', 'el archivo del DEIS no permite saberlo']], array_slice(self::table($other, 'Fila'), 1));
	}

	/** Excel runs a formula only from a cell that is one: the file has none, and no text in the place of a number. */
	public function testATextThatLooksLikeAFormulaStaysText(): void {
		self::load(2026, 'D', (string)file_get_contents(XlsxFixture::workbook(['D15' => [
			1 => ['B' => 'SECCIÓN A: =1+1'],
			2 => ['B' => 'PRODUCTO', 'C' => '@SUM(A1)'],
			3 => ['A' => '15000010', 'B' => '=2+2', 'C' => 'COL01'],
			4 => ['A' => '15000020', 'B' => '+3', 'C' => 'COL01'],
			5 => ['A' => '15000030', 'B' => '-4', 'C' => 'COL01'],
			6 => ['A' => '15000040', 'B' => '@SUM(A1)', 'C' => 'COL01'],
		]])), self::deis(2, '15000010', [1 => '-7']));

		self::assertSame([['Fila', '@SUM(A1)'], ['=2+2', -7.0], ['+3'], ['-4'], ['@SUM(A1)']], self::table(self::lines(2026, 2, 'D', 'D15', 'A'), 'Fila'));
	}

	public function testTheNameSaysHojaSeccionAndDateAndNothingStaysOnTheServer(): void {
		self::junes([2025 => [self::MAIN => [1 => '1440']]]);
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$files = static fn (): array => glob(Server::get(ITempManager::class)->getTempBaseDir() . '/*') ?: [];
		$before = $files();

		foreach ([
			'REM-P6-A.1-2026-06.xlsx' => [],
			'REM-P6-A.1-2026-06-desde-enero.xlsx' => ['desde_enero' => true],
			'REM-P6-A.1-2025-2026-mes-06.xlsx' => ['comparar' => '2026,2025'],
			'REM-P6-A.1-fila-13-2026-06.xlsx' => ['fila' => self::MAIN],
		] as $name => $more) {
			$headers = self::answer(2026, 6, 'P', 'P6', 'A.1', ...$more)->getHeaders();

			self::assertSame(["attachment; filename=$name", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], [$headers['Content-Disposition'], $headers['Content-Type']]);
		}
		self::assertSame([], array_diff($files(), $before));
	}

	/** Serie BS has no letters, and A09 G a row whose figures DEIS's file puts in no column. */
	public function testASeccionWithNoLetterAndARowWithNoColumnSaySo(): void {
		self::load(2026, 'BS', (string)file_get_contents(XlsxFixture::official('BS', 2026)), self::deis(1, self::MAIN, [1 => '1']));
		self::load(2026, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), self::deis(1, '19201036', [1 => '2']));

		$top = self::top(self::lines(2026, 1, 'BS', 'B', '64'));
		self::assertStringStartsWith('ATENCIÓN ABIERTA: CONSULTAS POR OTROS PROFESIONALES', $top[1]);
		self::assertContains('Formulario de 2026: Serie BS, hoja B, sección de la fila 64.', $top);
		self::assertContains(['El archivo del DEIS de 2026 no dice en qué columna va cada cifra de esta fila.'], self::lines(2026, 1, 'A', 'A09', 'G', fila: '09601168'));
	}

	public function testTheCentreHasItsNameInTheRegister(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$this->db()->executeStatement("INSERT INTO *PREFIX*estadistica_establishment (estab, nombre) VALUES (900001, 'Centro Uno')");
		try {
			self::assertSame('Centro Uno', self::top(self::lines(2026, 6, 'P', 'P6', 'A.1'))[2]);
		} finally {
			$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_establishment WHERE estab = 900001');
		}
	}

	public function testWhatTheFormDoesNotHaveIsRefusedWithASentence(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));

		foreach ([
			'a month there is not' => [['mes' => 13], 'Ese mes no existe.'],
			'a month before the first' => [['mes' => 0], 'Ese mes no existe.'],
			'a sección' => [['seccion' => 'Z'], 'La hoja P6 de 2026 no tiene esa sección.'],
			'a column' => [['columnas' => '4,999'], 'Esa sección no tiene esa columna.'],
			'a column that is no number' => [['columnas' => 'x'], 'Esa sección no tiene esa columna.'],
			'a column by years' => [['columnas' => '999', 'comparar' => '2026'], 'Esa sección no tiene esa columna.'],
			'two columns by years' => [['columnas' => '4,5', 'comparar' => '2026'], 'Al comparar años se muestra una sola columna.'],
			'a year with no figure' => [['comparar' => '2026', 'mes' => 12], 'El centro no tiene cifras de la Serie P en el mes 12 de 2026.'],
			'a year with no figure, of a row' => [['comparar' => '2026', 'mes' => 12, 'fila' => self::MAIN], 'El centro no tiene cifras de la Serie P en el mes 12 de 2026.'],
			'a row' => [['fila' => 'P1206010'], 'Esa fila no está en la sección del formulario de 2026.'],
		] as $what => [$asked, $sentence]) {
			$response = self::answer(...$asked + ['anio' => 2026, 'mes' => 6, 'serie' => 'P', 'hoja' => 'P6', 'seccion' => 'A.1']);

			self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => $sentence]], [$response->getStatus(), $response instanceof DataResponse ? $response->getData() : null], $what);
		}
	}
}
