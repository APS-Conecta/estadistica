<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\BackgroundJob\RemJob;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RangeReader;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Rem\ZipDirectory;
use OCA\Estadistica\Service\DroppedFiles;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\YearWindow;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Server;
use ReflectionMethod;

/**
 * The importer and the drop door against the instance's real PostgreSQL:
 * acceptance a3 (the drop half), a4 and a5, with the #74 negatives first
 * (epidemiologia 3f07b81), and a year the window lets go. Nothing here
 * reaches DEIS: the job runs with a pair queued and its zip in the drops, or,
 * with nothing queued, with the daily check marked as just done
 * (DeisRepositoryTest covers that check, over a fake server).
 *
 * The years 2097–2099 belong to these tests. DEIS will not publish them in
 * this app's lifetime, so no real load is ever touched. The drop cases need a
 * year inside the window, so they use the current year. They skip themselves
 * on an instance that already knows that year (the a21 manual run's data).
 *
 * The user is `admin`, the only account compose.dev.yaml creates (territorio's
 * FilesImportTest).
 */
class RemImportTest extends IntegrationTestCase {
	private const UID = 'admin';

	private const DROPPED = 'estadistica-rem-import-test.zip';

	/** @var list<int> years whose rows and state this test removes */
	private array $years = [2097, 2098, 2099];

	protected function tearDown(): void {
		foreach ($this->years as $year) {
			foreach (['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = ?", [$year]);
			}
			Server::get(DroppedFiles::class)->remove($year);
		}
		try {
			Server::get(IRootFolder::class)->getUserFolder(self::UID)->get(self::DROPPED)->delete();
		} catch (NotFoundException) {
			// The usual case: this test put nothing in Files.
		}
		ZipFixture::cleanup();
		parent::tearDown();
	}

	private function import(string $zip, int $year, string $serie = 'A'): IngestState {
		return Server::get(RemImporter::class)->import(new LocalRange($zip), $year, $serie, IngestState::ORIGIN_FILE);
	}

	private function state(int $year, string $serie = 'A'): IngestState {
		return Server::get(IngestStateMapper::class)->findOrNew($year, $serie);
	}

	/** @return array{rows: int, total: float} what a reader of (año, serie) sees */
	private function snapshot(int $year, string $serie = 'A'): array {
		$row = $this->db()->executeQuery(
			'SELECT count(*) AS n, COALESCE(sum(col01), 0) AS total FROM *PREFIX*estadistica_rem WHERE anio = ? AND serie = ?',
			[$year, $serie],
		)->fetch();

		return ['rows' => (int)$row['n'], 'total' => (float)$row['total']];
	}

	/** A complete load of 2098 Serie A to protect: 10 establishments in servicio 91, 10 in 92. */
	private function loadComplete2098(): array {
		$establishments = ZipFixture::establishments(20);
		$servicioOf = array_combine($establishments, [...array_fill(0, 10, '91'), ...array_fill(0, 10, '92')]);
		$state = $this->import(ZipFixture::zip(['SerieA2098.csv' => ZipFixture::member(2098, $establishments, servicioOf: $servicioOf)]), 2098);
		self::assertNull($state->getLastError(), 'the baseline load must succeed');

		return $this->snapshot(2098);
	}

	/** The current year, claimed for this test, unless the instance already holds it. */
	private function dropYear(): int {
		$year = Server::get(YearWindow::class)->currentYear();
		$known = (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_ingest WHERE anio = ?', [$year])->fetchOne();
		if ($known > 0) {
			self::markTestSkipped("this instance already holds REM state for $year; run the integration suite on a throwaway instance");
		}
		$this->years[] = $year;

		return $year;
	}

	/**
	 * #25: the fecha de corte is the last month whose rows reach three quarters
	 * of the month before's, so a month a few establishments reported ahead of
	 * the rest is past it.
	 */
	public function testTheFechaDeCorteIsTheLastMonthReachingThreeQuartersOfTheMonthBefore(): void {
		$january = ZipFixture::member(2099, ZipFixture::establishments(4), ['02010420'], 1);
		$february = static fn (int $count): string => implode('', array_map(
			static fn (string $estab): string => ZipFixture::row(2099, 2, $estab, '02010420', [1 => '2']),
			ZipFixture::establishments($count),
		));

		self::assertSame('2099-02', $this->import(ZipFixture::zip(['SerieA2099.csv' => $january . $february(3)]), 2099)->getFechaCorte(), '3 rows of 4 reach it');
		self::assertSame('2099-01', $this->import(ZipFixture::zip(['SerieA2099.csv' => $january . $february(2)]), 2099)->getFechaCorte(), '2 rows of 4 fall short');
	}

	/** a5: the whole national member, every establishment and month; the center's share read through config. */
	public function testAFreshYearLoadsTheWholeNationalMember(): void {
		$this->provision(EstablishmentConfig::KEY_DEIS, '900002');
		$member = ZipFixture::member(2099, ZipFixture::establishments(5));

		$state = $this->import(ZipFixture::zip(['SerieA2099.csv' => $member]), 2099);

		self::assertNull($state->getLastError());
		self::assertSame(20, $state->getRowCount(), '5 establishments × 2 months × 2 códigos');
		self::assertSame('2099-02', $state->getFechaCorte());
		self::assertFalse($state->isIncomplete());
		self::assertSame(IngestState::ORIGIN_FILE, $state->getOrigin());
		self::assertSame(['rows' => 20, 'total' => 30.0], $this->snapshot(2099), 'col01 = month: 5 × 2 × (1 + 2)');
		self::assertSame(0, (int)$this->db()->executeQuery(
			'SELECT count(*) FROM *PREFIX*estadistica_rem WHERE anio = ? AND col03 IS NOT NULL',
			[2099],
		)->fetchOne(), 'an empty cell is stored as NULL, never 0');

		$distinct = (int)$this->db()->executeQuery(
			'SELECT count(DISTINCT estab) FROM *PREFIX*estadistica_rem WHERE anio = ? AND serie = ?',
			[2099, 'A'],
		)->fetchOne();
		self::assertGreaterThan(1, $distinct, 'the national extract, not one establishment');

		$center = Server::get(EstablishmentConfig::class)->get()->deisCode;
		$ours = (int)$this->db()->executeQuery(
			'SELECT count(*) FROM *PREFIX*estadistica_rem WHERE anio = ? AND serie = ? AND estab = ?',
			[2099, 'A', (int)$center],
		)->fetchOne();
		self::assertSame(preg_match_all('/;2099;' . $center . ';/', $member), $ours, "the configured center's rows are all there");
	}

	/** #74 and a4: the garbage 200, as a whole file and as a member. */
	public function testGarbageLeavesTheLastGoodLoadAndSaysWhy(): void {
		$before = $this->loadComplete2098();
		$loaded = $this->state(2098)->getLastSuccess();

		$notAZip = $this->import(ZipFixture::file(ZipFixture::GARBAGE), 2098);
		self::assertStringContainsString('no es un ZIP', (string)$notAZip->getLastError());

		$notRem = $this->import(ZipFixture::zip(['SerieA2098.csv' => ZipFixture::GARBAGE]), 2098);
		self::assertStringContainsString('encabezado de una serie REM', (string)$notRem->getLastError());

		self::assertSame($before, $this->snapshot(2098));
		self::assertSame($loaded, $this->state(2098)->getLastSuccess());
		self::assertSame($before['rows'], $this->state(2098)->getRowCount());
	}

	/** a4: a member cut mid-row over a complete load keeps the complete one. */
	public function testATruncatedMemberOverACompleteLoadKeepsTheCompleteOne(): void {
		$before = $this->loadComplete2098();
		$cut = ZipFixture::member(2098, ZipFixture::establishments(20)) . '3;91;2098;9000';

		$state = $this->import(ZipFixture::zip(['SerieA2098.csv' => $cut]), 2098);

		self::assertSame($before, $this->snapshot(2098));
		self::assertStringStartsWith('Se mantiene la carga anterior', (string)$state->getLastError());
		self::assertStringContainsString('cortada', (string)$state->getLastError());
		self::assertFalse($this->state(2098)->isIncomplete(), 'the kept load is the complete one');
		self::assertNotNull($this->state(2098)->getMemberCrc(), 'judged on its content, so the same bytes are not read again');
	}

	/**
	 * The owner's decision for 2025 Serie A: with no complete copy stored, the
	 * cut member loads, flagged «incompleto», and says what is missing.
	 */
	public function testAMemberWithNoCompleteCopyLoadsFlaggedIncompleto(): void {
		$this->loadComplete2098();
		$establishments = [...ZipFixture::establishments(2), ...ZipFixture::establishments(10, 900011)];
		$servicioOf = array_combine($establishments, [...array_fill(0, 2, '91'), ...array_fill(0, 10, '92')]);
		$member = ZipFixture::member(2099, $establishments, servicioOf: $servicioOf) . '3;92;2099;9000';

		$state = $this->import(ZipFixture::zip(['SerieA2099.csv' => $member]), 2099);

		self::assertNull($state->getLastError());
		self::assertTrue($state->isIncomplete());
		self::assertStringContainsString('cortada', (string)$state->getDetail());
		self::assertStringContainsString('Servicio de salud 91: informan 2 establecimientos, frente a 10 en 2098.', (string)$state->getDetail());
		self::assertSame(48, $state->getRowCount(), '12 establishments × 2 months × 2 códigos; the fragment is not a row');
		self::assertSame(48, $this->snapshot(2099)['rows']);
	}

	/**
	 * Servicio 91: $early establishments report from January, $late only from
	 * March, each month up to $months.
	 */
	private static function staggered(int $anio, int $months, int $early = 5, int $late = 5): string {
		$member = ZipFixture::header();
		foreach (ZipFixture::establishments($early + $late) as $i => $estab) {
			for ($mes = $i < $early ? 1 : 3; $mes <= $months; $mes++) {
				$member .= ZipFixture::row($anio, $mes, $estab, '02010420', [1 => (string)$mes]);
			}
		}

		return $member;
	}

	/**
	 * #24: early in a year a member holds only its first months. It is judged
	 * against the same months of its neighbour (5 establishments by February),
	 * not the whole year (10), so the republish replaces the stored year.
	 */
	public function testAnEarlyYearIsJudgedAgainstTheSameMonthsOfItsNeighbour(): void {
		$this->import(ZipFixture::zip(['SerieA2099.csv' => self::staggered(2099, 1)]), 2099);
		$this->import(ZipFixture::zip(['SerieA2098.csv' => self::staggered(2098, 12)]), 2098);
		self::assertFalse($this->state(2098)->isIncomplete(), 'the neighbour is a complete year');

		$state = $this->import(ZipFixture::zip(['SerieA2099.csv' => self::staggered(2099, 2)]), 2099);

		self::assertNull($state->getLastError());
		self::assertFalse($state->isIncomplete());
		self::assertSame('2099-02', $state->getFechaCorte(), 'the republish replaced the stored year');
		self::assertSame(10, $this->snapshot(2099)['rows'], '5 establishments × 2 months');
	}

	/** #24: a real gap early in a year is still named, against the neighbour's same months. */
	public function testARealGapEarlyInAYearIsStillNamed(): void {
		$this->import(ZipFixture::zip(['SerieA2098.csv' => self::staggered(2098, 12)]), 2098);

		$state = $this->import(ZipFixture::zip(['SerieA2099.csv' => self::staggered(2099, 2, early: 3)]), 2099);

		self::assertTrue($state->isIncomplete());
		self::assertStringContainsString('Servicio de salud 91: informan 3 establecimientos, frente a 5 en 2098.', (string)$state->getDetail());
	}

	/**
	 * A neighbour profiled before per-month counts holds each servicio's total
	 * only: a whole year is still judged against it, an early year is not.
	 */
	public function testANeighbourProfiledWithTotalsOnly(): void {
		$this->loadComplete2098();
		$this->db()->executeStatement('UPDATE *PREFIX*estadistica_ingest SET profile = ? WHERE anio = ?', ['{"91":10,"92":10}', 2098]);
		$establishments = [...ZipFixture::establishments(2), ...ZipFixture::establishments(10, 900011)];
		$servicioOf = array_combine($establishments, [...array_fill(0, 2, '91'), ...array_fill(0, 10, '92')]);

		$whole = $this->import(ZipFixture::zip(['SerieA2097.csv' => ZipFixture::member(2097, $establishments, months: 12, servicioOf: $servicioOf)]), 2097);
		$early = $this->import(ZipFixture::zip(['SerieA2099.csv' => ZipFixture::member(2099, $establishments, servicioOf: $servicioOf)]), 2099);

		self::assertStringContainsString('Servicio de salud 91: informan 2 establecimientos, frente a 10 en 2098.', (string)$whole->getDetail());
		self::assertNull($early->getLastError());
		self::assertFalse($early->isIncomplete());
	}

	/** #74 and a4: the fetch that fails halfway through the member. */
	public function testATransferCutMidMemberLeavesTheLastGoodLoad(): void {
		$before = $this->loadComplete2098();
		$range = new LocalRange(ZipFixture::zip(['SerieA2098.csv' => ZipFixture::member(2098, ZipFixture::establishments(20), months: 12)]));
		$halfway = new class($range) implements RangeReader {
			public function __construct(
				private RangeReader $inner,
			) {
			}

			public function size(): int {
				return $this->inner->size();
			}

			public function read(int $offset, int $length): string {
				return $this->inner->read($offset, $length);
			}

			public function stream(int $offset, int $length) {
				$cut = fopen('php://memory', 'w+b');
				fwrite($cut, $this->inner->read($offset, intdiv($length, 2)));
				rewind($cut);

				return $cut;
			}
		};

		$state = Server::get(RemImporter::class)->import($halfway, 2098, 'A', IngestState::ORIGIN_DEIS);

		self::assertSame($before, $this->snapshot(2098));
		self::assertStringContainsString('llegó cortado', (string)$state->getLastError());
		self::assertSame(IngestState::ORIGIN_FILE, $this->state(2098)->getOrigin(), 'the kept load still says where it came from');
	}

	/** #74: one (año, serie) failing does not stop another. */
	public function testOneYearFailingLeavesAnotherLoaded(): void {
		$failed = $this->import(ZipFixture::zip(['SerieA2097.csv' => ZipFixture::GARBAGE]), 2097);
		$loaded = $this->import(ZipFixture::zip(['SerieA2098.csv' => ZipFixture::member(2098, ZipFixture::establishments(3))]), 2098);

		self::assertNotNull($failed->getLastError());
		self::assertSame(0, $this->snapshot(2097)['rows']);
		self::assertNull($loaded->getLastError());
		self::assertSame(12, $this->snapshot(2098)['rows']);
	}

	/** #74: a header with nothing under it is a failure, never an empty year. */
	public function testAHeaderOnlyMemberIsAFailureNotAnEmptyYear(): void {
		$before = $this->loadComplete2098();

		$state = $this->import(ZipFixture::zip(['SerieA2098.csv' => ZipFixture::header()]), 2098);

		self::assertSame($before, $this->snapshot(2098));
		self::assertStringContainsString('no trae filas de datos', (string)$state->getLastError());
	}

	/**
	 * The Window decision: a year the window let go leaves with its state, in
	 * one transaction, and no other year is touched.
	 */
	public function testForgettingAYearDropsItsRowsAndItsStateAndNothingElse(): void {
		$this->import(ZipFixture::zip(['SerieA2097.csv' => ZipFixture::member(2097, ZipFixture::establishments(2))]), 2097);
		$this->import(ZipFixture::zip(['SerieP2097.csv' => ZipFixture::member(2097, ZipFixture::establishments(2), ['P1206010'], 1)]), 2097, 'P');
		self::assertSame(8, $this->snapshot(2097)['rows'], 'the year to forget was loaded');
		$kept = $this->loadComplete2098();

		Server::get(RemImporter::class)->forget(2097);

		self::assertSame(0, $this->snapshot(2097)['rows']);
		self::assertSame(0, $this->snapshot(2097, 'P')['rows']);
		self::assertNull($this->state(2097)->getId(), 'no state row still says 2097 Serie A is loaded');
		self::assertNull($this->state(2097, 'P')->getId(), 'nor Serie P');
		self::assertSame(0, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_dictionary WHERE anio = ?', [2097])->fetchOne(), 'nor its dictionary rows');
		self::assertSame($kept, $this->snapshot(2098), 'another year is untouched');
		self::assertSame($kept['rows'], $this->state(2098)->getRowCount());
	}

	/** A drop's series are queued in one upsert: over a row that exists and one that does not. */
	public function testSeveralSeriesAreQueuedInOneUpsert(): void {
		$states = Server::get(IngestStateMapper::class);
		$states->markPending(2099, 'A');
		$loaded = $this->state(2099);
		$loaded->setPending(false);
		$states->save($loaded);

		$states->markPending(2099, 'A', 'P');

		self::assertTrue($this->state(2099)->getPending(), 'the existing row is queued again');
		self::assertTrue($this->state(2099, 'P')->getPending(), 'the new row is created queued');
	}

	/**
	 * a3, the drop half: a zip in the admin's Files, picked by path, lands in
	 * IAppData, and the job loads it with the importer the job always calls,
	 * one serie per run, newest year first, then lets the drop go.
	 */
	public function testTheJobLoadsADroppedZipOneSeriePerRunThenLetsItGo(): void {
		$year = $this->dropYear();
		$this->putInFiles(self::UID, self::DROPPED, ZipFixture::zip([
			"SERIE_REM_$year/SerieA$year.csv" => ZipFixture::member($year, ZipFixture::establishments(3)),
			"SERIE_REM_$year/SerieBS$year.csv" => 'never read',
			"SERIE_REM_$year/SerieP$year.csv" => ZipFixture::member($year, ZipFixture::establishments(2), ['P1206010'], 1),
		]));

		self::assertSame(['anio' => $year, 'series' => ['A', 'P']], $this->dropsFor(self::UID)->accept('/' . self::DROPPED));
		self::assertTrue(Server::get(IAppDataFactory::class)->get('estadistica')->getFolder('drops')->fileExists("$year.zip"));
		self::assertTrue($this->state($year, 'A')->getPending());
		self::assertTrue($this->state($year, 'P')->getPending());

		$job = Server::get(RemJob::class);
		self::assertTrue($job->isTimeSensitive(), 'decided at the class\'s creation: Nextcloud ratchets it');
		self::assertSame(3600, $job->getInterval());
		$run = new ReflectionMethod($job, 'run');

		$run->invoke($job, null);
		self::assertSame(12, $this->state($year, 'A')->getRowCount());
		self::assertTrue($this->state($year, 'P')->getPending(), 'one serie per run');
		self::assertTrue(Server::get(DroppedFiles::class)->localCopyOf($year) !== null, 'the drop stays while a serie of it waits');

		$run->invoke($job, null);
		self::assertSame(2, $this->state($year, 'P')->getRowCount());
		self::assertSame(IngestState::ORIGIN_FILE, $this->state($year, 'P')->getOrigin());
		self::assertNull(Server::get(DroppedFiles::class)->localCopyOf($year), 'the drop is let go once both series are loaded');
	}

	/**
	 * #214: labels stored by the last release, without the number of A09's index
	 * rows, are read again once by the job after the upgrade's step. The member
	 * is DEIS's own diccionario, unchanged.
	 */
	public function testAnUpgradeReadsAStoredDiccionarioAgainOnce(): void {
		if ((int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_dictionary')->fetchOne() > 0) {
			self::markTestSkipped('the step would queue this instance\'s own diccionarios; run the integration suite on a throwaway instance');
		}
		$zip = ZipFixture::zip([
			'SerieA2097.csv' => ZipFixture::member(2097, ZipFixture::establishments(2)),
			'Diccionarios/DICCIONARIO CODIGOS SA_27_V1.0.xlsm' => (string)file_get_contents(__DIR__ . '/../fixtures/dicc27/DICCIONARIO CODIGOS SA_27_V1.0.xlsm'),
		]);
		$this->import($zip, 2097);
		$this->db()->executeStatement("UPDATE *PREFIX*estadistica_code SET prestacion = regexp_replace(prestacion, ' › [0-9]+$', '') WHERE anio = 2097");
		$appData = Server::get(IAppDataFactory::class)->get('estadistica');
		try {
			$drops = $appData->getFolder('drops');
		} catch (NotFoundException) {
			$drops = $appData->newFolder('drops');
		}
		$drops->newFile('2097.zip', (string)file_get_contents($zip));
		$this->provision(DeisRepository::KEY_ETAGS, '{"2097":"\"kept\""}');
		// The second run finds nothing queued, and no daily check is due: no network.
		$this->provision(DeisRepository::KEY_CHECKED_AT, (string)time());
		$judged = static fn (): bool => Server::get(Catalog::class)->judged(2097, 'A', DictionaryParser::member(ZipDirectory::read(new LocalRange($zip)), 'A'));
		$names = static fn (): array => array_column(Server::get(Catalog::class)->labels(2097, 'A', ['09611010', '09611012']), 'prestacion');
		self::assertStringEndsNotWith('› 0', $names()[0], 'the last release\'s label');

		$this->runStep('000019Date20261222230000');
		$this->appConfig()->clearCache(true);

		self::assertTrue($this->state(2097)->getPending());
		self::assertFalse($judged(), 'the daily check queues it again if this attempt cannot read it');
		self::assertFalse($this->appConfig()->hasKey(Application::APP_ID, DeisRepository::KEY_ETAGS), 'so it reads that year\'s zip again');

		$run = new ReflectionMethod(RemJob::class, 'run');
		$run->invoke(Server::get(RemJob::class), null);

		self::assertStringEndsWith('› 0', $names()[0]);
		self::assertStringEndsWith('› 2', $names()[1]);
		self::assertTrue($judged());

		$attempt = $this->state(2097)->getLastAttempt();
		$this->db()->executeStatement('UPDATE *PREFIX*estadistica_ingest SET last_attempt = ? WHERE anio = 2097', [$attempt - 1]);
		$run->invoke(Server::get(RemJob::class), null);

		self::assertSame($attempt - 1, $this->state(2097)->getLastAttempt(), 'a second run reads nothing');
		self::assertFalse($this->state(2097)->getPending());
	}

	public function testADropThatIsNotAZipIsRefusedAndQueuesNothing(): void {
		$year = $this->dropYear();
		$this->putInFiles(self::UID, self::DROPPED, ZipFixture::file('esto no es un zip'));

		try {
			$this->dropsFor(self::UID)->accept('/' . self::DROPPED);
			self::fail('a text file was accepted as a zip');
		} catch (RefusedException $e) {
			self::assertStringContainsString('no es un ZIP', $e->getMessage());
		}
		self::assertFalse(Server::get(IngestStateMapper::class)->hasPending($year));
	}

	public function testADropOutsideTheWindowIsRefusedAndQueuesNothing(): void {
		$this->putInFiles(self::UID, self::DROPPED, ZipFixture::zip(['SerieA2099.csv' => ZipFixture::member(2099, ZipFixture::establishments(2))]));

		try {
			$this->dropsFor(self::UID)->accept('/' . self::DROPPED);
			self::fail('a year outside the window was accepted');
		} catch (RefusedException $e) {
			self::assertStringContainsString('fuera de los años que guarda esta instalación', $e->getMessage());
		}
		self::assertFalse(Server::get(IngestStateMapper::class)->hasPending(2099));
		self::assertNull(Server::get(DroppedFiles::class)->localCopyOf(2099));
	}
}
