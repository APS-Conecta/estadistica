<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\Server;

/**
 * «Consultar el REM» at five of its routes, against the instance's real
 * PostgreSQL: the index of a year, a sección with the year's figures, and one
 * of its columns over every date and over the years a person chose, and what
 * DEIS's manual says of it.
 */
final class RemPageTest extends RemTestCase {
	/** Serie P of 2017 the same way: its form is another one. */
	private static function loadP2017(string ...$rows): void {
		self::load(2017, 'P', (string)file_get_contents(XlsxFixture::official('P', 2017)), ...$rows);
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

	public function testASeccionShowsTheFormAndOurFiguresAsDeisPublishesThem(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004', 2 => '301', 3 => '703']));
		$this->otherCentre(self::MAIN);

		$seccion = self::seccion('A.1');

		self::assertSame(['P6', 'A.1', 'POBLACIÓN EN CONTROL EN APS AL CORTE', '2026-06'], [$seccion['hoja'], $seccion['letra'], $seccion['titulo'], $seccion['fecha']]);
		self::assertStringStartsWith('REM-P6. POBLACIÓN EN CONTROL PROGRAMA DE SALUD MENTAL', $seccion['hoja_titulo']);
		self::assertSame([['mes' => '2026-06', 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2026-06', 'enlace' => null]], $seccion['fechas']);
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
			['mes' => '2026-06', 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2026-12', 'enlace' => null],
			['mes' => '2026-12', 'origen' => 'planilla del establecimiento', 'fecha_corte' => '2026-12-30', 'enlace' => null],
		], $seccion['fechas']);
		self::assertSame([1004.0, 301.0, 703.0], self::figures($seccion, 13, '2026-06'));
		self::assertSame([900.0, null, 0.0], self::figures($seccion, 13, '2026-12'), 'a blank is null, a written zero is 0');
		self::assertSame([null, null, null], self::figures($seccion, 15, '2026-12'), 'a row the planilla leaves blank');
	}

	/** openapi.json, generated from RemController, names exactly the keys the routes serve: P1 D ends in a total of part of its table. */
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

		$answers = ['hojas' => Server::get(RemController::class)->hojas(2026)->getData(), 'seccion' => self::seccion('D', 'P1')];
		// Every row stops on both sides: neither 2024 nor 2026 has a form of Serie D.
		self::load(2017, 'D', self::yearForm('Hombres', 'Fila'), ZipFixture::row(2017, 6, '900001', '15000010', [1 => '1']));
		self::load(2025, 'D', self::yearForm('Hombres', 'Fila'));
		self::load(2026, 'BM', (string)file_get_contents(self::dictionary()), self::deis(6, 'P1206010', [1 => '1']));
		$answers['evolucion'] = self::evolucion(2025, 'D', 'D15', 'A');
		// The ages are another row's: D15 has none.
		$answers['fila'] = array_replace(
			Server::get(RemController::class)->fila(2025, 'D', 'D15', 'A', '15000010')->getData(),
			['grupos' => Server::get(RemController::class)->fila(2026, 'P', 'P6', 'A.1', self::MAIN)->getData()['grupos']],
		);
		$answers['buscar'] = array_replace(
			Server::get(RemController::class)->buscar('15000010')->getData(),
			['lugar' => Server::get(RemController::class)->buscar('D15')->getData()['lugar']],
		);
		self::load(2026, 'D', self::yearForm('Varones', 'Otra fila'), self::deis(6, '15000010', [1 => '1']));
		$answers['comparacion'] = self::comparacion('2017,2026', 6, 'D', 'D15', 'A');
		$answers['manual'] = Server::get(RemController::class)->manual(2026, 'P', 'P6', 'A.1')->getData();
		foreach ($answers as $route => $answer) {
			$data = $spec['paths']["/ocs/v2.php/apps/estadistica/api/v1/rem/$route"][$route === 'buscar' ? 'post' : 'get']['responses']['200']['content']['application/json']['schema']['properties']['ocs']['properties']['data'];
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
		self::assertSame(['niveles' => ['FACTORES DE RIESGO Y CONDICIONANTES DE LA SALUD MENTAL'], 'codigo' => null, 'encabezado' => true, 'cerrada' => false, 'total' => false, 'sin_columna' => false, 'ilegibles' => [], 'suma' => [], 'celdas' => [], 'no_suman' => [], 'cifras' => [[]]], $row(14));
		self::assertSame(['niveles' => ['FACTORES DE RIESGO Y CONDICIONANTES DE LA SALUD MENTAL', 'Abuso sexual'], 'codigo' => null, 'encabezado' => false, 'cerrada' => true, 'total' => false, 'sin_columna' => false, 'ilegibles' => [], 'suma' => [], 'celdas' => [], 'no_suman' => [], 'cifras' => [[]]], $row(21));
		self::assertCount(48, self::fila($seccion, 13)['celdas']);
	}

	/** DEIS lists P2 I's código again in J's «Total»: the código is its first row's, and this one has no figure to give. */
	public function testARowWhoseCodigoBelongsToAnEarlierRowIsNoHeadingAndHasNoCells(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));

		$row = self::fila(self::seccion('J', 'P2'), 206);

		self::assertSame('Total', end($row['niveles']));
		self::assertSame(['codigo' => null, 'encabezado' => false, 'cerrada' => false, 'total' => true, 'sin_columna' => false, 'ilegibles' => [], 'suma' => [], 'celdas' => [], 'no_suman' => [], 'cifras' => [[]]], array_diff_key($row, ['fila' => 0, 'niveles' => 0]));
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
		self::assertSame([], self::evolucion(2026, 'BS', 'B17', '8')['filas'], 'no column to follow');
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

	private static function evolucion(int $anio, string $serie, string $hoja, string $seccion, ?int $columna = null): array {
		$response = Server::get(RemController::class)->evolucion($anio, $serie, $hoja, $seccion, $columna);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');

		return $response->getData();
	}

	/** «Depresión leve» of P6 A.1, whose form of 2025 leaves a heading out, over the cuts of Serie P. */
	public function testARowIsFollowedOverEveryDateWithItsBlanks(): void {
		self::loadP(self::deis(6, 'P6221600', [1 => '30', 2 => '10']), self::deis(12, self::MAIN, [1 => '900']));
		self::load(2025, 'P', (string)file_get_contents(XlsxFixture::official('P', 2025)), ZipFixture::row(2025, 6, '900001', 'P6221600', [1 => '20', 2 => '8']), ZipFixture::row(2025, 12, '900001', 'P6221600', [1 => '0']));
		$this->otherCentre('P6221600');
		$row = array_column(array_merge(...array_column(self::seccion('A.1')['tablas'], 'filas')), 'fila', 'codigo')['P6221600'];

		$evolucion = self::evolucion(2026, 'P', 'P6', 'A.1');
		$filas = array_column($evolucion['filas'], null, 'fila');
		self::assertSame(['2025-06', '2025-12', '2026-06', '2026-12'], $evolucion['fechas']);
		self::assertSame(['fila' => $row, 'cifras' => [20.0, 0.0, 30.0, null], 'antes' => null, 'despues' => null], $filas[$row], 'a written 0 is a figure and a blank is none');
		self::assertSame([null, null, null, 900.0], $filas[13]['cifras']);
		self::assertSame([], $filas[15]['cifras'], 'a row nobody filled');
		self::assertArrayNotHasKey(14, $filas, 'a heading');
		self::assertArrayNotHasKey(21, $filas, 'a closed row');

		self::assertSame([8.0, null, 10.0, null], array_column(self::evolucion(2026, 'P', 'P6', 'A.1', 5)['filas'], 'cifras', 'fila')[$row], 'another column');
	}

	/** Each total is its own year's formula; 2025 names the first row and the first column otherwise. */
	public function testWhatDoesNotCompareIsBlankAndTheAnswerSaysWhereItStops(): void {
		$rows = static fn (int $anio): array => [ZipFixture::row($anio, 6, '900001', '15000010', [1 => '5', 2 => '1']), ZipFixture::row($anio, 6, '900001', '15000020', [1 => '2', 2 => '7'])];
		self::load(2017, 'D', self::yearForm('Hombres', 'Recibido'), ...$rows(2017));
		self::load(2025, 'D', self::yearForm('Varones', 'Devuelto'), ...$rows(2025));
		self::load(2026, 'D', self::yearForm('Hombres', 'Recibido', 'C3-C4'), ...$rows(2026));
		$stop = static fn (string $motivo, array $niveles = []): array => ['anio' => 2025, 'motivo' => $motivo, 'niveles' => $niveles];

		self::assertSame(['fechas' => ['2017-06', '2025-06', '2026-06'], 'filas' => [
			['fila' => 3, 'cifras' => [null, null, 5.0], 'antes' => $stop('otro_texto', ['Devuelto']), 'despues' => null],
			['fila' => 4, 'cifras' => [null, null, 2.0], 'antes' => $stop('sin_columna'), 'despues' => null],
			['fila' => 5, 'cifras' => [null, null, 3.0], 'antes' => $stop('sin_columna'), 'despues' => null],
		]], self::evolucion(2026, 'D', 'D15', 'A'));
		$mujeres = self::evolucion(2026, 'D', 'D15', 'A', 4)['filas'];
		self::assertSame([[null, 7.0, 7.0], [null, 8.0, 8.0]], array_column(array_slice($mujeres, 1), 'cifras'), '2017 is not reached: 2024 has no form');
		self::assertSame(['anio' => 2024, 'motivo' => 'sin_formulario', 'niveles' => []], $mujeres[1]['antes']);
		self::assertSame([7.0, null], [self::evolucion(2017, 'D', 'D15', 'A')['filas'][2]['cifras'][0], self::evolucion(2017, 'D', 'D15', 'A')['filas'][2]['cifras'][2]], 'from the form of 2017');
	}

	/** A25 of 2026 writes COL04 and COL05 twice in row 12: the figure has no column, and is a gap in every one. */
	public function testAFigureWithNoColumnIsAGap(): void {
		self::load(2026, 'A', (string)file_get_contents(XlsxFixture::official('A', 2026)), self::deis(6, '25100100', [3 => '7', 4 => '9']));
		$seccion = self::seccion('A.1', 'A25', 'A');
		$celdas = self::fila($seccion, 12)['celdas'];
		$unnamed = array_values(array_diff(array_column($seccion['tablas'][0]['columnas'], 'columna'), $celdas))[0];

		self::assertSame([7.0], array_column(self::evolucion(2026, 'A', 'A25', 'A.1', $celdas[2])['filas'], 'cifras', 'fila')[12]);
		self::assertSame([], array_column(self::evolucion(2026, 'A', 'A25', 'A.1', $unnamed)['filas'], 'cifras', 'fila')[12]);
	}

	/** A centre with no figure yet: the form is there and there is no date. */
	public function testWithNoDateThereIsNoEvolucionToDraw(): void {
		self::loadP();

		$evolucion = self::evolucion(2026, 'P', 'P6', 'A.1');

		self::assertSame([[], []], [$evolucion['fechas'], $evolucion['filas'][0]['cifras']]);
	}

	/** @return array<string, array{list<int|string>, string}> */
	public static function noEvolucion(): array {
		return [
			'a serie' => [[2026, 'Z', 'P6', 'A.1'], 'Esa serie no existe: elige A, BM, BS, D o P.'],
			'a year' => [[2019, 'P', 'P6', 'A.1'], 'No hay formulario de la Serie P de 2019.'],
			'a hoja' => [[2026, 'P', 'P66', 'A.1'], 'La Serie P de 2026 no tiene esa hoja.'],
			'a sección' => [[2026, 'P', 'P6', 'Z'], 'La hoja P6 de 2026 no tiene esa sección.'],
			'a column' => [[2026, 'P', 'P6', 'A.1', 999], 'Esa sección no tiene esa columna.'],
		];
	}

	/** @dataProvider noEvolucion */
	public function testAnEvolucionTheFormDoesNotHaveIsRefusedWithASentence(array $arguments, string $sentence): void {
		self::loadP();

		$response = Server::get(RemController::class)->evolucion(...$arguments);

		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => $sentence]], [$response->getStatus(), $response->getData()]);
	}

	private static function comparacion(string $anios, int $mes, string $serie, string $hoja, string $seccion, ?int $columna = null, ?int $de = null, bool $desdeEnero = false): array {
		$response = Server::get(RemController::class)->comparacion($anios, $mes, $serie, $hoja, $seccion, $columna, $de, $desdeEnero);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');

		return $response->getData();
	}

	public function testASeccionOverTheYearsChosenIsReadAtOneCut(): void {
		$main = [2019 => '1900', 2020 => '1200', 2021 => '1300', 2022 => '2100', 2023 => '2000', 2024 => '1700', 2025 => '1440'];
		self::junes(array_map(static fn (string $all): array => [self::MAIN => [1 => $all]], $main));
		self::loadP(self::deis(6, self::MAIN, [1 => '1004', 2 => '301']), self::deis(12, self::MAIN, [1 => '5']));
		$this->otherCentre(self::MAIN);

		$answer = self::comparacion('2026,2019,2020,2021,2022,2023,2024,2025,2026', 6, 'P', 'P6', 'A.1', 4);

		self::assertSame(range(2019, 2026), array_column($answer['anios'], 'anio'), 'in order, each once');
		self::assertSame(['anio' => 2026, 'serie' => 'P', 'hoja' => 'P6', 'seccion' => 'A.1', 'columna' => 4, 'mes' => 6], array_diff_key($answer, ['anios' => 0, 'filas' => 0]));
		self::assertSame(
			['fila' => 13, 'cifras' => [1900.0, 1200.0, 1300.0, 2100.0, 2000.0, 1700.0, 1440.0, 1004.0], 'estados' => array_fill(0, 8, 'cifra'), 'faltan' => array_fill(0, 8, []), 'no_suman' => array_fill(0, 8, null), 'cambio' => -896.0, 'antes' => null],
			$answer['filas'][0],
		);

		$two = self::comparacion('2025,2026', 6, 'P', 'P6', 'A.1', 5)['filas'][0];
		self::assertSame([[null, 301.0], ['sin_informar', 'cifra'], null], [$two['cifras'], $two['estados'], $two['cambio']], 'no change from a blank');
		self::assertNull(self::comparacion('2026', 6, 'P', 'P6', 'A.1', 4)['filas'][0]['cambio'], 'nor of one year alone');
		self::assertSame([5.0], self::comparacion('2026', 12, 'P', 'P6', 'A.1', 4)['filas'][0]['cifras']);
	}

	/** P9 B of 2026 is P9 A of 2020; «Pueblos Originarios» of P1 A is column 18 of the sheet in 2026 and 15 in 2020. */
	public function testTheRowsAndTheColumnsAreTheOnesOfTheNewestYearChosen(): void {
		self::junes([2017 => ['P9100100' => [1 => '7']], 2018 => [], 2019 => [], 2020 => ['P9100100' => [1 => '9']]]);
		self::loadP();

		$answer = self::comparacion('2017,2020', 6, 'P', 'P9', 'B', de: 2026);

		self::assertSame([2020, 'A', null], [$answer['anio'], $answer['seccion'], $answer['columna']]);
		$rows = array_filter(self::seccion('A', 'P9', anio: 2020)['tablas'][0]['filas'], static fn (array $fila): bool => !$fila['encabezado']);
		self::assertSame(array_column($rows, 'fila'), array_column($answer['filas'], 'fila'));
		self::assertSame([12, [7.0, 9.0], 2.0], array_values(array_intersect_key($answer['filas'][0], ['fila' => 0, 'cifras' => 0, 'cambio' => 0])));
		self::assertSame(15, self::comparacion('2017,2020', 6, 'P', 'P1', 'A', 18, 2026)['columna']);
	}

	/** Two years of a form whose 2025 says another thing in the first row, lacks two rows and the sección B, and has a total nobody can read; row 7 of 2026 has a second figure and one column. */
	public function testEachYearOfARowSaysWhatItIs(): void {
		$form = static fn (string $fila, array $more): string => (string)file_get_contents(XlsxFixture::workbook(['D15' => [
			1 => ['B' => 'SECCIÓN A: MOVIMIENTO'],
			2 => ['B' => 'PRODUCTO', 'C' => 'Hombres', 'D' => 'Mujeres'],
			3 => ['A' => '15000010', 'B' => $fila, 'C' => 'COL01', 'D' => 'COL02'],
			4 => ['A' => '15000020', 'B' => 'Solo hombres', 'C' => 'COL01'],
		] + $more]));
		$b = [8 => ['B' => 'SECCIÓN B: NUEVA'], 9 => ['B' => 'PRODUCTO', 'C' => 'Hombres'], 10 => ['A' => '15000090', 'B' => 'Nueva', 'C' => 'COL01']];
		$rows = static fn (int $anio): array => [ZipFixture::row($anio, 3, '900001', '15000010', [1 => '5', 2 => '1']), ZipFixture::row($anio, 3, '900001', '15000020', [1 => $anio === 2025 ? '2.5' : '2.6'])];
		self::load(2025, 'D', $form('Devuelto', [5 => ['B' => 'TOTAL', 'C' => ['C3*2', 0], 'D' => ['D3', 0]]]), ...$rows(2025));
		self::load(2026, 'D', $form('Recibido', [5 => ['B' => 'TOTAL', 'C' => ['C3+C4', 0], 'D' => ['D3*2', 0]], 6 => ['A' => '15000030', 'B' => 'Agregada', 'C' => 'COL01', 'D' => 'COL02'], 7 => ['A' => '15000040', 'B' => 'Sin nombre', 'C' => 'COL01']] + $b), ...$rows(2026), ...[ZipFixture::row(2026, 3, '900001', '15000040', [1 => '8', 2 => '9'])]);
		$of = static fn (string $seccion, int $columna): array => array_map(
			static fn (array $fila): array => [$fila['cifras'], $fila['estados'], $fila['cambio'], $fila['antes']['motivo'] ?? null],
			array_column(self::comparacion('2025,2026', 3, 'D', 'D15', $seccion, $columna)['filas'], null, 'fila'),
		);

		self::assertSame([
			3 => [[null, 5.0], ['no_comparable', 'cifra'], null, 'otro_texto'],
			4 => [[2.5, 2.6], ['cifra', 'cifra'], 0.1, null],
			5 => [[null, 7.6], ['ilegible', 'cifra'], null, null],
			6 => [[null, null], ['no_comparable', 'sin_informar'], null, 'sin_fila'],
			7 => [[null, 8.0], ['no_comparable', 'cifra'], null, 'sin_fila'],
		], $of('A', 3));
		self::assertSame([
			3 => [[null, 1.0], ['no_comparable', 'cifra'], null, 'otro_texto'],
			4 => [[null, null], ['sin_celda', 'sin_celda'], null, null],
			5 => [[1.0, null], ['cifra', 'ilegible'], null, null],
			6 => [[null, null], ['no_comparable', 'sin_informar'], null, 'sin_fila'],
			7 => [[null, null], ['no_comparable', 'ilegible'], null, 'sin_fila'],
		], $of('A', 4));
		self::assertSame([10 => [[null, null], ['no_comparable', 'sin_informar'], null, 'sin_fila']], $of('B', 3), 'a sección the form of 2025 does not have');
	}

	/** P6 A.1 closes row 21, and only heads others with row 14. */
	public function testAClosedRowIsClosedInEveryYearAndAHeadingIsNoRow(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1']));
		self::junes([2025 => [self::MAIN => [1 => '1']]]);

		$states = array_column(self::comparacion('2025,2026', 6, 'P', 'P6', 'A.1')['filas'], 'estados', 'fila');

		self::assertSame(['cerrada', 'cerrada'], $states[21]);
		self::assertArrayNotHasKey(14, $states);
	}

	public function testEachYearSaysWhereItsFiguresComeFrom(): void {
		self::junes([2025 => [self::MAIN => [1 => '1440']]]);
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$this->planilla(-292, 6, '2026-07-03', [self::MAIN => [1 => 1000]]);
		self::load(2026, 'BM', (string)file_get_contents(self::dictionary()), self::deis(3, 'P1206010', [1 => '1']));
		self::load(2026, 'D', self::yearForm('Hombres', 'Fila'));

		$answer = self::comparacion('2025,2026', 6, 'P', 'P6', 'A.1', 4);
		self::assertSame([
			['anio' => 2025, 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2025-06'],
			['anio' => 2026, 'origen' => 'planilla del establecimiento', 'fecha_corte' => '2026-07-03'],
		], $answer['anios']);
		self::assertSame([1440.0, 1000.0], $answer['filas'][0]['cifras']);

		$other = self::comparacion('2026', 3, 'D', 'D15', 'A');
		self::assertSame([['anio' => 2026, 'origen' => null, 'fecha_corte' => null]], $other['anios'], 'a month only another monthly serie has');
		self::assertSame(['sin_informar'], $other['filas'][0]['estados']);
	}

	/** Serie A of a year with DEIS's own form of 2026 or of $form: the figures of some of its rows by month. */
	private static function loadA(int $anio, array $months, int $form = 2026): void {
		$rows = [];
		foreach ($months as $mes => $filas) {
			foreach ($filas as $codigo => $cols) {
				$rows[] = ZipFixture::row($anio, $mes, '900001', (string)$codigo, $cols);
			}
		}
		self::load($anio, 'A', (string)file_get_contents(XlsxFixture::official('A', $form)), ...$rows);
	}

	/** A06 A.1 «TOTAL» adds the controls and consultas above it, by the form's own formula; column 4 is «Ambos sexos», and COL04 the boys of 0 to 4. */
	public function testATotalSinceJanuaryIsTheSumOfItsMonths(): void {
		self::loadA(2026, array_map(static fn (int $mes): array => ['06020201' => [4 => (string)$mes], '06020202' => [4 => '100']], array_combine(range(1, 11), range(1, 11))));
		$total = array_values(array_filter(array_merge(...array_column(self::seccion('A.1', 'A06', 'A')['tablas'], 'filas')), static fn (array $fila): bool => $fila['total']))[0];

		$of = static fn (int $mes, bool $desdeEnero): array => array_column(self::comparacion('2026', $mes, 'A', 'A06', 'A.1', $total['celdas'][0], desdeEnero: $desdeEnero)['filas'], null, 'fila')[$total['fila']];

		$months = array_map(static fn (int $mes): float => $of($mes, false)['cifras'][0], range(1, 10));
		self::assertSame([101.0, 110.0], [$months[0], $months[9]]);
		self::assertSame([[1055.0], ['cifra'], [[]], [null]], array_values(array_intersect_key($of(10, true), ['cifras' => 0, 'estados' => 0, 'faltan' => 0, 'no_suman' => 0])));
		self::assertSame(1055.0, array_sum($months));
	}

	/** In A19b A, «Reclamos Pendientes» pass to the next month; the two columns before are answered in theirs. */
	public function testAMonthWithNoFigureAddsNothingAndIsNamedAndAColumnNotAddedSaysWhy(): void {
		self::loadA(2025, [1 => ['19201036' => [1 => '4']], 3 => ['19201036' => [1 => '0']]]);
		self::loadA(2026, [1 => ['19201036' => [1 => '2', 7 => '9']], 3 => ['19201036' => [1 => '3', 7 => '8'], '19201037' => [7 => '1']]]);
		$this->db()->executeStatement(
			"INSERT INTO *PREFIX*estadistica_planilla (file_id, name, mtime, context, serie, anio, mes, estab, checked_at) VALUES (-295, 'p.xlsm', ?, 'test', 'A', 2026, 2, 900001, 0)",
			[(int)strtotime('2026-03-02 12:00 UTC')],
		);
		$of = static fn (int $columna): array => self::comparacion('2025,2026', 3, 'A', 'A19b', 'A', $columna, desdeEnero: true);
		$row = static fn (array $answer, int $i): array => array_intersect_key(array_values(array_filter($answer['filas'], static fn (array $fila): bool => $fila['estados'] !== ['cerrada', 'cerrada']))[$i], ['cifras' => 0, 'estados' => 0, 'faltan' => 0, 'no_suman' => 0, 'cambio' => 0]);

		self::assertSame(
			['cifras' => [4.0, 5.0], 'estados' => ['cifra', 'cifra'], 'faltan' => [[2], [2]], 'no_suman' => [null, null], 'cambio' => 1.0],
			$row($of(3), 1),
		);
		self::assertSame(['cifras' => [null, null], 'estados' => ['sin_informar', 'sin_informar'], 'faltan' => [[], []], 'no_suman' => [null, null], 'cambio' => null], $row($of(3), 2), 'with no figure in any month it stays blank');
		self::assertSame(['cifras' => [null, null], 'estados' => ['no_se_suma', 'no_se_suma'], 'faltan' => [[], []], 'no_suman' => ['existencias', 'existencias'], 'cambio' => null], $row($of(9), 1));
		self::assertSame(['datos públicos DEIS', 'datos públicos DEIS y planilla del establecimiento'], array_column($of(3)['anios'], 'origen'));
		self::assertSame([null, null], self::comparacion('2025,2026', 3, 'A', 'A19b', 'A', 9)['filas'][1]['no_suman'], 'nor is anything said of one month');
	}

	/** A07 A «TOTAL» adds the same códigos in DEIS's forms of 2025 and 2026, but 2025 writes some of them with another text; «Medicina Interna» is the same in both. */
	public function testATotalIsAddedInTheYearsWhoseOwnFormLetsIt(): void {
		self::loadA(2025, [1 => ['07020230' => [1 => '10']], 3 => ['07020230' => [1 => '20']]], 2025);
		self::loadA(2026, [1 => ['07020230' => [1 => '1']], 2 => ['07020230' => [1 => '2']], 3 => ['07020230' => [1 => '3']]]);

		$filas = array_column(self::comparacion('2025,2026', 3, 'A', 'A07', 'A', 3, desdeEnero: true)['filas'], null, 'fila');
		self::assertSame(
			['fila' => 67, 'cifras' => [null, 6.0], 'estados' => ['no_se_suma', 'cifra'], 'faltan' => [[], []], 'no_suman' => ['sin_revisar', null], 'cambio' => null, 'antes' => null],
			$filas[67],
		);
		self::assertSame([[30.0, 6.0], [null, null]], [$filas[13]['cifras'], $filas[13]['no_suman']], 'a row that is the same in both');

		$row = Server::get(RemController::class)->fila(2026, 'A', 'A07', 'A', '67')->getData();
		self::assertSame(['2025-01', '2025-03', '2026-01', '2026-02', '2026-03'], array_column($row['fechas'], 'mes'));
		self::assertSame(
			[[10.0, 20.0, 1.0, 2.0, 3.0], null, ['sin_revisar', 'sin_revisar', null, null, null]],
			[$row['columnas'][0]['cifras'], $row['columnas'][0]['no_suma'], $row['columnas'][0]['no_suman']],
		);
	}

	/** Two rows of DEIS's P6 A.1 and A06 A.1: of a photograph nothing is added, and the page says it of each cell. */
	public function testTheSeccionAndTheRowSayWhichCellsMayBeAdded(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		self::loadA(2026, [1 => ['21220800' => [1 => '4']]]);

		self::assertSame(['existencias'], array_values(array_unique(self::fila(self::seccion('A.1'), 13)['no_suman'])));
		$rows = array_column(array_merge(...array_column(self::seccion('B', 'A21', 'A')['tablas'], 'filas')), 'no_suman', 'codigo');
		self::assertSame(['capacidad', null, 'personas', null, null], array_map(static fn (string $codigo): ?string => $rows[$codigo][0], ['21220800', '21400300', '21220900', '21300100', '21400400']));
		$fila = Server::get(RemController::class)->fila(2026, 'A', 'A21', 'B', '21220800')->getData();
		self::assertSame(['capacidad'], array_values(array_unique(array_column($fila['columnas'], 'no_suma'))));
	}

	/** A form of 2028 beside DEIS's of 2027: its first rows are not the ones the list has, and the next year's words do not add by themselves. */
	public function testARowOfAFormNewerThanTheListIsNewAndNeverAdded(): void {
		self::load(2027, 'D', (string)file_get_contents(XlsxFixture::official('D', 2027)));
		self::load(2028, 'D', self::yearForm('Hombres', 'Fila'), ZipFixture::row(2028, 1, '900001', '15000010', [1 => '5']), ZipFixture::row(2028, 2, '900001', '15000010', [1 => '6']));

		$rows = self::seccion('A', 'D15', 'D', 2028)['tablas'][0]['filas'];
		self::assertSame(['nueva'], array_values(array_unique(array_merge(...array_column($rows, 'no_suman')))));
		self::assertSame([5.0, 6.0], [$rows[0]['cifras'][0][0], $rows[0]['cifras'][1][0]], 'month by month');

		$row = static fn (bool $desdeEnero): array => self::comparacion('2028', 2, 'D', 'D15', 'A', desdeEnero: $desdeEnero)['filas'][0];
		self::assertSame([[null], ['no_se_suma'], ['nueva']], [$row(true)['cifras'], $row(true)['estados'], $row(true)['no_suman']]);
		self::assertSame([6.0], $row(false)['cifras']);
	}

	/** P12 A is a sección of the form that the manual does not describe. */
	public function testASeccionSaysWhetherItsManualHasATextAndTheRouteGivesIt(): void {
		self::loadP();
		$manual = static fn (string $hoja, string $seccion, int $anio = 2026): DataResponse => Server::get(RemController::class)->manual($anio, 'P', $hoja, $seccion);

		self::assertSame([true, false], [self::seccion('A.1')['con_manual'], self::seccion('A', 'P12')['con_manual']]);
		$text = $manual('P6', 'A.1')->getData();
		self::assertSame(['Manual Serie REM P 2026, versión 1.1', 2026, 114, null], [$text['titulo'], $text['anio'], $text['pagina'], $text['sigue']]);
		self::assertStringStartsWith('En esta sección corresponde registrar el número de población en control', $text['texto'][1]);
		foreach ([
			'El manual del DEIS no describe esa sección.' => $manual('P12', 'A'),
			'La hoja P6 de 2026 no tiene esa sección.' => $manual('P6', 'Z'),
			'No hay formulario de la Serie P de 2019.' => $manual('P6', 'A.1', 2019),
		] as $sentence => $response) {
			self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => $sentence]], [$response->getStatus(), $response->getData()]);
		}
	}

	/** The form of 2027 loaded as the one of 2028, and a form of another title. */
	public function testAFormNewerThanTheLastManualShowsItsTextOnlyForTheSameSeccion(): void {
		self::load(2027, 'D', (string)file_get_contents(XlsxFixture::official('D', 2027)));
		self::load(2028, 'D', (string)file_get_contents(XlsxFixture::official('D', 2027)));
		$controller = Server::get(RemController::class);

		self::assertTrue(self::seccion('A', 'D15', 'D', 2028)['con_manual']);
		self::assertSame(2027, $controller->manual(2028, 'D', 'D15', 'A')->getData()['anio']);

		self::load(2028, 'D', self::yearForm('Hombres', 'Fila'));
		self::assertFalse(self::seccion('A', 'D15', 'D', 2028)['con_manual']);
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $controller->manual(2028, 'D', 'D15', 'A')->getStatus());
	}

	/** @return array<string, array{list<int|string|null>, string}> */
	public static function noComparacion(): array {
		return [
			'a year with no figure, between two' => [['2017,2019,2026', 6, 'P', 'P6', 'A.1'], 'El centro no tiene cifras de la Serie P en el mes 6 de 2019.'],
			'a year not published at that cut' => [['2017,2026', 12, 'P', 'P6', 'A.1'], 'El centro no tiene cifras de la Serie P en el mes 12 de 2017.'],
			'a month there is not' => [['2026', 13, 'P', 'P6', 'A.1'], 'El centro no tiene cifras de la Serie P en el mes 13 de 2026.'],
			'a newest year with no form' => [['2017,2030', 6, 'P', 'P6', 'A.1'], 'No hay formulario de la Serie P de 2030.'],
			'no year' => [['', 6, 'P', 'P6', 'A.1'], 'No hay formulario de la Serie P de 0.'],
			'a serie' => [['2026', 6, 'Z', 'P6', 'A.1'], 'Esa serie no existe: elige A, BM, BS, D o P.'],
			'a sección' => [['2026', 6, 'P', 'P6', 'Z'], 'La hoja P6 de 2026 no tiene esa sección.'],
			'a column' => [['2026', 6, 'P', 'P6', 'A.1', 999], 'Esa sección no tiene esa columna.'],
			'a column of another year\'s form' => [['2026', 6, 'P', 'P6', 'A.1', 999, 2017], 'El formulario de 2026 no tiene esa columna.'],
		];
	}

	/** @dataProvider noComparacion */
	public function testAComparisonThatCannotBeMadeIsRefusedWithASentence(array $arguments, string $sentence): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1']));
		self::loadP2017(ZipFixture::row(2017, 6, '900001', self::MAIN, [1 => '1']));

		$response = Server::get(RemController::class)->comparacion(...$arguments);

		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => $sentence]], [$response->getStatus(), $response->getData()]);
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

	public function testWithoutAnEstablishmentEveryRouteSaysWhatIsMissing(): void {
		self::loadP(self::deis(6, self::MAIN, [1 => '1004']));
		$this->provision(EstablishmentConfig::KEY_DEIS, '');
		$controller = Server::get(RemController::class);

		foreach ([$controller->hojas(2026), $controller->seccion(2026, 'P', 'P6', 'A.1'), $controller->evolucion(2026, 'P', 'P6', 'A.1'), $controller->comparacion('2026', 6, 'P', 'P6', 'A.1'), $controller->fila(2026, 'P', 'P6', 'A.1', self::MAIN)] as $response) {
			self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Esta instalación todavía no tiene su establecimiento configurado: sin su código DEIS no hay cifras REM propias.']], [$response->getStatus(), $response->getData()]);
		}
	}
}
