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
 * What the tests of «Consultar el REM» share. The form is DEIS's own 2026
 * diccionario and the rows are written by each test as DEIS publishes them,
 * loaded the way the job loads them.
 *
 * The years 2017 to 2028 are these tests' own: they skip themselves on an
 * instance that holds one of them.
 */
abstract class RemTestCase extends IntegrationTestCase {
	/** P6 A.1's main row: «Número de personas en control en el programa». */
	final protected const MAIN = 'P6221000';

	private const YEARS = 'anio BETWEEN 2017 AND 2028';

	private const TABLES = ['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_hoja', 'estadistica_dictionary', 'estadistica_planilla', 'estadistica_planilla_rem'];

	private bool $isOurs = false;

	protected function setUp(): void {
		parent::setUp();
		foreach (self::TABLES as $table) {
			if ((int)$this->db()->executeQuery("SELECT count(*) FROM *PREFIX*$table WHERE " . self::YEARS)->fetchOne() > 0) {
				self::markTestSkipped("this instance holds a year of 2017 to 2028 in $table");
			}
		}
		$this->isOurs = true;
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');
	}

	protected function tearDown(): void {
		foreach ($this->isOurs ? self::TABLES : [] as $table) {
			$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE " . self::YEARS);
		}
		ZipFixture::cleanup();
		XlsxFixture::cleanup();
		parent::tearDown();
	}

	/** Serie P of 2026 as DEIS's zip brings it: its diccionario and $rows. */
	final protected static function loadP(string ...$rows): void {
		self::load(2026, 'P', (string)file_get_contents(XlsxFixture::official('P', 2026)), ...$rows);
	}

	final protected static function load(int $anio, string $serie, string $dictionary, string ...$rows): void {
		$zip = ZipFixture::zip([
			"Datos/Serie$serie$anio.csv" => ZipFixture::header() . implode($rows),
			'Diccionarios/DICCIONARIO CODIGOS S' . $serie . '_' . ($anio % 100) . '_V1.0.xlsm' => $dictionary,
		]);
		Server::get(RemImporter::class)->import(new LocalRange($zip), $anio, $serie, IngestState::ORIGIN_FILE);
	}

	/** The row DEIS publishes for a month of 2026: $cols, COLnn → figure. */
	final protected static function deis(int $mes, string $codigo, array $cols): string {
		return ZipFixture::row(2026, $mes, '900001', $codigo, $cols);
	}

	/** A hoja D15 with two rows of data, whose first column and first row a year may call otherwise, and their total. */
	final protected static function yearForm(string $columna, string $fila, string $total = 'C3+C4'): string {
		return (string)file_get_contents(XlsxFixture::workbook(['D15' => [
			1 => ['B' => 'SECCIÓN A: MOVIMIENTO'],
			2 => ['B' => 'PRODUCTO', 'C' => $columna, 'D' => 'Mujeres'],
			3 => ['A' => '15000010', 'B' => $fila, 'C' => 'COL01', 'D' => 'COL02'],
			4 => ['A' => '15000020', 'B' => 'Otra', 'C' => 'COL01', 'D' => 'COL02'],
			5 => ['B' => 'TOTAL', 'C' => [$total, 0], 'D' => ['D3+D4', 0]],
		]]));
	}

	/** @param array<int, array<string, array<int, string>>> $years year → código → COLnn → figure, all of June, each year with its own form of Serie P */
	final protected static function junes(array $years): void {
		foreach ($years as $anio => $rows) {
			self::load($anio, 'P', (string)file_get_contents(XlsxFixture::official('P', $anio)), ...array_map(static fn (string $codigo, array $cols): string => ZipFixture::row($anio, 6, '900001', $codigo, $cols), array_keys($rows), $rows));
		}
	}

	final protected static function seccion(string $seccion, string $hoja = 'P6', string $serie = 'P', int $anio = 2026, ?int $de = null): array {
		$response = Server::get(RemController::class)->seccion($anio, $serie, $hoja, $seccion, $de);
		self::assertSame(Http::STATUS_OK, $response->getStatus(), json_encode($response->getData()) ?: '');

		return $response->getData();
	}

	/** @return array<string, mixed> the sección's row in row $fila of the form */
	final protected static function fila(array $seccion, int $fila): array {
		return array_column(array_merge(...array_column($seccion['tablas'], 'filas')), null, 'fila')[$fila];
	}

	/** @return list<?float> the first $n figures of row $fila at the date $mes */
	final protected static function figures(array $seccion, int $fila, string $mes, int $n = 3): array {
		return array_slice(self::fila($seccion, $fila)['cifras'][array_search($mes, array_column($seccion['fechas'], 'mes'), true)], 0, $n);
	}
}
