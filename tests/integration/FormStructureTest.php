<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\BackgroundJob\RemJob;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Form\FormVersions;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Service\DroppedFiles;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\NotFoundException;
use OCP\Server;
use ReflectionMethod;
use Throwable;

/**
 * Each hoja of a diccionario as the form draws it, stored beside the labels
 * (docs/adr/0015), against the instance's real PostgreSQL. What a document
 * says is FormStructureTest's in tests/unit; here, that it is written,
 * replaced, forgotten and read again with the labels of its diccionario.
 *
 * The year 2097 belongs to these tests. Serie D's 2027 of the held version is
 * cleaned after, and that test skips itself on an instance that has it.
 */
final class FormStructureTest extends IntegrationTestCase {
	private const YEAR = 2097;

	private const STEP = '000023Date20261231180000';

	protected function setUp(): void {
		parent::setUp();
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');
	}

	protected function tearDown(): void {
		$this->runStep(self::STEP);
		$this->clean('anio = ' . self::YEAR);
		Server::get(DroppedFiles::class)->remove(self::YEAR);
		ZipFixture::cleanup();
		XlsxFixture::cleanup();
		parent::tearDown();
	}

	private function clean(string $rows): void {
		foreach (['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
			$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE $rows");
		}
	}

	private static function zip(string $serie, string $dictionary): string {
		return ZipFixture::zip([
			"Datos/Serie{$serie}2097.csv" => ZipFixture::member(self::YEAR, ZipFixture::establishments(2)),
			"Diccionarios/DICCIONARIO CODIGOS S{$serie}_27_V1.0.xlsm" => (string)file_get_contents($dictionary),
		]);
	}

	private static function import(string $serie, string $zip): void {
		Server::get(RemImporter::class)->import(new LocalRange($zip), self::YEAR, $serie, IngestState::ORIGIN_FILE);
	}

	/** @return array<string, array> */
	private static function hojas(string $serie, int $anio = self::YEAR): array {
		return Server::get(Catalog::class)->hojas($anio, $serie);
	}

	/** @return list<array<string, mixed>> every stored label, whole */
	private function labels(int $anio = self::YEAR): array {
		return $this->db()->executeQuery('SELECT * FROM *PREFIX*estadistica_code WHERE anio = ? ORDER BY serie, orden', [$anio])->fetchAll();
	}

	public function testEachHojaIsStoredAsReadAndForgottenWithItsYear(): void {
		$path = self::official('dictionary', 'SP_27_V1.0');

		self::import('P', self::zip('P', $path));

		$hojas = self::hojas('P');
		self::assertSame(['P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'P7', 'P9', 'P11', 'P12', 'P13'], array_keys($hojas), 'in the form\'s order');
		self::assertSame(DictionaryParser::parse(XlsxReader::open($path))['hojas'], $hojas);
		self::assertSame([], self::hojas('A'), 'another serie has none');
		self::assertSame([], self::hojas('P', self::YEAR + 1), 'another year is not lent this one\'s');

		self::import('P', self::zip('P', self::dictionary()));
		self::assertSame(['P12'], array_keys(self::hojas('P')), 'a diccionario read later replaces every hoja');

		Server::get(RemImporter::class)->forget(self::YEAR);
		self::assertSame([], self::hojas('P'));
	}

	/** A diccionario of one hoja. */
	private static function dictionary(): string {
		return XlsxFixture::workbook(['P12' => [
			1 => ['B' => 'SECCIÓN A: PRIMERA'],
			2 => ['B' => 'EDAD', 'C' => 'Mujeres'],
			3 => ['A' => 'P1206010', 'B' => 'De 25 a 29 años', 'C' => 'COL01'],
		]]);
	}

	public function testTheLabelsAndTheHojasAreStoredTogetherOrNotAtAll(): void {
		self::import('P', self::zip('P', self::dictionary()));
		$before = $this->labels();
		$table = $this->prefixedTable('estadistica_hoja');
		$this->db()->executeStatement("ALTER TABLE $table RENAME COLUMN documento TO otro");

		try {
			self::import('P', self::zip('P', self::official('dictionary', 'SP_27_V1.0')));
		} catch (Throwable) {
			// What matters is what stayed stored.
		} finally {
			$this->db()->executeStatement("ALTER TABLE $table RENAME COLUMN otro TO documento");
		}

		self::assertSame($before, $this->labels());
		self::assertSame(['P12'], array_keys(self::hojas('P')));
	}

	/** An install updated with a diccionario stored: the job reads it again, and its labels are the same, letter by letter. */
	public function testTheUpgradeFillsTheHojasAndLeavesTheLabelsAsTheyWere(): void {
		if ((int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_dictionary')->fetchOne() > 0) {
			self::markTestSkipped('the step would queue this instance\'s own diccionarios; run the integration suite on a throwaway instance');
		}
		$zip = self::zip('P', self::official('dictionary', 'SP_27_V1.0'));
		self::import('P', $zip);
		$before = $this->labels();
		self::assertCount(638, $before);
		$this->db()->executeStatement('DROP TABLE *PREFIX*estadistica_hoja');
		$appData = Server::get(IAppDataFactory::class)->get('estadistica');
		try {
			$drops = $appData->getFolder('drops');
		} catch (NotFoundException) {
			$drops = $appData->newFolder('drops');
		}
		$drops->newFile(self::YEAR . '.zip', (string)file_get_contents($zip));
		// No daily check is due: no network.
		$this->provision(DeisRepository::KEY_CHECKED_AT, (string)time());

		$this->runStep(self::STEP);
		$this->appConfig()->clearCache(true);

		self::assertTrue(Server::get(IngestStateMapper::class)->findOrNew(self::YEAR, 'P')->getPending());
		self::assertSame([], self::hojas('P'));
		self::assertSame($before, $this->labels());

		(new ReflectionMethod(RemJob::class, 'run'))->invoke(Server::get(RemJob::class), null);

		self::assertCount(11, self::hojas('P'));
		self::assertSame($before, $this->labels());
	}

	/** A year whose labels come from the held versión de formulario has no zip to be read again from: the version is. */
	public function testAHeldVersionStoredWithoutItsHojasIsReadAgain(): void {
		$year = "anio = 2027 AND serie = 'D'";
		if ((int)$this->db()->executeQuery("SELECT (SELECT count(*) FROM *PREFIX*estadistica_ingest WHERE $year) + (SELECT count(*) FROM *PREFIX*estadistica_dictionary WHERE $year)")->fetchOne() > 0) {
			self::markTestSkipped('this instance already holds Serie D of 2027; run the integration suite on a throwaway instance');
		}
		$this->forgetFormVersions();
		try {
			Server::get(FormVersions::class)->add('SD_27_V1.0', self::official('form', 'SD_27_V1.0'), self::official('dictionary', 'SD_27_V1.0'));
			self::assertSame(['D15', 'D16'], array_keys(self::hojas('D', 2027)));
			$labels = $this->labels(2027);
			$this->db()->executeStatement("DELETE FROM *PREFIX*estadistica_hoja WHERE $year");

			self::assertSame(['D15', 'D16'], array_keys(self::hojas('D', 2027)));
			self::assertSame($labels, $this->labels(2027));
		} finally {
			$this->clean($year);
			$this->forgetFormVersions();
		}
	}
}
