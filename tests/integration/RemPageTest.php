<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\AppFramework\Http;
use OCP\Server;

/**
 * «Consultar el REM» at its two routes, against the instance's real
 * PostgreSQL: the index of a year and a sección with the year's figures. The
 * form is DEIS's own 2026 diccionario of Serie P and the rows are written here
 * as DEIS publishes them, loaded the way the job loads them.
 *
 * 2017, 2025 and 2026 are these tests' own years: they skip themselves on an
 * instance that holds one of them.
 */
final class RemPageTest extends IntegrationTestCase {
	private const TABLES = ['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_hoja', 'estadistica_dictionary', 'estadistica_planilla', 'estadistica_planilla_rem'];

	/** P6 A.1's main row: «Número de personas en control en el programa». */
	private const MAIN = 'P6221000';

	private bool $isOurs = false;

	protected function setUp(): void {
		parent::setUp();
		foreach (self::TABLES as $table) {
			if ((int)$this->db()->executeQuery("SELECT count(*) FROM *PREFIX*$table WHERE anio IN (2017, 2025, 2026)")->fetchOne() > 0) {
				self::markTestSkipped("this instance holds 2017, 2025 or 2026 in $table");
			}
		}
		$this->isOurs = true;
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');
	}

	protected function tearDown(): void {
		foreach ($this->isOurs ? self::TABLES : [] as $table) {
			$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio IN (2017, 2025, 2026)");
		}
		ZipFixture::cleanup();
		XlsxFixture::cleanup();
		parent::tearDown();
	}

	/** Serie P of 2026 as DEIS's zip brings it: its diccionario and $rows. */
	private static function loadP(string ...$rows): void {
		self::load(2026, 'P', (string)file_get_contents(XlsxFixture::official('P', 2026)), ...$rows);
	}

	private static function load(int $anio, string $serie, string $dictionary, string ...$rows): void {
		$zip = ZipFixture::zip([
			"Datos/Serie$serie$anio.csv" => ZipFixture::header() . implode($rows),
			'Diccionarios/DICCIONARIO CODIGOS S' . $serie . '_' . ($anio % 100) . '_V1.0.xlsm' => $dictionary,
		]);
		Server::get(RemImporter::class)->import(new LocalRange($zip), $anio, $serie, IngestState::ORIGIN_FILE);
	}

	/** Serie P of 2017 the same way: its form is another one. */
	private static function loadP2017(string ...$rows): void {
		self::load(2017, 'P', (string)file_get_contents(XlsxFixture::official('P', 2017)), ...$rows);
	}

	/** The row DEIS publishes for a month of 2026: $cols, COLnn → figure. */
	private static function deis(int $mes, string $codigo, array $cols): string {
		return ZipFixture::row(2026, $mes, '900001', $codigo, $cols);
	}

	/** A row of another centre, as an install that stored the whole country held it: a load leaves none. */
	private function otherCentre(string $codigo): void {
		$this->db()->executeStatement(
			"INSERT INTO *PREFIX*estadistica_rem (serie, anio, mes, estab, codigo, col01, col02, col03) VALUES ('P', 2026, 12, 900002, ?, 9999, 9999, 9999)",
			[$codigo],
		);
	}

	/** A read planilla of a month of Serie P 2026, saved on the day $day: $cols by código, a column left out blank. */
	private function planilla(int $id, int $mes, string $day, array $rows): void {
		$this->db()->executeStatement(
			'INSERT INTO *PREFIX*estadistica_planilla (file_id, name, mtime, context, serie, anio, mes, estab, checked_at) VALUES (?, ?, ?, ?, ?, 2026, ?, 900001, 0)',
			[$id, 'p.xlsm', (int)strtotime("$day 12:00 UTC"), 'test', 'P', $mes],
		);
		foreach ($rows as $codigo => $cols) {
			$names = implode('', array_map(static fn (int $n): string => sprintf(', col%02d', $n), array_keys($cols)));
			$this->db()->executeStatement(
				"INSERT INTO *PREFIX*estadistica_planilla_rem (file_id, serie, anio, mes, estab, codigo$names) VALUES (?, 'P', 2026, ?, 900001, ?" . str_repeat(', ?', count($cols)) . ')',
				[$id, $mes, $codigo, ...array_values($cols)],
			);
		}
	}

	private static function seccion(string $seccion, string $hoja = 'P6', string $serie = 'P', int $anio = 2026, ?int $de = null): array {
		$response = Server::get(RemController::class)->seccion($anio, $serie, $hoja, $seccion, $de);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');

		return $response->getData();
	}

	/** @return array<string, mixed> the sección's row in row $fila of the form */
	private static function fila(array $seccion, int $fila): array {
		return array_column(array_merge(...array_column($seccion['tablas'], 'filas')), null, 'fila')[$fila];
	}

	/** @return list<?float> the first $n figures of row $fila at the date $mes */
	private static function figures(array $seccion, int $fila, string $mes, int $n = 3): array {
		return array_slice(self::fila($seccion, $fila)['cifras'][array_search($mes, array_column($seccion['fechas'], 'mes'), true)], 0, $n);
	}

	public function testASeccionShowsTheFormAndOurFiguresAsDeisPublishesThem(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004', 2 => '301', 3 => '703']));
		$this->otherCentre(self::MAIN);

		$seccion = self::seccion('A.1');

		self::assertSame(['P6', 'A.1', 'POBLACIÓN EN CONTROL EN APS AL CORTE', '2026-06'], [$seccion['hoja'], $seccion['letra'], $seccion['titulo'], $seccion['fecha']]);
		self::assertStringStartsWith('REM-P6. POBLACIÓN EN CONTROL PROGRAMA DE SALUD MENTAL', $seccion['hoja_titulo']);
		self::assertSame([['mes' => '2026-06', 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2026-06']], $seccion['fechas']);
		$tabla = $seccion['tablas'][0];
		self::assertSame([['T O T A L', 'Ambos sexos'], ['T O T A L', 'Hombres'], ['T O T A L', 'Mujeres'], ['RANGO ETARIO Y SEXO', '0 a 4 años', 'Hombres']], array_slice(array_column($tabla['columnas'], 'niveles'), 0, 4));
		self::assertSame(['Número de personas en control en el programa'], $tabla['filas'][0]['niveles']);
		self::assertSame([4, 5, 6], array_slice($tabla['filas'][0]['celdas'], 0, 3), 'each figure under its own column');
		self::assertSame([1004.0, 301.0, 703.0, null], self::figures($seccion, 13, '2026-06', 4));
	}

	public function testAMonthWithAPlanillaShowsItsFigureAndItsBlanksWhateverDeisHas(): void {
		self::loadP(
			self::deis(6, self::MAIN, [1 => '1004', 2 => '301', 3 => '703']),
			self::deis(12, self::MAIN, [1 => '800', 2 => '300', 3 => '500']),
			self::deis(12, 'P6241200', [1 => '40']),
		);
		$this->planilla(-287, 12, '2026-12-30', [self::MAIN => [1 => 900, 3 => 0]]);

		$seccion = self::seccion('A.1');

		self::assertSame([
			['mes' => '2026-06', 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2026-12'],
			['mes' => '2026-12', 'origen' => 'planilla del establecimiento', 'fecha_corte' => '2026-12-30'],
		], $seccion['fechas']);
		self::assertSame([1004.0, 301.0, 703.0], self::figures($seccion, 13, '2026-06'));
		self::assertSame([900.0, null, 0.0], self::figures($seccion, 13, '2026-12'), 'a blank is null, a written zero is 0');
		self::assertSame([null, null, null], self::figures($seccion, 15, '2026-12'), 'a row the planilla leaves blank');
	}

	/** openapi.json, generated from RemController, names exactly the keys the routes serve. */
	public function testTheSpecNamesExactlyTheKeysTheRoutesServe(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$spec = json_decode((string)file_get_contents(__DIR__ . '/../../openapi.json'), true, flags: JSON_THROW_ON_ERROR);
		$keys = static function (array $schema) use (&$keys): array {
			$properties = ($schema['items'] ?? $schema)['properties'] ?? [];

			return array_map($keys, $properties);
		};
		$served = static function (mixed $value) use (&$served): array {
			$value = is_array($value) && array_is_list($value) ? end($value) : $value;

			return is_array($value) && !array_is_list($value) ? array_map($served, $value) : [];
		};

		foreach (['hojas' => Server::get(RemController::class)->hojas(2026)->getData(), 'seccion' => self::seccion('A.1')] as $route => $answer) {
			$data = $spec['paths']["/ocs/v2.php/apps/estadistica/api/v1/rem/$route"]['get']['responses']['200']['content']['application/json']['schema']['properties']['ocs']['properties']['data'];
			self::assertSame($keys($data), $served($answer), $route);
		}
	}

	/** The page opens a sección at fecha: its newest date with a figure, not the serie's. */
	public function testASeccionOpensAtItsNewestDateWithAFigure(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']), self::deis(12, 'P1206010', [1 => '7']));

		$seccion = self::seccion('A.1');
		self::assertSame([['2026-06', '2026-12'], '2026-06'], [array_column($seccion['fechas'], 'mes'), $seccion['fecha']]);
		self::assertNull(self::seccion('B.1')['fecha'], 'no figure at any date');
	}

	public function testAClosedRowAndAHeadingHaveNoFigure(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));

		$seccion = self::seccion('A.1');

		$row = static fn (int $fila): array => array_diff_key(self::fila($seccion, $fila), ['fila' => 0]);
		self::assertSame(['niveles' => ['FACTORES DE RIESGO Y CONDICIONANTES DE LA SALUD MENTAL'], 'codigo' => null, 'encabezado' => true, 'cerrada' => false, 'sin_columna' => false, 'celdas' => [], 'cifras' => [[]]], $row(14));
		self::assertSame(['niveles' => ['FACTORES DE RIESGO Y CONDICIONANTES DE LA SALUD MENTAL', 'Abuso sexual'], 'codigo' => null, 'encabezado' => false, 'cerrada' => true, 'sin_columna' => false, 'celdas' => [], 'cifras' => [[]]], $row(21));
		self::assertCount(48, self::fila($seccion, 13)['celdas']);
	}

	/** DEIS lists P2 I's código again in J's «Total»: the código is its first row's, and this one has no figure to give. */
	public function testARowWhoseCodigoBelongsToAnEarlierRowIsNoHeadingAndHasNoCells(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));

		$row = self::fila(self::seccion('J', 'P2'), 206);

		self::assertSame('Total', end($row['niveles']));
		self::assertSame(['codigo' => null, 'encabezado' => false, 'cerrada' => false, 'sin_columna' => false, 'celdas' => [], 'cifras' => [[]]], array_diff_key($row, ['fila' => 0, 'niveles' => 0]));
	}

	public function testTheIndexListsEveryHojaAndSeccionAndSaysWhichHaveAFigure(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$this->otherCentre('P1206010');

		$index = Server::get(RemController::class)->hojas()->getData();

		self::assertSame(2026, $index['anio'], 'the newest year with a figure of ours');
		self::assertSame(['A', 'BM', 'BS', 'D', 'P'], array_column($index['series'], 'serie'));
		$p = array_column($index['series'], 'hojas', 'serie')['P'];
		self::assertSame(['P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'P7', 'P9', 'P11', 'P12', 'P13'], array_column($p, 'hoja'), 'in the form\'s order');
		self::assertSame(['A.1' => true, 'A.2' => false, 'A.3' => false, 'B.1' => false, 'B.2' => false], array_column($p[5]['secciones'], 'con_cifras', 'seccion'));
		self::assertSame('POBLACIÓN EN CONTROL EN APS AL CORTE', $p[5]['secciones'][0]['titulo']);
		self::assertStringStartsWith('REM-P6. ', $p[5]['titulo']);
		self::assertNotContains(true, array_column($p[9]['secciones'], 'con_cifras'), 'another centre\'s figure is not ours');
	}

	/** A planilla's blank is no figure: the index reads the local series, as the sección does. */
	public function testTheIndexCountsThePlanillaInsteadOfDeis(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$this->planilla(-287, 6, '2026-07-03', ['P1206010' => [1 => 7]]);

		$p = array_column(Server::get(RemController::class)->hojas(2026)->getData()['series'], 'hojas', 'serie')['P'];

		$filled = [];
		foreach ($p as $hoja) {
			foreach ($hoja['secciones'] as $seccion) {
				if ($seccion['con_cifras']) {
					$filled[] = $hoja['hoja'];
				}
			}
		}
		self::assertSame(['P12'], $filled);
	}

	/** With no figure of ours anywhere, the newest form is still there to read. */
	public function testWithoutAFigureTheIndexOpensTheNewestForm(): void {
		self::loadP();
		self::load(2025, 'P', (string)file_get_contents(self::dictionary()));

		self::assertSame(2026, Server::get(RemController::class)->hojas()->getData()['anio']);
	}

	/** A hoja whose letters repeat, or that writes none: every sección still has one address. */
	public function testASeccionWithoutALetterOfItsOwnIsNamedByItsRow(): void {
		self::load(2026, 'P', (string)file_get_contents(self::dictionary()), self::deis(6, 'P1206020', [1 => '8']));

		$p = array_column(Server::get(RemController::class)->hojas(2026)->getData()['series'], 'hojas', 'serie')['P'];

		self::assertSame([['A', '1', false], ['A', '4', true], ['B', 'B', false]], array_map(
			static fn (array $seccion): array => [$seccion['letra'], $seccion['seccion'], $seccion['con_cifras']],
			$p[0]['secciones'],
		));
		self::assertSame('SEGUNDA', self::seccion('4', 'P12')['titulo']);
	}

	/** A row of the 2017 form alone is read in it, with its own sección: 2026 counts it in two, under a heading of that text. */
	public function testAnotherYearIsReadInItsOwnForm(): void {
		$removed = 'Mujeres con Retiro de Implante Anticipado en el semestre (antes de los 3 años)';
		self::loadP(self::deis(6, 'P1010100', [1 => '20']));
		self::loadP2017(ZipFixture::row(2017, 6, '900001', 'P1060020', [1 => '12']));

		$seccion = self::seccion('A', 'P1', anio: 2017, de: 2026);

		self::assertSame([2017, 'A', '2017-06'], [$seccion['anio'], $seccion['seccion'], $seccion['fecha']]);
		self::assertSame([$removed], self::fila($seccion, 22)['niveles']);
		self::assertSame([12.0], self::figures($seccion, 22, '2017-06', 1));
		self::assertNotContains([$removed], array_column(self::seccion('A', 'P1')['tablas'][0]['filas'], 'niveles'));
	}

	/** P9 B of 2026 was P9 A in 2017, whose own B is another one. */
	public function testTheSeccionOfAnotherYearIsTheOneWithMostOfTheSameCodigos(): void {
		self::loadP();
		self::loadP2017();

		$now = self::seccion('B', 'P9');
		self::assertSame(['A', $now['titulo']], array_values(array_intersect_key(self::seccion('B', 'P9', anio: 2017, de: 2026), ['seccion' => 0, 'titulo' => 0])));
		self::assertSame('B', self::seccion('A', 'P9', de: 2017)['seccion'], 'and back');
		self::assertSame('B', self::seccion('B', 'P9', anio: 2017)['seccion'], 'without another form the name is the year\'s own');
	}

	/** With as many códigos in two secciones: the one with the same letter, then the first of the form. */
	public function testATieGoesToTheSameLetterAndThenToTheFormsOrder(): void {
		$form = static function (array $secciones): string {
			$rows = [];
			foreach ($secciones as $letra => $codigos) {
				array_push($rows, ['B' => "SECCIÓN $letra: TÍTULO $letra"], ['B' => 'EDAD', 'C' => 'Mujeres'], ...array_map(static fn (string $codigo): array => ['A' => $codigo, 'B' => "Fila $codigo", 'C' => 'COL01'], $codigos));
			}

			return (string)file_get_contents(XlsxFixture::workbook(['P12' => array_combine(range(1, count($rows)), $rows)]));
		};
		self::load(2026, 'P', $form(['C' => ['P1206010', 'P1206020'], 'D' => ['P1206030', 'P1206040']]));
		self::load(2025, 'P', $form(['A' => ['P1206010', 'P1206030'], 'C' => ['P1206020', 'P1206090'], 'E' => ['P1206040']]));

		self::assertSame('C', self::seccion('C', 'P12', anio: 2025, de: 2026)['seccion']);
		self::assertSame('A', self::seccion('D', 'P12', anio: 2025, de: 2026)['seccion']);
	}

	/** @return array<string, array{list<int|string>, string}> */
	public static function absent(): array {
		return [
			'a sección of the same letter and no código in common' => [[2017, 'P', 'P1', 'H', 2026], 'La hoja P1 de 2017 no tiene esa sección.'],
			'a hoja' => [[2017, 'P', 'P13', 'A', 2026], 'La Serie P de 2017 no tiene esa hoja.'],
			'a sección its own form does not have' => [[2017, 'P', 'P1', 'Z', 2026], 'La hoja P1 de 2026 no tiene esa sección.'],
			'the form that names the sección' => [[2017, 'P', 'P1', 'A', 2019], 'No hay formulario de la Serie P de 2019.'],
		];
	}

	/** @dataProvider absent */
	public function testWhatTheOtherYearsFormDidNotHaveIsSaid(array $arguments, string $sentence): void {
		self::loadP();
		self::loadP2017();

		$response = Server::get(RemController::class)->seccion(...$arguments);

		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => $sentence]], [$response->getStatus(), $response->getData()]);
	}

	/** The dates a person moves through: Serie P has its cuts, the other four share the months any of them has a figure in. */
	public function testTheIndexGivesEverySerieTheDatesOfItsKindWithAFigure(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '0']), self::deis(12, self::MAIN, []));
		self::loadP2017(ZipFixture::row(2017, 6, '900001', 'P1060020', [1 => '12']));
		$dictionary = (string)file_get_contents(self::dictionary());
		self::load(2025, 'A', $dictionary, ZipFixture::row(2025, 11, '900001', 'P1206010', [1 => '1']));
		self::load(2026, 'BM', $dictionary, ZipFixture::row(2026, 2, '900001', 'P1206010', [1 => '1']), ZipFixture::row(2026, 3, '900001', 'P1206010'));

		$series = array_column(Server::get(RemController::class)->hojas(2017)->getData()['series'], 'fechas', 'serie');

		self::assertSame(['2017-06', '2026-06'], $series['P'], 'a 0 is a figure; a row with none makes no date');
		self::assertSame(array_fill_keys(['A', 'BM', 'BS', 'D'], ['2025-11', '2026-02']), array_diff_key($series, ['P' => 0]));
	}

	/** A25 of 2026 writes COL04 and COL05 twice in rows 12 to 17: the figure is DEIS's and its column is not known. */
	public function testAFigureWhoseColumnDeisDoesNotNameIsBlankAndTheRowSaysSo(): void {
		self::load(2026, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), self::deis(6, '25100100', [3 => '7', 4 => '9']), self::deis(6, '25501000', [1 => '2']));

		$seccion = self::seccion('A.1', 'A25', 'A');

		self::assertSame([null, null, 7.0], self::figures($seccion, 12, '2026-06'));
		self::assertStringNotContainsString('9.0', json_encode(self::fila($seccion, 12)['cifras'], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
		self::assertSame([true, true, false], array_map(static fn (int $fila): bool => self::fila($seccion, $fila)['sin_columna'], [12, 17, 15]), 'row 15 has no código');
		self::assertFalse(self::fila(self::seccion('A.3', 'A25', 'A'), 31)['sin_columna']);
	}

	/** B17 of 2018 marks no column at all: the centre did report, and no figure has a place. */
	public function testAHojaWithNoColumnIsNotTakenForOneWithoutFigures(): void {
		self::load(2026, 'BS', (string)file_get_contents(XlsxFixture::official('BS', 2018)), self::deis(6, '99000010', [1 => '7']));

		$seccion = self::seccion('8', 'B17', 'BS');

		self::assertSame('2026-06', $seccion['fecha']);
		self::assertSame([true, []], [self::fila($seccion, 11)['sin_columna'], self::fila($seccion, 11)['celdas']]);
		$series = array_column(Server::get(RemController::class)->hojas(2026)->getData()['series'], 'hojas', 'serie');
		self::assertTrue(array_column(array_column($series['BS'], 'secciones', 'hoja')['B17'], 'con_cifras', 'seccion')['8']);
	}

	/** DEIS writes figures past the columns its own diccionario names. */
	public function testAFigurePastTheLastNamedColumnIsSaidToo(): void {
		self::load(2026, 'P', (string)file_get_contents(self::dictionary()), self::deis(6, 'P1206030', [1 => '4', 2 => '5']), self::deis(6, 'P1206010', [1 => '4']));

		$filas = array_column(array_merge(self::seccion('B', 'P12')['tablas'][0]['filas'], self::seccion('1', 'P12')['tablas'][0]['filas']), 'sin_columna', 'codigo');

		self::assertSame(['P1206030' => true, 'P1206010' => false], $filas);
	}

	/** A30 of 2020 is «A30 », with a space: the same hoja as every other year's. */
	public function testAHojaIsTheSameWithASpaceAfterItsName(): void {
		$form = static fn (string $hoja): string => (string)file_get_contents(XlsxFixture::workbook([$hoja => [
			1 => ['B' => 'SECCIÓN A: PRIMERA'],
			2 => ['B' => 'EDAD', 'C' => 'Mujeres'],
			3 => ['A' => '30000010', 'B' => 'De 25 a 29 años', 'C' => 'COL01'],
		]]));
		self::load(2026, 'A', $form('A30'));
		self::load(2025, 'A', $form('A30 '));

		self::assertSame('A30', self::seccion('A', 'A30', 'A', 2025, 2026)['hoja']);
		self::assertSame(['A30'], array_column(Server::get(RemController::class)->hojas(2025)->getData()['series'][0]['hojas'], 'hoja'));
	}

	private static function dictionary(): string {
		return XlsxFixture::workbook(['P12' => [
			1 => ['B' => 'SECCIÓN A: PRIMERA'],
			2 => ['B' => 'EDAD', 'C' => 'Mujeres'],
			3 => ['A' => 'P1206010', 'B' => 'De 25 a 29 años', 'C' => 'COL01'],
			4 => ['B' => 'SECCIÓN A: SEGUNDA'],
			5 => ['B' => 'EDAD', 'C' => 'Mujeres'],
			6 => ['A' => 'P1206020', 'B' => 'De 30 a 34 años', 'C' => 'COL01'],
			7 => ['B' => 'SECCIÓN B: TERCERA'],
			8 => ['B' => 'EDAD', 'C' => 'Mujeres'],
			9 => ['A' => 'P1206030', 'B' => 'De 35 a 39 años', 'C' => 'COL01'],
		]]);
	}

	/** @return array<string, array{list<int|string>, string}> */
	public static function unknown(): array {
		return [
			'the index of a year with no form' => [[2019], 'No hay formulario del REM de 2019.'],
			'the index of a year no table can hold' => [[99999], 'No hay formulario del REM de 99999.'],
			'a sección of a year with no form' => [[2019, 'P', 'P6', 'A.1'], 'No hay formulario de la Serie P de 2019.'],
			'a sección of a year no table can hold' => [[-1, 'P', 'P6', 'A.1'], 'No hay formulario de la Serie P de -1.'],
			'a serie' => [[2026, 'Z', 'P6', 'A.1'], 'Esa serie no existe: elige A, BM, BS, D o P.'],
			'a hoja' => [[2026, 'P', 'P66', 'A.1'], 'La Serie P de 2026 no tiene esa hoja.'],
			'a sección' => [[2026, 'P', 'P6', 'Z'], 'La hoja P6 de 2026 no tiene esa sección.'],
		];
	}

	/** @dataProvider unknown */
	public function testWhatTheFormDoesNotHaveIsRefusedWithASentence(array $arguments, string $sentence): void {
		self::loadP();
		$controller = Server::get(RemController::class);

		$response = count($arguments) === 1 ? $controller->hojas(...$arguments) : $controller->seccion(...$arguments);

		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => $sentence]], [$response->getStatus(), $response->getData()]);
	}

	public function testWithoutAnEstablishmentBothRoutesSayWhatIsMissing(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$this->provision(EstablishmentConfig::KEY_DEIS, '');
		$controller = Server::get(RemController::class);

		foreach ([$controller->hojas(2026), $controller->seccion(2026, 'P', 'P6', 'A.1')] as $response) {
			self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Esta instalación todavía no tiene su establecimiento configurado: sin su código DEIS no hay cifras REM propias.']], [$response->getStatus(), $response->getData()]);
		}
	}
}
