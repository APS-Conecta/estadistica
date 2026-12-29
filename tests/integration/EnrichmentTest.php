<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Register\RegisterParser;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Rem\ZipDirectory;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\Server;

/**
 * What the REM rows join, against the instance's real PostgreSQL: the
 * establishments (acceptance a5), the labels (a6) and the fuentes that report
 * both (a14), loaded the way the job and the drop door load them.
 *
 * The years 2097–2099 are these tests' own (RemImportTest's reasoning). The
 * register is one whole table, so these tests skip themselves on an instance
 * that already holds one (the a21 manual run's) rather than replace it.
 */
class EnrichmentTest extends IntegrationTestCase {
	private const UID = 'admin';

	private const YEARS = [2097, 2098, 2099];

	private const DROPPED = 'estadistica-enrichment-test.xlsx';

	private const DICTIONARY = 'Diccionarios/DICCIONARIO CODIGOS SA_99_V1.0.xlsm';

	/** Whether the register is this test's to empty: false when the instance held one already. */
	private bool $ownsRegister = false;

	protected function setUp(): void {
		parent::setUp();
		if ((int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_establishment')->fetchOne() > 0) {
			self::markTestSkipped('this instance already holds a Base de Establecimientos; run the integration suite on a throwaway instance');
		}
		$this->ownsRegister = true;
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');
	}

	protected function tearDown(): void {
		foreach (self::YEARS as $year) {
			foreach (['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = ?", [$year]);
			}
		}
		if ($this->ownsRegister) {
			$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_establishment');
			Server::get(IAppConfig::class)->deleteKey('estadistica', Register::KEY);
		}
		try {
			Server::get(IRootFolder::class)->getUserFolder(self::UID)->get(self::DROPPED)->delete();
		} catch (NotFoundException) {
			// Only the drop test puts a file in Files.
		}
		ZipFixture::cleanup();
		XlsxFixture::cleanup();
		parent::tearDown();
	}

	/** @param array<string, string> $members */
	private function import(int $year, array $members): IngestState {
		return Server::get(RemImporter::class)->import(new LocalRange(ZipFixture::zip($members)), $year, 'A', IngestState::ORIGIN_FILE);
	}

	/** The fixture dictionary's bytes, as a zip member. */
	private static function dictionary(): string {
		return (string)file_get_contents(XlsxFixture::dictionary());
	}

	/** @param list<array<string, string|int|null>> $establishments */
	private static function registerRows(array $establishments): array {
		return RegisterParser::parse(XlsxReader::open(XlsxFixture::register($establishments)))['rows'];
	}

	/** @return array<string, mixed> (año, serie)'s row of Catalog::status() */
	private static function dictionaryRow(int $anio): array {
		foreach (Server::get(Catalog::class)->status() as $row) {
			if ($row['anio'] === $anio && $row['serie'] === 'A') {
				return $row;
			}
		}
		self::fail("no dictionary row for $anio");
	}

	/** a5: every stored row resolves tipo, comuna, servicio, región and dependencia from the register. */
	public function testEveryStoredRowResolvesItsEstablishmentFromTheRegister(): void {
		Server::get(Register::class)->replace(self::registerRows([
			XlsxFixture::establishment(900001),
			XlsxFixture::establishment(900002, ['tipo' => 'Posta de Salud Rural (PSR)', 'comuna_cut' => '99002', 'comuna' => 'Comuna Dos']),
			XlsxFixture::establishment(900003, ['dependencia' => 'Servicio de Salud', 'servicio_codigo' => '92', 'servicio' => 'Servicio de Salud Dos']),
			XlsxFixture::establishment(900004, ['region_codigo' => '98', 'region' => 'Región Dos']),
		]), IngestState::ORIGIN_DEIS, 2098);
		$this->import(2099, ['SerieA2099.csv' => ZipFixture::member(2099, ZipFixture::establishments(4))]);

		$row = $this->db()->executeQuery(
			'SELECT count(*) AS n, count(e.estab) AS joined, count(e.tipo) AS tipo, count(e.comuna) AS comuna, '
			. 'count(e.servicio) AS servicio, count(e.region) AS region, count(e.dependencia) AS dependencia '
			. 'FROM *PREFIX*estadistica_rem r LEFT JOIN *PREFIX*estadistica_establishment e ON e.estab = r.estab '
			. 'WHERE r.anio = ? AND r.serie = ?',
			[2099, 'A'],
		)->fetch();
		self::assertSame(4, (int)$row['n'], '900001 × 2 months × 2 códigos');
		foreach (['joined', 'tipo', 'comuna', 'servicio', 'region', 'dependencia'] as $attribute) {
			self::assertSame(4, (int)$row[$attribute], "every stored row resolves its $attribute");
		}
	}

	/** «Informe del mes» carries the name the register gives our code, when it has one. */
	public function testTheRegisterNamesTheCentreAndNoCodeItLacks(): void {
		$register = Server::get(Register::class);
		self::assertNull($register->nameOf('900001'), 'an empty register names nobody');

		$register->replace(self::registerRows([
			XlsxFixture::establishment(900001, ['nombre' => 'Centro de Salud Familiar Uno']),
			XlsxFixture::establishment(900002, ['nombre' => null]),
		]), IngestState::ORIGIN_DEIS, 2098);

		self::assertSame('Centro de Salud Familiar Uno', $register->nameOf('900001'));
		self::assertNull($register->nameOf('900002'), 'a row with no name');
		self::assertNull($register->nameOf('900003'));
		self::assertNull($register->nameOf(''), 'no establishment configured');
	}

	/** The drop door: a Base de Establecimientos picked in Files replaces the whole register at once. */
	public function testADroppedBaseReplacesTheWholeRegisterAtOnce(): void {
		Server::get(Register::class)->replace(self::registerRows([XlsxFixture::establishment(900009)]), IngestState::ORIGIN_DEIS, 2098);
		$this->putInFiles(self::UID, self::DROPPED, XlsxFixture::register([XlsxFixture::establishment(900001), XlsxFixture::establishment(900002)]));

		self::assertSame(['establecimientos' => 2], $this->dropsFor(self::UID)->accept('/' . self::DROPPED));

		self::assertSame([900001, 900002], array_map('intval', $this->db()->executeQuery(
			'SELECT estab FROM *PREFIX*estadistica_establishment ORDER BY estab',
		)->fetchFirstColumn()));
		$status = Server::get(Register::class)->status();
		self::assertSame([IngestState::ORIGIN_FILE, null, 2], [$status['origin'], $status['year'], $status['rows']]);
	}

	/** @return array<string, array{\Closure(): string, string}> a workbook that is not a Base de Establecimientos this app reads, and the reason it is refused with */
	public static function notTheBase(): array {
		return [
			'a dictionary' => [static fn (): string => XlsxFixture::dictionary(), 'no es la Base de Establecimientos del DEIS'],
			'a Base whose sheet inflates past its declared size' => [static fn (): string => XlsxFixture::declaring(XlsxFixture::register([XlsxFixture::establishment(900001)]), 'xl/worksheets/sheet1.xml', 0.5), 'El ZIP no trae ninguna serie del REM, y tampoco es la Base de Establecimientos del DEIS.'],
		];
	}

	/**
	 * @dataProvider notTheBase
	 * @param \Closure(): string $workbook
	 * @param string $reason what the refusal says
	 */
	public function testADroppedWorkbookThatIsNotTheBaseIsRefusedAndTheRegisterStays(\Closure $workbook, string $reason): void {
		Server::get(Register::class)->replace(self::registerRows([XlsxFixture::establishment(900009)]), IngestState::ORIGIN_DEIS, 2098);
		$this->putInFiles(self::UID, self::DROPPED, $workbook());

		try {
			$this->dropsFor(self::UID)->accept('/' . self::DROPPED);
			self::fail('the workbook was taken for the register');
		} catch (RefusedException $e) {
			self::assertStringContainsString($reason, $e->getMessage());
		}
		self::assertSame(1, Server::get(Register::class)->status()['rows']);
	}

	/** a6, through the database: the zip's own dictionary labels its year, and what it lacks is counted. */
	public function testTheDictionaryInTheZipLabelsItsYearAndCountsWhatItLacks(): void {
		$zip = ZipFixture::zip([
			'Datos/SerieA2099.csv' => ZipFixture::member(2099, ZipFixture::establishments(2), ['02010420', '03500366', '09000001']),
			self::DICTIONARY => self::dictionary(),
		]);
		$state = Server::get(RemImporter::class)->import(new LocalRange($zip), 2099, 'A', IngestState::ORIGIN_FILE);
		self::assertNull($state->getLastError(), 'the figures load');

		$catalog = Server::get(Catalog::class);
		$labels = $catalog->labels(2099, 'A', ['02010420', '09000001']);
		self::assertSame(
			['hoja' => 'A03', 'seccion' => 'SECCIÓN A: PRIMERA SECCIÓN', 'prestacion' => 'Evaluación › Normal', 'columna' => 'POR EDAD › Menos de 1 año › Mujeres', 'nota' => null],
			Catalog::describe($labels['02010420'], 2099, 5),
		);
		self::assertSame(Catalog::NO_LABEL, $labels['09000001']['prestacion']);

		$row = self::dictionaryRow(2099);
		self::assertSame(['DICCIONARIO CODIGOS SA_99_V1.0.xlsm', 4, 1, 2099, null], [$row['file'], $row['codes'], $row['unmapped'], $row['labelsFrom'], $row['error']]);
		self::assertTrue(
			$catalog->judged(2099, 'A', DictionaryParser::member(ZipDirectory::read(new LocalRange($zip)), 'A')),
			'the daily check will not read these bytes again',
		);

		$tree = $catalog->tree(2099, 'A');
		self::assertSame([2099, 'DICCIONARIO CODIGOS SA_99_V1.0.xlsm'], [$tree['etiquetas_de'], $tree['diccionario']]);
		self::assertSame(['A03', 'REM-A03. HOJA DE PRUEBA'], [$tree['hojas'][0]['hoja'], $tree['hojas'][0]['titulo']]);
		self::assertSame(['col' => 'col01', 'etiqueta' => 'TOTAL › Ambos sexos'], $tree['hojas'][0]['secciones'][0]['columnas'][0]);
		self::assertSame(['codigo' => '02010420', 'etiqueta' => 'Evaluación › Normal'], $tree['hojas'][0]['secciones'][0]['prestaciones'][0]);
	}

	/** A year whose zip carries no dictionary this app reads borrows the nearest later year's labels, and says so. */
	public function testAYearWithoutADictionaryBorrowsTheNearestLaterYearsLabels(): void {
		$this->import(2099, ['Datos/SerieA2099.csv' => ZipFixture::member(2099, ZipFixture::establishments(2)), self::DICTIONARY => self::dictionary()]);
		$this->import(2098, ['SerieA2098.csv' => ZipFixture::member(2098, ZipFixture::establishments(2))]);

		$catalog = Server::get(Catalog::class);
		self::assertSame('etiqueta de 2099', Catalog::describe($catalog->labels(2098, 'A', ['03500366'])['03500366'], 2098, 1)['nota']);
		$row = self::dictionaryRow(2098);
		self::assertSame([null, 0, 0, 2099], [$row['file'], $row['codes'], $row['unmapped'], $row['labelsFrom']]);
		self::assertSame(2099, $catalog->tree(2098, 'A')['etiquetas_de']);
	}

	/** #26: 2099 plays 2026, whose own dictionary (2026's layout) lacks a código 2098 and 2097 label. */
	public function testACodigoItsYearsDictionaryLacksTakesTheNearestEarlierYearsLabel(): void {
		foreach ([2097, 2098] as $year) {
			$this->import($year, ["Datos/SerieA$year.csv" => ZipFixture::member($year, ZipFixture::establishments(2)), self::DICTIONARY => self::dictionary()]);
		}
		$this->import(2099, [
			'Datos/SerieA2099.csv' => ZipFixture::member(2099, ZipFixture::establishments(2), ['01010101', '03500366', '09000001']),
			self::DICTIONARY => (string)file_get_contents(XlsxFixture::dictionary2026('A')),
		]);

		$labels = Server::get(Catalog::class)->labels(2099, 'A', ['01010101', '03500366', '09000001']);
		self::assertSame(
			['hoja' => 'A03', 'seccion' => 'SECCIÓN A: PRIMERA SECCIÓN', 'prestacion' => 'Evaluación › Alterada', 'columna' => 'TOTAL › Ambos sexos', 'nota' => 'etiqueta de 2098'],
			Catalog::describe($labels['03500366'], 2099, 1),
			'the nearest earlier year, not the furthest',
		);
		self::assertNull(Catalog::describe($labels['01010101'], 2099, 1)['nota'], 'its own dictionary labels it');
		self::assertSame(Catalog::NO_LABEL, $labels['09000001']['prestacion'], 'no dictionary labels it');
		self::assertSame(1, self::dictionaryRow(2099)['unmapped'], 'only 09000001 is counted');
	}

	/** @return array<string, array{\Closure(): string}> the bytes of a dictionary XlsxReader refuses */
	public static function unreadableDictionaries(): array {
		return [
			'not a workbook' => [static fn (): string => 'no es una planilla'],
			'its shared strings inflate past their declared size' => [static fn (): string => (string)file_get_contents(XlsxFixture::declaring(XlsxFixture::dictionary(), 'xl/sharedStrings.xml', 0.5))],
		];
	}

	/**
	 * #74: a dictionary that is not one never holds back the figures, and says why.
	 *
	 * @dataProvider unreadableDictionaries
	 * @param \Closure(): string $dictionary
	 */
	public function testADictionaryThatCannotBeReadKeepsTheFiguresAndSaysWhy(\Closure $dictionary): void {
		$state = $this->import(2099, ['Datos/SerieA2099.csv' => ZipFixture::member(2099, ZipFixture::establishments(2)), self::DICTIONARY => $dictionary()]);

		self::assertNull($state->getLastError());
		self::assertSame(4, $state->getRowCount());
		$row = self::dictionaryRow(2099);
		self::assertStringContainsString('no se pudo leer', (string)$row['error']);
		self::assertSame([0, 2], [$row['codes'], $row['unmapped']], 'both códigos are «sin descripción»');
	}

	public function testForgettingAYearDropsItsLabels(): void {
		$this->import(2098, ['Datos/SerieA2098.csv' => ZipFixture::member(2098, ZipFixture::establishments(2)), self::DICTIONARY => self::dictionary()]);
		self::assertSame(4, self::dictionaryRow(2098)['codes']);

		Server::get(RemImporter::class)->forget(2098);

		self::assertSame(0, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_code WHERE anio = ?', [2098])->fetchOne());
		self::assertSame(0, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_dictionary WHERE anio = ?', [2098])->fetchOne());
	}

	/** a14: the fuentes say what is loaded, up to when, and how whole. */
	public function testTheFuentesSayWhatIsLoadedAndHowWhole(): void {
		$this->import(2099, [
			'Datos/SerieA2099.csv' => ZipFixture::member(2099, ZipFixture::establishments(3), ['02010420', '09000001']),
			self::DICTIONARY => self::dictionary(),
		]);
		Server::get(Register::class)->replace(self::registerRows([XlsxFixture::establishment(900001), XlsxFixture::establishment(900002)]), IngestState::ORIGIN_DEIS, 2098);
		$sources = Server::get(Sources::class);

		$fuentes = array_column($sources->all(), null, 'id');
		self::assertSame(['rem-a', 'rem-bm', 'rem-bs', 'rem-d', 'rem-p', 'establecimientos', 'piv'], array_keys($fuentes));
		self::assertSame(
			['anio' => 2099, 'fecha_corte' => '2099-02', 'filas' => 4, 'estado' => 'ok', 'sin_descripcion' => 1, 'etiquetas_de' => 2099],
			$fuentes['rem-a']['anios'][0],
		);
		self::assertSame(['datos públicos DEIS', '2099-02', 'ok'], [$fuentes['rem-a']['origen'], $fuentes['rem-a']['fecha_corte'], $fuentes['rem-a']['estado']]);
		self::assertSame(['datos públicos DEIS', '2098', 2, 'ok'], [$fuentes['establecimientos']['origen'], $fuentes['establecimientos']['fecha_corte'], $fuentes['establecimientos']['filas'], $fuentes['establecimientos']['estado']]);

		self::assertSame(
			[['valor' => 'Centro de Salud Familiar (CESFAM)', 'establecimientos' => 2]],
			$sources->one('establecimientos', null)['catalogo']['tipos'],
		);
		try {
			$sources->one('rem-a', 2008);
			self::fail('a year before DEIS publishes was answered');
		} catch (RefusedException $e) {
			self::assertStringContainsString('El año debe estar entre 2009 y', $e->getMessage());
		}
		$this->expectException(DoesNotExistException::class);
		$sources->one('nada', null);
	}
}
