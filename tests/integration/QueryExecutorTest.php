<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\DB\Exception;
use OCP\Server;

/**
 * Consultas against the instance's real PostgreSQL (acceptance a12, a16). The
 * figures are loaded the way the job loads them (RemImporter), and every
 * expected number is summed by hand from the rows below.
 *
 * 2099, Serie A (col04 / col05; an empty cell is not written):
 *
 *     estab   mes  código     col04  col05
 *     900001   1   02010420     10      5
 *     900001   1   03500366      1
 *     900001   1   03500400    100
 *     900001   1   09000001   1000            in no dictionary
 *     900001   2   02010420     20            (and col01 = 7, col50 = 3)
 *     900002   1   02010420     30     10     another establishment
 *
 * 2098 has no dictionary, so it borrows 2099's: 900001 reports 2 in
 * December and 900002 reports 8 in November (02010420, col04).
 *
 * The years 2098–2099 are these tests' own (RemImportTest's reasoning).
 */
class QueryExecutorTest extends IntegrationTestCase {
	private const YEARS = [2098, 2099];

	private const DICTIONARY = 'Diccionarios/DICCIONARIO CODIGOS SA_99_V1.0.xlsm';

	private QueryExecutor $executor;

	protected function setUp(): void {
		parent::setUp();
		$this->executor = Server::get(QueryExecutor::class);

		// The local establishment is read from app config, written as occ writes it; the loads store its rows alone.
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');
		$importer = Server::get(RemImporter::class);
		$member = ZipFixture::header()
			. ZipFixture::row(2099, 1, '900001', '02010420', [4 => '10', 5 => '5'])
			. ZipFixture::row(2099, 1, '900001', '03500366', [4 => '1'])
			. ZipFixture::row(2099, 1, '900001', '03500400', [4 => '100'])
			. ZipFixture::row(2099, 1, '900001', '09000001', [4 => '1000'])
			. ZipFixture::row(2099, 2, '900001', '02010420', [1 => '7', 4 => '20', 50 => '3'])
			. ZipFixture::row(2099, 1, '900002', '02010420', [4 => '30', 5 => '10']);
		$state = $importer->import(new LocalRange(ZipFixture::zip([
			'Datos/SerieA2099.csv' => $member,
			self::DICTIONARY => (string)file_get_contents(XlsxFixture::dictionary()),
		])), 2099, 'A', IngestState::ORIGIN_FILE);
		self::assertSame(5, $state->getRowCount(), 'the 2099 fixture loads, 900001\'s rows alone');

		$state = $importer->import(new LocalRange(ZipFixture::zip(['SerieA2098.csv' => ZipFixture::header()
			. ZipFixture::row(2098, 11, '900002', '02010420', [4 => '8'])
			. ZipFixture::row(2098, 12, '900001', '02010420', [4 => '2'])])), 2098, 'A', IngestState::ORIGIN_FILE);
		self::assertSame(1, $state->getRowCount(), 'the 2098 fixture loads');
	}

	protected function tearDown(): void {
		foreach (self::YEARS as $year) {
			foreach (['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = ?", [$year]);
			}
		}
		$this->appConfig()->deleteKey('estadistica', RemImporter::KEY_ESTAB);
		ZipFixture::cleanup();
		XlsxFixture::cleanup();
		parent::tearDown();
	}

	/** Each month sums the chosen cells of the named códigos that were reported; a month with none is no point, not 0. */
	public function testAMonthSumsItsReportedCells(): void {
		$every = array_map(static fn (int $col): string => sprintf('col%02d', $col), range(1, 50));
		foreach ([
			[['02010420'], ['col04', 'col05'], ['2099-01' => 15.0, '2099-02' => 20.0]],
			[['02010420', '03500366'], ['col04', 'col05'], ['2099-01' => 16.0, '2099-02' => 20.0]],
			[['02010420', '03500366', '03500400', '06900300'], $every, ['2099-01' => 116.0, '2099-02' => 30.0]],
			[['02010420'], ['col05'], ['2099-01' => 5.0]],
			[['09000001'], ['col04'], ['2099-01' => 1000.0]],
			[['06900300'], ['col04', 'col05'], []],
		] as [$codigos, $columnas, $expected]) {
			self::assertSame($expected, $this->series('rem-a', '2099-01', '2099-12', $codigos, $columnas), implode(', ', $codigos));
		}
	}

	/** Meta I's window: a periodo across a year stays in the calendar's order, and takes no month outside it. */
	public function testAPeriodoAcrossAYearStaysInOrder(): void {
		self::assertSame(['2098-12' => 2.0, '2099-01' => 10.0], $this->series('rem-a', '2098-11', '2099-01', ['02010420'], ['col04']));
	}

	/** A código is labelled by its year's own dictionary, or by the nearest later one's, and says whose it is. */
	public function testACodigoIsLabelledForTheChosenColumns(): void {
		$label = static fn (int $anio): array => QueryExecutor::label(Server::get(Catalog::class)->labels($anio, 'A', ['02010420'])['02010420'], $anio, [4, 5]);
		$own = [
			'codigo' => '02010420',
			'hoja' => 'A03',
			'seccion' => 'SECCIÓN A: PRIMERA SECCIÓN',
			'prestacion' => 'Evaluación › Normal',
			'columnas' => ['col04' => 'POR EDAD › Menos de 1 año › Hombres', 'col05' => 'POR EDAD › Menos de 1 año › Mujeres'],
			'nota' => null,
		];

		self::assertSame($own, $label(2099));
		self::assertSame(['nota' => 'etiqueta de 2099'] + $own, ['nota' => $label(2098)['nota']] + $label(2098));
	}

	/**
	 * An install upgraded to 000018 holds its series in one letter: widening
	 * them keeps the rows where they are, and a consulta answers the same.
	 */
	public function testAnInstallWithDataIsWidenedWithoutARewriteAndAnswersTheSame(): void {
		foreach (self::serieTables() as [$table]) {
			$this->db()->executeStatement("ALTER TABLE *PREFIX*$table ALTER COLUMN serie TYPE VARCHAR(1)");
		}
		// The file a table's rows are in: a rewrite gives it another.
		$files = fn (): array => array_map(
			fn (array $table): string => (string)$this->db()->executeQuery("SELECT pg_relation_filenode('*PREFIX*{$table[0]}')")->fetchOne(),
			self::serieTables(),
		);
		$answer = fn (): array => $this->series('rem-a', '2099-01', '2099-02', ['02010420'], ['col04', 'col05']);
		$before = [$files(), $answer()];

		$this->runStep('000018Date20261222000000');

		self::assertSame($before, [$files(), $answer()]);
		foreach (self::serieTables() as [$table]) {
			self::assertSame(2, $this->serieLength($table), $table);
		}
	}

	/** a16: the transaction is PostgreSQL's to hold to reading, whatever SQL reaches it. */
	public function testAWriteThroughTheExecutorFailsInPostgresql(): void {
		foreach ([
			'INSERT' => ['INSERT INTO *PREFIX*estadistica_rem (serie, anio, mes, estab, codigo) VALUES (?, ?, ?, ?, ?)', ['A', 2099, 3, 900009, '02010420']],
			'DELETE' => ['DELETE FROM *PREFIX*estadistica_rem WHERE anio = ?', [2099]],
		] as $verb => [$sql, $params]) {
			try {
				$this->executor->readOnly(fn (): int => $this->db()->executeStatement($sql, $params));
				self::fail("$verb went through");
			} catch (Exception $e) {
				self::assertStringContainsString("cannot execute $verb in a read-only transaction", $e->getMessage());
			}
		}

		self::assertFalse($this->db()->inTransaction(), 'the failed transaction was rolled back');
		self::assertSame(5, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_rem WHERE anio = ?', [2099])->fetchOne(), 'the rows are untouched');
	}

	/**
	 * a16: a statement past the timeout is cancelled, and says so in Spanish.
	 * The message does not claim the cause: PostgreSQL raises the same
	 * SQLSTATE when an administrator cancels the statement.
	 */
	public function testAStatementPastTheTimeoutIsCancelled(): void {
		$started = microtime(true);
		try {
			$this->executor->readOnly(fn (): array => $this->db()->executeQuery('SELECT pg_sleep(3)')->fetchAll(), 1000);
			self::fail('the statement ran to the end');
		} catch (RefusedException $e) {
			self::assertSame('La consulta se canceló antes de terminar: superó el límite de 1 s, o el servidor la interrumpió. Vuelve a intentarlo.', $e->getMessage());
		}
		self::assertLessThan(2.5, microtime(true) - $started, 'cancelled at the timeout, not at the end of the sleep');

		self::assertFalse($this->db()->inTransaction());
		self::assertSame(1, $this->executor->readOnly(fn (): int => (int)$this->db()->executeQuery('SELECT 1')->fetchOne()), 'the connection answers the next consulta');
	}
}
