<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\BackgroundJob\RemJob;
use OCA\Estadistica\BackgroundJob\ResumenJob;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Controller\AdminController;
use OCA\Estadistica\Controller\ApiController;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Domain\Establishment;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Form\FormCheck;
use OCA\Estadistica\Form\HandLoad;
use OCA\Estadistica\Goals\Configuracion;
use OCA\Estadistica\Goals\GoalEvaluator;
use OCA\Estadistica\Goals\Goals;
use OCA\Estadistica\Goals\Resumen;
use OCA\Estadistica\Goals\ResumenStore;
use OCA\Estadistica\Migration\EnsureSeedData;
use OCA\Estadistica\Migration\Version000013Date20261109120000;
use OCA\Estadistica\Piv\PivImporter;
use OCA\Estadistica\Piv\Population;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Register\RegisterParser;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\TeamFolder;
use OCA\Estadistica\Service\YearWindow;
use OCA\Estadistica\Tests\Unit\Piv\PivFixture;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\Migration\IOutput;
use OCP\Server;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ZipArchive;

/**
 * The Metas Sanitarias against the instance's real PostgreSQL (acceptance a9–a13).
 * The figures are loaded the way the job loads them (RemImporter), FONASA's the
 * way the door loads them (PivImporter), and every expected number is summed by
 * hand from the rows below. The clock is set on 15 December 2099, so 2099 is the
 * meta year with its twelve months, and nothing here meets a real year.
 *
 * The metas of 2099 (this test's seed): Meta I and II on the 2026 routes,
 * Meta T, II's numerador over whole age bands, Meta C whose denominator only
 * a commitment gives, and Meta VIII, manual.
 *
 * Serie A, Meta I (col08–col11; a blank cell is not written):
 *
 *     estab   año-mes  código     cells            counts in
 *     900001  2098-10  02010321   08=6  09=4       denominador +10
 *     900001  2098-12  03500331   08=1             denominador −1
 *     900001  2099-01  02010420   08=2  09=1       numerador +3
 *     900001  2099-01  03500366   10=1             numerador +1
 *     900001  2099-02  02010321   10=5             denominador +5
 *     900001  2099-02  03500334   11=2             denominador −2
 *     900001  2099-03  02010420   11=3             numerador +3
 *     900001  2099-10  02010321   08=100           past September: never; 900001's last month
 *     900001  2099-11  02010420   (every cell blank) no written number: not a reported month
 *     900002  2098-11  02010321   08=20            the country's denominador
 *     900002  2099-01  02010420   08=10            the country's numerador
 *     900003  2099-12  02010420   08=1             the country's; sets the corte at December
 *
 * Serie P, Metas II and T (col01 + col02): 900001 in June P1206010 30 + 2
 * and P1206020 8 = 40, in December P1206010 45; 900002 in June P1206010 300.
 *
 * Earlier years, for the Resumen's histórico (docs/adr/0009), all 900001's:
 *
 *     año-mes  código     cells   counts in, under the 2099 metas moved onto that year
 *     2096-05  02010420   08=2    Meta C 2096
 *     2097-11  02010321   08=4    Meta I 2098's denominador (2097-10 to 2098-09)
 *     2098-02  02010420   08=5    Meta I and Meta C 2098's numerador
 *     2098-03  02010321   08=6    Meta I 2098's denominador
 *     2098-12  P1206010   01=35   Meta II and T 2098's December corte
 *
 * Each serie's diccionario labels the routes' códigos in 2096, 2098 and 2099;
 * 2098's writes Serie A's labels in capitals, without accents and in the
 * plural. 2097 has none, so it borrows 2098's.
 *
 * FONASA: Meta II's mujeres 25–64 cut the 20–29 and 60–69 bands, so the PIV
 * gives it no figure (docs/adr/0007, amendment). Meta T's mujeres 20–69 are
 * whole bands: 900001 has 100 in 20–29, 50 in each of 30–39, 40–49 and
 * 50–59, and 100 in 60–69 = 350, and 999 hombres who never count; 900002 has
 * 1,000 mujeres 30–39. The country: 1,350.
 *
 * 900001 and 900002 are CESFAM, 900003 a PSR: the peers «of the same tipo»
 * are 900001 and 900002. The register is one whole table, so the tests skip
 * on an instance that holds one (EnrichmentTest's reasoning).
 */
class GoalsTest extends IntegrationTestCase {
	private const YEARS = [2096, 2097, 2098, 2099, 2100];

	private const CESFAM = 'Centro de Salud Familiar (CESFAM)';

	private const DROPPED = 'estadistica-metas-test.json';

	/** DEIS's own blank 2027 forms, unchanged (SHA256SUMS). */
	private const FORMS = __DIR__ . '/../fixtures/deis-2027';

	/** DEIS's own 2027 diccionarios, unchanged (SHA256SUMS). */
	private const DICCIONARIOS = __DIR__ . '/../fixtures/dicc27';

	/** Serie A's diccionario: each route código's prestación. */
	private const LABELS_A = [
		'02010420' => 'Evaluación de recuperación',
		'03500366' => 'Reevaluación normal',
		'02010321' => 'Evaluación inicial con rezago',
		'03500331' => 'Traslado a otro centro',
		'03500334' => 'Egreso por fallecimiento',
	];

	/** LABELS_A as 2098's diccionario writes them: capitals, no accents, plurals. */
	private const FOLDED_A = [
		'02010420' => 'EVALUACIONES DE RECUPERACION',
		'03500366' => 'REEVALUACIONES NORMALES',
		'02010321' => 'EVALUACIONES INICIALES CON REZAGO',
		'03500331' => 'TRASLADOS A OTROS CENTROS',
		'03500334' => 'EGRESOS POR FALLECIMIENTO',
	];

	/** Serie P's diccionario: P12's age bands. */
	private const LABELS_P = [
		'P1206010' => 'De 25 a 29 años', 'P1206020' => 'De 30 a 34 años', 'P1206030' => 'De 35 a 39 años', 'P1206040' => 'De 40 a 44 años',
		'P1206050' => 'De 45 a 49 años', 'P1206060' => 'De 50 a 54 años', 'P1206070' => 'De 55 a 59 años', 'P1206080' => 'De 60 a 64 años',
	];

	/** The planilla folder, in admin's Files (docs/adr/0010). */
	private const PLANILLAS = 'estadistica-planillas-goals-test';

	/** When the planillas below are saved: 1 December 2099, 12:00 UTC. */
	private const SAVED = 4099809600;

	private bool $ownsRegister = false;

	private ?Folder $planillas = null;

	private ?int $droppedYear = null;

	private ITimeFactory $clock;

	/** @var list<int> years whose rows, metas and commitments this test removes */
	private array $years = self::YEARS;

	protected function setUp(): void {
		parent::setUp();
		if ((int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_establishment')->fetchOne() > 0) {
			self::markTestSkipped('this instance already holds a Base de Establecimientos; run the integration suite on a throwaway instance');
		}
		$this->ownsRegister = true;
		$this->clock = $this->clockAt(gmmktime(12, 0, 0, 12, 15, 2099));
		Server::get(IJobList::class)->remove(ResumenJob::class);

		Server::get(Register::class)->replace(RegisterParser::parse(XlsxReader::open(XlsxFixture::register([
			XlsxFixture::establishment(900001),
			XlsxFixture::establishment(900002, ['servicio_codigo' => '92', 'servicio' => 'Servicio de Salud Dos']),
			XlsxFixture::establishment(900003, ['tipo' => 'Posta de Salud Rural (PSR)']),
		])))['rows'], IngestState::ORIGIN_DEIS, 2098);

		// The loads store the configured establishment's rows alone.
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');
		foreach (self::loads() as [$year, $serie, $rows, $labels]) {
			$this->load($year, $serie, $rows, $labels);
		}

		$this->goals()->store(self::seed());
	}

	protected function tearDown(): void {
		$this->appConfig()->deleteKey(Application::APP_ID, RemImporter::KEY_ESTAB);
		foreach ($this->years as $year) {
			foreach (['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_hoja', 'estadistica_dictionary', 'estadistica_goal', 'estadistica_commitment'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = ?", [$year]);
			}
		}
		if ($this->droppedYear !== null) {
			$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal WHERE anio = ?', [$this->droppedYear]);
			// A year the app ships metas for gets them back (2027's).
			Server::get(EnsureSeedData::class)->run($this->createStub(IOutput::class));
		}
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_commitment WHERE estab BETWEEN ? AND ?', [900001, 900099]);
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_piv WHERE estab BETWEEN ? AND ?', [900001, 900099]);
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_resumen WHERE estab BETWEEN ? AND ?', [900001, 900099]);
		if ($this->planillas !== null) {
			$this->planillas->delete();
			$this->appConfig()->deleteKey(Application::APP_ID, Planillas::KEY_OWNER);
			$this->appConfig()->deleteKey(Application::APP_ID, Planillas::KEY_FOLDER);
			// No folder: the scan forgets every planilla it read.
			$this->scan();
		}
		Server::get(IJobList::class)->remove(ResumenJob::class);
		if ($this->ownsRegister) {
			$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_establishment');
			Server::get(IAppConfig::class)->deleteKey('estadistica', Register::KEY);
			try {
				Server::get(IRootFolder::class)->getUserFolder('admin')->get(self::DROPPED)->delete();
			} catch (NotFoundException) {
				// Only the door's test puts a file in Files.
			}
		}
		ZipFixture::cleanup();
		XlsxFixture::cleanup();
		parent::tearDown();
	}

	/** @return ?array<string, mixed> the metas the app ships for $anio, as the file writes them; null when it ships none */
	private static function shipped(int $anio): ?array {
		$file = dirname(__DIR__, 2) . "/seeds/metas-$anio.json";

		return is_file($file) ? json_decode((string)file_get_contents($file), true, 64, JSON_THROW_ON_ERROR) : null;
	}

	/** @return array<string, mixed> 2099's metas: I and II on the 2026 routes, T over whole bands, C counted only against a commitment, VIII manual */
	private static function seed(int $anio = 2099): array {
		$columns = ['col08', 'col09', 'col10', 'col11'];
		$previous = $anio - 1;
		$p12 = ['fuente' => 'rem-p', 'periodo' => ['desde' => "$anio-01", 'hasta' => "$anio-12"], 'sumar' => [['codigos' => ['P1206010', 'P1206020', 'P1206030', 'P1206040', 'P1206050', 'P1206060', 'P1206070', 'P1206080'], 'columnas' => ['col01', 'col02']]]];

		return [
			'anio' => $anio,
			'version' => 1,
			'nombre' => "Metas de prueba $anio",
			'referencia' => 'GoalsTest',
			'diccionarios' => ['rem-a' => 'SA_99_V1.0', 'rem-p' => 'SP_99_V1.0'],
			'indicadores' => [
				[
					'codigo' => 'I', 'nombre' => 'DSM', 'indicador' => 'Recuperación del DSM', 'meta_nacional' => 90, 'peso' => 25,
					'numerador' => ['fuente' => 'rem-a', 'periodo' => ['desde' => "$anio-01", 'hasta' => "$anio-12"], 'sumar' => [['codigos' => ['02010420', '03500366'], 'columnas' => $columns]]],
					'denominador' => [
						'fuente' => 'rem-a', 'periodo' => ['desde' => "$previous-10", 'hasta' => "$anio-09"],
						'sumar' => [['codigos' => ['02010321'], 'columnas' => $columns]],
						'restar' => [['codigos' => ['03500331', '03500334'], 'columnas' => $columns]],
					],
				],
				[
					'codigo' => 'II', 'nombre' => 'PAP', 'indicador' => 'Tamizaje vigente', 'meta_nacional' => 80, 'peso' => 25,
					'numerador' => $p12,
					'denominador' => ['poblacion' => [['desde' => 25, 'hasta' => 64, 'sexo' => 'mujeres']]],
				],
				[
					'codigo' => 'T', 'nombre' => 'Tramos enteros', 'indicador' => 'Contra las mujeres de 20 a 69 años', 'meta_nacional' => 80, 'peso' => 25,
					'numerador' => $p12,
					'denominador' => ['poblacion' => [['desde' => 20, 'hasta' => 69, 'sexo' => 'mujeres']]],
				],
				[
					'codigo' => 'C', 'nombre' => 'Comprometida', 'indicador' => 'Contra lo comprometido', 'meta_nacional' => 50, 'peso' => 25,
					'numerador' => ['fuente' => 'rem-a', 'periodo' => ['desde' => "$anio-01", 'hasta' => "$anio-12"], 'sumar' => [['codigos' => ['02010420'], 'columnas' => ['col08']]]],
					'denominador' => ['comprometido' => true],
				],
				['codigo' => 'VIII', 'nombre' => 'Participación', 'indicador' => 'Plan de participación', 'meta_nacional' => 100, 'peso' => 25, 'manual' => true],
			],
		];
	}

	/**
	 * Each year and serie the setUp loads: its rows, and its diccionario's
	 * labels (null for none).
	 *
	 * @return list<array{0: int, 1: string, 2: string, 3: ?array<string, string>}>
	 */
	private static function loads(): array {
		$a = self::LABELS_A;
		$p = self::LABELS_P;

		return [
			[2096, 'A', ZipFixture::row(2096, 5, '900001', '02010420', [8 => '2']), $a],
			[2097, 'A', ZipFixture::row(2097, 11, '900001', '02010321', [8 => '4']), null],
			[2098, 'A', ZipFixture::row(2098, 2, '900001', '02010420', [8 => '5'])
				. ZipFixture::row(2098, 3, '900001', '02010321', [8 => '6'])
				. ZipFixture::row(2098, 10, '900001', '02010321', [8 => '6', 9 => '4'])
				. ZipFixture::row(2098, 11, '900002', '02010321', [8 => '20'])
				. ZipFixture::row(2098, 12, '900001', '03500331', [8 => '1']), self::FOLDED_A],
			[2098, 'P', ZipFixture::row(2098, 12, '900001', 'P1206010', [1 => '35']), $p],
			[2099, 'A', ZipFixture::row(2099, 1, '900001', '02010420', [8 => '2', 9 => '1'])
				. ZipFixture::row(2099, 1, '900001', '03500366', [10 => '1'])
				. ZipFixture::row(2099, 1, '900002', '02010420', [8 => '10'])
				. ZipFixture::row(2099, 2, '900001', '02010321', [10 => '5'])
				. ZipFixture::row(2099, 2, '900001', '03500334', [11 => '2'])
				. ZipFixture::row(2099, 3, '900001', '02010420', [11 => '3'])
				. ZipFixture::row(2099, 10, '900001', '02010321', [8 => '100'])
				. ZipFixture::row(2099, 11, '900001', '02010420')
				. ZipFixture::row(2099, 12, '900003', '02010420', [8 => '1']), $a],
			[2099, 'P', ZipFixture::row(2099, 6, '900001', 'P1206010', [1 => '30', 2 => '2'])
				. ZipFixture::row(2099, 6, '900001', 'P1206020', [1 => '8'])
				. ZipFixture::row(2099, 6, '900002', 'P1206010', [1 => '300'])
				. ZipFixture::row(2099, 12, '900001', 'P1206010', [1 => '45']), $p],
		];
	}

	/**
	 * One year and serie through the importer the job uses, with a
	 * DICCIONARIO CODIGOS in DEIS's layout (hoja()) when $labels names the
	 * prestación of each código.
	 *
	 * @param ?array<string, string> $labels código → prestación
	 */
	private function load(int $year, string $serie, string $rows, ?array $labels): void {
		$members = ["Serie{$serie}{$year}.csv" => ZipFixture::header() . $rows];
		if ($labels !== null) {
			$members["Diccionarios/DICCIONARIO CODIGOS S{$serie}_99_V1.0.xlsm"] = (string)file_get_contents(XlsxFixture::workbook(self::hoja($serie, $labels)));
		}
		$state = Server::get(RemImporter::class)->import(new LocalRange(ZipFixture::zip($members)), $year, $serie, IngestState::ORIGIN_FILE);
		self::assertGreaterThan(0, $state->getRowCount(), "the $year $serie fixture loads");
	}

	/**
	 * A diccionario's one hoja in DEIS's layout: one sección, the column
	 * headers above the COLnn markers (Serie A col08–col11, Serie P
	 * col01–col02), and a row per código of $labels with its prestación.
	 *
	 * @param array<string, string> $labels código → prestación
	 * @return array<string, array<int, array<string, string>>> hoja → rows
	 */
	private static function hoja(string $serie, array $labels): array {
		$columns = $serie === 'A'
			? ['C' => ['COL08', 'Niños de 12 a 17 meses'], 'D' => ['COL09', 'Niñas de 12 a 17 meses'], 'E' => ['COL10', 'Niños de 18 a 23 meses'], 'F' => ['COL11', 'Niñas de 18 a 23 meses']]
			: ['C' => ['COL01', 'Mujeres'], 'D' => ['COL02', 'Personas trans masculinas']];
		$sheet = [
			6 => ['B' => "REM-{$serie}12. HOJA DE PRUEBA"],
			8 => ['B' => 'SECCIÓN A: SECCIÓN DE PRUEBA'],
			9 => ['B' => 'PRESTACIÓN', ...array_map(static fn (array $column): string => $column[1], $columns)],
		];
		foreach (array_keys($labels) as $i => $codigo) {
			$sheet[10 + $i] = ['A' => $codigo, 'B' => $labels[$codigo], ...array_map(static fn (array $column): string => $column[0], $columns)];
		}

		return ["{$serie}12" => $sheet];
	}

	/**
	 * 900001's planilla of $mes 2099, Serie A, saved in the planilla folder as
	 * $name at $mtime: DEIS's form drawn from 2099's diccionario, whose name
	 * says «V1.0».
	 *
	 * @param array<string, array<int, int>> $figures código → column → value; every other cell is blank
	 * @param array<string, int|string> $nombre NOMBRE's cells to change
	 */
	private function planilla(string $name, string $mes, array $figures, int $mtime, array $nombre = []): File {
		$file = $this->planillaFolder()->newFile($name);
		$file->putContent((string)file_get_contents(XlsxFixture::form('A', self::hoja('A', self::LABELS_A), $figures, ['B6' => $mes, 'B7' => 2099, 'A9' => 'Versión 1.0', ...$nombre])));
		$file->touch($mtime);

		return $file;
	}

	/** This test's planilla folder, made and chosen on first use. */
	private function planillaFolder(): Folder {
		if ($this->planillas === null) {
			$this->planillas = Server::get(IRootFolder::class)->getUserFolder('admin')->newFolder(self::PLANILLAS);
			$this->planillasFor('admin')->choose('/' . self::PLANILLAS);
		}

		return $this->planillas;
	}

	/** The planilla folder read the way the job reads it. */
	private function scan(): void {
		$this->planillasFor('admin')->scan();
	}

	private function window(?ITimeFactory $clock = null): YearWindow {
		return new YearWindow(Server::get(IAppConfig::class), $clock ?? $this->clock);
	}

	/** The PIV's writer on this test's clock, queueing its rebuilds in $jobs. */
	private function piv(?IJobList $jobs = null): PivImporter {
		return new PivImporter($this->db(), Server::get(EstablishmentConfig::class), $this->window(), $this->clock, $jobs ?? Server::get(IJobList::class));
	}

	private function goals(?ITimeFactory $clock = null): Goals {
		return new Goals($this->db(), Server::get(EstablishmentConfig::class), $this->window($clock), $clock ?? $this->clock, Server::get(IJobList::class));
	}

	private function evaluator(?ITimeFactory $clock = null): GoalEvaluator {
		return new GoalEvaluator(
			$this->goals($clock),
			Server::get(QueryExecutor::class),
			Server::get(Population::class),
			Server::get(Sources::class),
			$clock ?? $this->clock,
		);
	}

	/** «Configuración», on this test's clock. */
	private function configuracion(): Configuracion {
		return new Configuracion($this->goals(), $this->evaluator(), new Resumen($this->goals(), $this->evaluator(), Server::get(Catalog::class), $this->window(), Server::get(Sources::class)), Server::get(EstablishmentConfig::class), $this->window());
	}

	/** The stored Resumen, on this test's clock unless $clock says otherwise. */
	private function resumen(?ITimeFactory $clock = null): ResumenStore {
		$clock ??= $this->clock;

		return new ResumenStore($this->db(), new Resumen($this->goals($clock), $this->evaluator($clock), Server::get(Catalog::class), $this->window($clock), Server::get(Sources::class)), Server::get(EstablishmentConfig::class), $clock, Server::get(LoggerInterface::class));
	}

	/** How many rebuilds wait in the background work. */
	private static function queued(): int {
		return iterator_count(Server::get(IJobList::class)->getJobsIterator(ResumenJob::class, null, 0));
	}

	/** The queued rebuild, run the way ResumenJob runs it, on $clock. */
	private function rebuild(?ITimeFactory $clock = null): void {
		Server::get(IJobList::class)->remove(ResumenJob::class);
		$this->resumen($clock)->rebuild();
	}

	/** @return array<string, array<string, mixed>> 2099's metas for this install's establishment, by codigo */
	private function evaluate(): array {
		return array_column($this->evaluator()->evaluate(2099, Server::get(EstablishmentConfig::class)->get())['indicadores'], null, 'codigo');
	}

	/** FONASA's file, loaded through the importer the door uses. */
	private function fonasa(string $periodo): void {
		Server::get(PivImporter::class)->import(ZipFixture::file(PivFixture::csv([
			PivFixture::row($periodo, 900001, 'A', '20 a 29 años', 'Mujeres', 100),
			PivFixture::row($periodo, 900001, 'B', '30 a 39 años', 'Mujeres', 50),
			PivFixture::row($periodo, 900001, 'A', '40 a 49 años', 'Mujeres', 50),
			PivFixture::row($periodo, 900001, 'A', '50 a 59 años', 'Mujeres', 50),
			PivFixture::row($periodo, 900001, 'A', '60 a 69 años', 'Mujeres', 100),
			PivFixture::row($periodo, 900001, 'A', '30 a 39 años', 'Hombres', 999),
			PivFixture::row($periodo, 900002, 'A', '30 a 39 años', 'Mujeres', 1000),
		])));
	}

	/** @param list<mixed> $commitments */
	private function commit(array $commitments): void {
		$this->commitFor(2099, $commitments);
	}

	/** @param list<mixed> $commitments */
	private function commitFor(int $anio, array $commitments): void {
		$this->goals()->commit($anio, $commitments);
	}

	/** @return array<string, mixed> the card of $codigo, as GET resumen serves it */
	private function card(string $codigo): array {
		return array_column($this->api()->resumen()->getData()['metas'], null, 'codigo')[$codigo];
	}

	/**
	 * a13: Meta I for a closed month is the hand-sum of its Anexo 3 route.
	 * October, 900001's last month: numerador 3 + 1 + 3 = 7; denominador
	 * (10 + 5) − (1 + 2) = 12, October to September, so October's 100 never counts.
	 */
	public function testMetaIIsTheHandSumOfItsRoute(): void {
		$meses = $this->evaluate()['I']['meses'];

		self::assertCount(12, $meses);
		self::assertSame(['2099-10', 7.0, 12.0, 58.33], [$meses[9]['mes'], $meses[9]['numerador'], $meses[9]['denominador'], $meses[9]['porcentaje']]);
		// Month by month: January 4 ÷ (10 − 1) = 44.44 %; February 4 ÷ 12 = 33.33 %; March 7 ÷ 12.
		self::assertSame([[4.0, 9.0, 44.44], [4.0, 12.0, 33.33], [7.0, 12.0, 58.33]], array_map(
			static fn (array $mes): array => [$mes['numerador'], $mes['denominador'], $mes['porcentaje']],
			array_slice($meses, 0, 3),
		));
		// Only 900001's: the published country and peers fields are null (#195).
		self::assertSame([null, null], [$meses[11]['nacional'], $meses[11]['pares']]);
		self::assertSame(-31.67, $meses[9]['brecha_nacional'], '58.33 − 90');
		self::assertNull($meses[9]['brecha_comprometida'], 'nothing committed yet');
	}

	/**
	 * #25, #197: our Serie A ends in October (our November row is blank), so
	 * Meta I has no figure after October, and the fuente's fecha de corte is
	 * ours too, whoever reported later.
	 */
	public function testTheLocalSeriesEndsAtItsOwnLastReportedMonth(): void {
		$answer = $this->evaluator()->evaluate(2099, Server::get(EstablishmentConfig::class)->get());
		$meses = array_column($answer['indicadores'], null, 'codigo')['I']['meses'];

		self::assertSame([null, null, null], [$meses[10]['numerador'], $meses[10]['denominador'], $meses[10]['porcentaje']], 'November is past 900001\'s own last month');
		self::assertSame([null, null], [$meses[11]['numerador'], $meses[11]['porcentaje']]);
		self::assertSame([7.0, 12.0, 58.33], [$meses[9]['numerador'], $meses[9]['denominador'], $meses[9]['porcentaje']], 'October is its own');
		self::assertSame(['rem-a' => '2099-10', 'rem-p' => '2099-12'], $answer['fecha_corte_local']);
		self::assertSame('2099-10', $answer['fuentes'][0]['fecha_corte']);
	}

	/**
	 * #197: an install upgraded from a version that stored the whole country
	 * holds other establishments' rows. The job removes them, and every meta
	 * and consulta answers what it answered before. A planilla's rows are
	 * never removed.
	 */
	public function testTheUpgradeRemovesOtherCentresAndOurFiguresStay(): void {
		$this->fonasa('31-12-2098');
		$this->planilla('enero.xlsm', 'ENERO', ['02010420' => [8 => 6]], self::SAVED);
		$this->scan();
		$this->db()->executeStatement(
			'INSERT INTO *PREFIX*estadistica_rem (serie, anio, mes, estab, codigo, col01, col08) '
			. "VALUES ('A', 2099, 2, 900002, '02010420', NULL, 500), ('A', 2099, 12, 900002, '02010321', NULL, 700), ('P', 2099, 12, 900002, 'P1206010', 900, NULL), ('A', 2098, 12, 900002, '02010420', NULL, 40)",
		);
		$this->db()->executeStatement(
			'INSERT INTO *PREFIX*estadistica_planilla_rem (file_id, serie, anio, mes, estab, codigo, col08) VALUES (-197, ?, 2099, 1, 900002, ?, 9)',
			['A', '02010420'],
		);
		$this->provision(DeisRepository::KEY_CHECKED_AT, (string)time());
		$answers = function (): array {
			$metas = $this->api()->indicadores(2099, '')->getData();

			return [
				array_column($metas['indicadores'], null, 'codigo'),
				$metas['fecha_corte_local'],
				array_map(static fn (array $card): array => self::figures($card), $this->api()->resumen()->getData()['metas']),
				$this->series('rem-a', '2098-01', '2099-12', ['02010420', '02010321'], ['col08']),
			];
		};
		$others = fn (): int => (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_rem WHERE estab <> 900001 AND anio BETWEEN 2096 AND 2099')->fetchOne();
		// The state as the version that stored the whole country left it.
		$this->db()->executeStatement("UPDATE *PREFIX*estadistica_ingest SET row_count = 1000, fecha_corte = '2099-12' WHERE anio = 2099 AND serie = 'A'");
		$this->provision(DeisRepository::KEY_ETAGS, '{"2099":"\\"kept\\""}');
		Server::get(IJobList::class)->remove(ResumenJob::class);
		$before = $answers();
		self::assertGreaterThan(0, $others());

		try {
			(new ReflectionMethod(RemJob::class, 'run'))->invoke(Server::get(RemJob::class), null);

			self::assertSame(0, $others());
			self::assertSame($before, $answers());
			$state = Server::get(IngestStateMapper::class)->findOrNew(2099, 'A');
			$ours = (int)$this->db()->executeQuery("SELECT count(*) FROM *PREFIX*estadistica_rem WHERE anio = 2099 AND serie = 'A'")->fetchOne();
			self::assertSame([$ours, '2099-10', false], [$state->getRowCount(), $state->getFechaCorte(), $state->getPending()], 'what is stored, nothing to read again');
			self::assertNotNull($state->getLastSuccess());
			$this->appConfig()->clearCache(true);
			self::assertTrue($this->appConfig()->hasKey(Application::APP_ID, DeisRepository::KEY_ETAGS));
			self::assertTrue(Server::get(IJobList::class)->has(ResumenJob::class, null), 'the stored Resumen carries the old fecha de corte');
			self::assertSame(1, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_planilla_rem WHERE file_id = -197')->fetchOne(), 'a planilla\'s rows stay');
		} finally {
			$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_planilla_rem WHERE file_id = -197');
		}
	}

	/** docs/adr/0015: a diccionario read again to keep its hojas leaves every meta as it was. */
	public function testTheMetasAreTheSameAfterEachDiccionarioIsReadAgain(): void {
		$answers = fn (): array => [
			$this->api()->indicadores(2099, '')->getData(),
			array_map(static fn (array $card): array => self::figures($card), $this->api()->resumen()->getData()['metas']),
		];
		$before = $answers();

		$this->runStep('000023Date20261231180000');
		foreach (self::loads() as [$year, $serie, $rows, $labels]) {
			$this->load($year, $serie, $rows, $labels);
		}

		self::assertSame($before, $answers());
	}

	/**
	 * a13, a11: Meta T is P12 col01 + col02 over FONASA's mujeres 20–69 for the
	 * corte of 31-12-2098: December 45 ÷ 350 = 12.86 %; June 40 ÷ 350 = 11.43 %.
	 */
	public function testAMetaOverWholeBandsIsItsP12CorteOverTheInscritos(): void {
		$this->fonasa('31-12-2098');

		$t = $this->evaluate()['T'];

		self::assertSame(['comprometida' => false, 'corte' => '2098-12-31', 'factor' => 1.0, 'falta_oficial' => false], $t['poblacion']);
		self::assertSame([null, null], [$t['meses'][4]['numerador'], $t['meses'][4]['porcentaje']], 'before June there is no corte of the year');
		self::assertSame([40.0, 350.0, 11.43], [$t['meses'][5]['numerador'], $t['meses'][5]['denominador'], $t['meses'][5]['porcentaje']]);
		self::assertSame([40.0, 11.43], [$t['meses'][10]['numerador'], $t['meses'][10]['porcentaje']], 'June\'s corte stands until December\'s');
		self::assertSame([45.0, 350.0, 12.86], [$t['meses'][11]['numerador'], $t['meses'][11]['denominador'], $t['meses'][11]['porcentaje']]);
	}

	/**
	 * Every figure is official (docs/adr/0007, amendment): Meta II's mujeres
	 * 25–64 cut two bands, so it has no % until its
	 * denominador comprometido gives it: 45 ÷ 200 = 22.5 %.
	 */
	public function testAMetaWhoseAgesCutABandWaitsForItsOfficialDenominator(): void {
		$this->fonasa('31-12-2098');

		$ii = $this->evaluate()['II'];
		self::assertSame(['comprometida' => false, 'corte' => null, 'factor' => null, 'falta_oficial' => true], $ii['poblacion']);
		self::assertSame([45.0, null, null], [$ii['meses'][11]['numerador'], $ii['meses'][11]['denominador'], $ii['meses'][11]['porcentaje']]);

		$this->commit([['codigo' => 'II', 'denominador' => 200]]);

		$committed = $this->evaluate()['II'];
		self::assertSame(['comprometida' => true, 'corte' => null, 'factor' => null, 'falta_oficial' => false], $committed['poblacion']);
		self::assertSame([200.0, 22.5], [$committed['meses'][11]['denominador'], $committed['meses'][11]['porcentaje']]);
	}

	/**
	 * a11: a year with no corte of its own reads the latest earlier one × 1.03,
	 * unless a committed value is set. 350 × 1.03 = 360.5, so December is
	 * 45 ÷ 360.5 = 12.48 %; committed at 200, it is 22.5 %.
	 */
	public function testAMissingCorteGrowsByThreePercentUnlessADenominatorIsCommitted(): void {
		$this->fonasa('31-12-2097');

		$grown = $this->evaluate()['T'];
		self::assertSame(['comprometida' => false, 'corte' => '2097-12-31', 'factor' => 1.03, 'falta_oficial' => false], $grown['poblacion']);
		self::assertSame([360.5, 12.48], [$grown['meses'][11]['denominador'], $grown['meses'][11]['porcentaje']]);

		$this->commit([['codigo' => 'T', 'denominador' => 200]]);

		$committed = $this->evaluate()['T'];
		self::assertSame([200.0, true], [$committed['denominador_comprometido'], $committed['poblacion']['comprometida']]);
		self::assertSame([200.0, 22.5], [$committed['meses'][11]['denominador'], $committed['meses'][11]['porcentaje']]);
	}

	/**
	 * a12: the gaps are to the meta comprometida and to the meta nacional;
	 * Meta VIII is its typed cumplimiento.
	 */
	public function testTheCommitmentsAndWhatIsNationallyComputable(): void {
		$this->commit([
			['codigo' => 'I', 'meta' => 60],
			['codigo' => 'C', 'meta' => 30, 'denominador' => 8],
			['codigo' => 'VIII', 'meta' => 100, 'cumplimiento' => 100],
		]);

		$metas = $this->evaluate();

		self::assertSame([60.0, -1.67], [$metas['I']['meta_comprometida'], $metas['I']['meses'][9]['brecha_comprometida']], '58.33 − 60');
		// Meta C: January 900001 col08 = 2, over the 8 committed = 25 %.
		self::assertSame([2.0, 8.0, 25.0, -5.0], [
			$metas['C']['meses'][0]['numerador'], $metas['C']['meses'][0]['denominador'], $metas['C']['meses'][0]['porcentaje'],
			$metas['C']['meses'][0]['brecha_comprometida'],
		]);
		self::assertSame([true, 100.0, [], null], [$metas['VIII']['manual'], $metas['VIII']['cumplimiento'], $metas['VIII']['meses'], $metas['VIII']['poblacion']]);

		// With no FONASA corte, Meta T has no denominator: no %.
		self::assertNull($metas['T']['meses'][11]['porcentaje']);
		self::assertSame([null, false], [$metas['T']['poblacion']['corte'], $metas['T']['poblacion']['falta_oficial']]);
	}

	/**
	 * #195, suite ADR-0009: neither the metas nor the Resumen answers another
	 * establishment's figures, and the published peers fields are null.
	 */
	public function testTheMetasAndTheResumenRefuseAnotherEstablishment(): void {
		$own = $this->api()->indicadores(2099, 'servicio', '900001');
		self::assertSame([Http::STATUS_OK, null, null], [$own->getStatus(), $own->getData()['pares'], $own->getData()['aviso']]);

		foreach ([$this->api()->indicadores(2099, 'servicio', '900002'), $this->api()->resumen('900002')] as $response) {
			self::assertSame(
				[Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'Solo se muestran las cifras de tu establecimiento: no puedes pedir las de otro.']],
				[$response->getStatus(), $response->getData()],
			);
		}
	}

	/** Without an establishment there are no figures and nothing to commit. */
	public function testAnInstallWithNoEstablishment(): void {
		$metas = array_column($this->evaluator()->evaluate(2099, Establishment::none())['indicadores'], null, 'codigo');

		self::assertSame([null, null, null], [$metas['I']['meses'][11]['numerador'], $metas['I']['meses'][11]['porcentaje'], $metas['I']['meses'][11]['nacional']]);
	}

	/**
	 * docs/adr/0009: each Resumen card is its meta's last month with a figure,
	 * with the N, D and % GET indicadores serves for that month's local series.
	 * Meta I is October, 7 de 12 = 58.33 %: November's row has no written
	 * number, so November has no figure, never 0. It cumple the 50 committed,
	 * though not the nacional 90. Meta T is December, 45 de 350 = 12.86 %,
	 * under its nacional 80. Meta II names its missing denominador. Meta VIII
	 * is its cumplimiento informado, which reaches its nacional 100. Each
	 * card's datos al is 900001's own last month in its meta's serie: October
	 * in REM-A, December in REM-P; a manual meta has none.
	 */
	public function testEachResumenCardIsItsMetasLastMonthWithAFigure(): void {
		$this->fonasa('31-12-2098');
		$this->commit([['codigo' => 'I', 'meta' => 50], ['codigo' => 'VIII', 'cumplimiento' => 100]]);

		$response = $this->api()->resumen();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$resumen = $response->getData();
		self::assertSame([2099, '900001'], [$resumen['anio'], $resumen['establecimiento']], 'the newest metas, for this install\'s establishment');
		$cards = array_column($resumen['metas'], null, 'codigo');
		self::assertSame(['2099-10', 7.0, 12.0, 58.33, true, null], self::figures($cards['I']));
		self::assertSame(['2099-12', 45.0, 350.0, 12.86, false, null], self::figures($cards['T']));
		self::assertSame([null, null, null, null, null, 'falta el denominador oficial de 2099'], self::figures($cards['II']));
		self::assertSame([null, null, null, 100.0, true, null], self::figures($cards['VIII']));
		self::assertSame([null, null, null, null, null, 'falta el denominador oficial de 2099'], self::figures($cards['C']), 'no commitment typed, so no denominador');
		self::assertSame(['I' => '2099-10', 'II' => '2099-12', 'T' => '2099-12', 'C' => '2099-10', 'VIII' => null], array_column($resumen['metas'], 'datos_al', 'codigo'));

		$indicadores = array_column($this->api()->indicadores(null, '')->getData()['indicadores'], null, 'codigo');
		foreach ($resumen['metas'] as $card) {
			$meses = array_column($indicadores[$card['codigo']]['meses'], null, 'mes');
			$figures = static fn (array $mes): array => [$mes['numerador'], $mes['denominador'], $mes['porcentaje']];
			if ($card['mes'] === null) {
				self::assertSame([], array_filter(array_map(static fn (array $mes): ?float => $mes['porcentaje'], $meses)), "Meta {$card['codigo']}: no month of its local series has a %");
				continue;
			}
			self::assertSame($figures($meses[$card['mes']]), $figures($card), "Meta {$card['codigo']}: the card is GET indicadores' local {$card['mes']}");
		}
	}

	/**
	 * docs/adr/0009: the histórico asks the newest metas over each of the
	 * años de las metas, every periodo moved by whole years. Meta I 2098
	 * counts its numerador over 2098 and its denominador from October 2097 to
	 * September 2098: 4 + 6 = 10, so 2098-10's +10 (2099's window) never
	 * counts. January 2098 has no numerador yet, sin informar; February
	 * 5 ÷ 4 = 125 %; from March 5 ÷ 10 = 50 %, its cierre. Meta T is Serie
	 * P, drawn at its cortes: 2098's December 35 ÷ 350 = 10 %, over the
	 * corte of 31-12-2097. 2099 is not over, so it has no cierre yet, and the
	 * card is its October.
	 */
	public function testTheHistoricoMovesEachPeriodoByWholeYears(): void {
		$this->fonasa('31-12-2097');
		$this->fonasa('31-12-2098');

		$cards = array_column($this->api()->resumen()->getData()['metas'], null, 'codigo');

		$i = self::historico($cards['I']);
		self::assertSame([2096, 2097, 2098, 2099], array_keys($i), 'the años de las metas, oldest first, the current year last');
		$i2098 = array_column($i[2098]['meses'], null, 'mes');
		self::assertCount(12, $i2098);
		self::assertSame([[null, 4.0, null], [5.0, 4.0, 125.0], [5.0, 10.0, 50.0], [5.0, 10.0, 50.0]], array_map(
			static fn (string $mes): array => [$i2098[$mes]['numerador'], $i2098[$mes]['denominador'], $i2098[$mes]['porcentaje']],
			['2098-01', '2098-02', '2098-03', '2098-12'],
		));
		self::assertSame([null, 50.0, null], [$i[2098]['estado'], $i[2098]['cierre'], $i[2099]['cierre']]);
		self::assertSame([7.0, 12.0, 58.33], array_values(array_intersect_key(array_column($i[2099]['meses'], null, 'mes')['2099-10'], array_flip(['numerador', 'denominador', 'porcentaje']))), 'the card\'s own October');

		$t = self::historico($cards['T']);
		self::assertSame([['2098-06', null, 350.0, null], ['2098-12', 35.0, 350.0, 10.0]], array_map(
			static fn (array $mes): array => [$mes['mes'], $mes['numerador'], $mes['denominador'], $mes['porcentaje']],
			$t[2098]['meses'],
		));
		self::assertSame(10.0, $t[2098]['cierre']);
		self::assertSame([], self::historico($cards['VIII']), 'a manual meta has no figures to draw');
	}

	/**
	 * docs/adr/0009: a click on any figure shows where it comes from, as the
	 * stored Resumen keeps it. Each month carries its origen and the fecha de
	 * corte of its year's load, the card's own month too. Each year of the
	 * histórico carries the stored ruta, its periodos moved onto that year and
	 * each código × columna labelled by that year's diccionario: 2098's in
	 * capitals. A denominador of
	 * FONASA's inscritos is the piv; one only a commitment gives has no ruta.
	 */
	public function testEachFigureCarriesItsSource(): void {
		$this->rebuild();
		$resumen = $this->api()->resumen()->getData();

		self::assertSame('GoalsTest', $resumen['referencia']);
		$cards = array_column($resumen['metas'], null, 'codigo');
		self::assertSame(['2099-10', 'datos públicos DEIS', '2099-10'], [$cards['I']['mes'], $cards['I']['origen'], $cards['I']['fecha_corte']], 'October comes from the 2099 zip, whose last figure of 900001 is October\'s');
		self::assertSame([null, null], [$cards['VIII']['origen'], $cards['VIII']['fecha_corte']], 'a manual meta has no month');
		$i = self::historico($cards['I']);
		$february = array_column($i[2098]['meses'], null, 'mes')['2098-02'];
		self::assertSame([125.0, 'datos públicos DEIS', '2098-12'], [$february['porcentaje'], $february['origen'], $february['fecha_corte']], 'a 2098 month comes from the 2098 zip');

		$numerador = $i[2099]['ruta']['numerador'];
		self::assertSame(['rem-a', 'REM Serie A', '2099-01', '2099-12', []], [$numerador['fuente'], $numerador['nombre'], $numerador['desde'], $numerador['hasta'], $numerador['restar']], 'named as its fuente');
		$label = static fn (string $codigo, array $columnas): array => QueryExecutor::label(
			Server::get(Catalog::class)->labels(2099, 'A', [$codigo])[$codigo],
			2099,
			array_map(static fn (string $columna): int => (int)substr($columna, 3), $columnas),
		);
		foreach (array_column($this->goals()->get(2099)['indicadores'], 'ruta', 'codigo')['I'] as $part => $stored) {
			$shown = $i[2099]['ruta'][$part];
			self::assertSame([$stored['fuente'], $stored['periodo']['desde'], $stored['periodo']['hasta']], [$shown['fuente'], $shown['desde'], $shown['hasta']], "the $part's fuente and periodo are the stored ruta's");
			foreach (['sumar', 'restar'] as $sign) {
				$labelled = array_map(static fn (array $term): array => array_map(static fn (string $codigo): array => $label($codigo, $term['columnas']), $term['codigos']), $stored[$sign] ?? []);
				self::assertSame($labelled, $shown[$sign], "the $part's $sign is the stored ruta's, labelled by 2099's diccionario");
			}
		}
		$first = $numerador['sumar'][0][0];
		self::assertSame(['A12', 'SECCIÓN A: SECCIÓN DE PRUEBA', 'Evaluación de recuperación', 'Niños de 12 a 17 meses'], [$first['hoja'], $first['seccion'], $first['prestacion'], $first['columnas']['col08']]);
		$moved = $i[2098]['ruta'];
		self::assertSame('EVALUACIONES DE RECUPERACION', $moved['numerador']['sumar'][0][0]['prestacion'], 'by 2098\'s own diccionario');
		self::assertSame(
			['2097-10', '2098-09', ['02010321'], ['03500331', '03500334']],
			[$moved['denominador']['desde'], $moved['denominador']['hasta'], array_column($moved['denominador']['sumar'][0], 'codigo'), array_column($moved['denominador']['restar'][0], 'codigo')],
			'Meta I\'s window, moved onto 2098',
		);

		self::assertSame(['fuente' => 'piv', 'nombre' => 'Población inscrita validada (FONASA)', 'desde' => null, 'hasta' => null, 'sumar' => [], 'restar' => []], self::historico($cards['T'])[2099]['ruta']['denominador']);
		self::assertNull(self::historico($cards['C'])[2099]['ruta']['denominador'], 'only a commitment gives it');
	}

	/**
	 * docs/adr/0009: a year is comparable only when its own diccionario gives
	 * every código × columna of the ruta the current year's label, once case,
	 * accents and plurals are folded. 2098's capitals and plurals compare;
	 * 2097 borrows 2098's labels, so it never does; and Meta I's 2096 would
	 * need October 2095, outside the años de las metas. Relabelling one of
	 * Meta I's códigos in 2098 drops Meta I's 2098, and leaves Meta C's.
	 */
	public function testAYearIsComparableOnlyWithItsOwnDiccionarioAndTheSameLabels(): void {
		$estados = fn (): array => array_map(
			static fn (array $card): array => array_map(static fn (array $year): ?string => $year['estado'], self::historico($card)),
			array_column($this->api()->resumen()->getData()['metas'], null, 'codigo'),
		);
		$none = 'sin datos comparables';

		$before = $estados();
		self::assertSame([2096 => $none, 2097 => $none, 2098 => null, 2099 => null], $before['I']);
		$missing = static fn (int $anio): string => "falta el denominador oficial de $anio";
		self::assertSame([2096 => $missing(2096), 2097 => $none, 2098 => $missing(2098), 2099 => $missing(2099)], $before['C']);
		$i2096 = self::historico(array_column($this->api()->resumen()->getData()['metas'], null, 'codigo')['I'])[2096];
		self::assertSame([[], null], [$i2096['meses'], $i2096['cierre']], 'nothing is shown for a year that does not compare');

		[[$year, $serie, $rows]] = array_values(array_filter(self::loads(), static fn (array $load): bool => $load[0] === 2098 && $load[1] === 'A'));
		$this->load($year, $serie, $rows, ['03500331' => 'Derivación a especialidad'] + self::FOLDED_A);

		$after = $estados();
		self::assertSame($none, $after['I'][2098]);
		self::assertSame($missing(2098), $after['C'][2098], 'Meta C names no relabelled código');
	}

	/**
	 * docs/adr/0009, ADR-0007 amendment: Meta II's ages cut a PIV band, so a
	 * past year shows its figures only where that year's denominador
	 * comprometido is typed, and names the year it is missing.
	 */
	public function testAPastYearOverPeopleWaitsForThatYearsOfficialDenominator(): void {
		$ii = self::historico(array_column($this->api()->resumen()->getData()['metas'], null, 'codigo')['II']);

		self::assertSame(['falta el denominador oficial de 2098', 'falta el denominador oficial de 2099'], [$ii[2098]['estado'], $ii[2099]['estado']]);
		self::assertSame([35.0, null], [$ii[2098]['meses'][1]['numerador'], $ii[2098]['meses'][1]['porcentaje']]);
	}

	/**
	 * #48, CONTEXT.md (Cierre, Sin informar): a Serie P point of the
	 * histórico is that month's own corte. 2098 reported June (21) and no
	 * December: Meta T's June is 21 ÷ 350 = 6 %, its December is sin
	 * informar rather than June's corte again, and the year has no cierre.
	 */
	public function testAPastYearWithoutItsDecemberCorteHasNoCierre(): void {
		$this->fonasa('31-12-2097');
		$this->load(2098, 'P', ZipFixture::row(2098, 6, '900001', 'P1206010', [1 => '21']), self::LABELS_P);

		$t = self::historico(array_column($this->api()->resumen()->getData()['metas'], null, 'codigo')['T'])[2098];

		self::assertSame([['2098-06', 21.0, 350.0, 6.0], ['2098-12', null, 350.0, null]], array_map(
			static fn (array $mes): array => [$mes['mes'], $mes['numerador'], $mes['denominador'], $mes['porcentaje']],
			$t['meses'],
		));
		self::assertNull($t['cierre']);
	}

	/**
	 * docs/adr/0009: the newest metas may come before any figures of their
	 * year (2100's, in October). The Resumen's current year is then the
	 * latest year with a figure of 900001, 2099, with the 2100 rutas moved onto it.
	 */
	public function testNewerMetasAreCountedOverTheLatestYearWithFigures(): void {
		$this->goals()->store(self::seed(2100));

		$resumen = $this->api()->resumen()->getData();

		self::assertSame([2100, 'Metas de prueba 2100'], [$resumen['anio'], $resumen['nombre']]);
		$i = array_column($resumen['metas'], null, 'codigo')['I'];
		self::assertSame(['2099-10', 7.0, 12.0, 58.33, false, null], self::figures($i));
		self::assertSame([2096, 2097, 2098, 2099], array_keys(self::historico($i)));
		self::assertSame('falta el denominador oficial de 2099', array_column($resumen['metas'], null, 'codigo')['II']['estado']);
	}

	/**
	 * #215: the current year is the latest with a figure of 900001, so its own
	 * planilla of 2099 moves it before DEIS publishes a row of 2099. A refused
	 * planilla or one with no figure does not. Meta T is Serie P, which has no
	 * 2099 figure: sin informar, never 2098's.
	 */
	public function testTheCentresOwnPlanillaMovesTheCurrentYear(): void {
		$this->fonasa('31-12-2098');
		// DEIS has published 2098; of 2099 there is only the diccionario.
		foreach (['estadistica_rem', 'estadistica_ingest'] as $table) {
			$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = 2099");
		}
		$current = function (): int {
			$cards = $this->api()->resumen()->getData()['metas'];

			return array_key_last(self::historico($cards[0]));
		};
		$this->planilla('refused.xlsm', 'ENERO', ['02010420' => [8 => 2]], self::SAVED, ['C3' => '8']);
		$this->planilla('empty.xlsm', 'FEBRERO', [], self::SAVED);
		$this->scan();
		self::assertSame(2098, $current());

		$this->planilla('2099-01.xlsm', 'ENERO', ['02010420' => [8 => 2]], self::SAVED);
		$this->scan();

		self::assertSame(2099, $current());
		$cards = array_column($this->api()->resumen()->getData()['metas'], null, 'codigo');
		self::assertSame('2099-01', $cards['I']['mes']);
		self::assertSame([null, null, null, null, null, null], self::figures($cards['T']));
		$metas = $this->api()->indicadores(null, '')->getData();
		$i = array_column($metas['indicadores'], null, 'codigo')['I']['meses'][0];
		self::assertSame([2099, '2099-01', 2.0], [$metas['anio'], $i['mes'], $i['numerador']]);

		// With no figure of its own (900003), or no establishment, the metas' year.
		$year = fn (): int => array_key_last(self::historico($this->api()->resumen()->getData()['metas'][0]));
		$this->provision(EstablishmentConfig::KEY_DEIS, '900003');
		self::assertSame(2099, $year());
		$this->provision(EstablishmentConfig::KEY_DEIS, '');
		self::assertSame(2099, $year());

		// Never past the metas' own, though 900001 has a 2099 planilla.
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal WHERE anio = 2099');
		$this->goals()->store(self::seed(2098));
		self::assertSame(2098, $current());
	}

	/**
	 * #288: an install that never chose its first year keeps the REM from 2017,
	 * and its metas count over the current year and the three before it. On 15
	 * December 2026 nothing of the Resumen, Configuración or the metas moves
	 * when 2017 to 2022 load: not even Meta I 2023, whose window opens in
	 * October 2022 and so has no figures. Each year's Meta I is
	 * its last digit of 10, over its own diccionario.
	 */
	public function testTheYearsBeforeTheMetasOwnChangeNoAnswerOnceTheyLoad(): void {
		$this->on2026();
		foreach (range(2023, 2026) as $year) {
			$this->fonasa(sprintf('31-12-%d', $year - 1));
			$this->loadYear($year);
		}
		$before = $this->answers();
		$i = self::historico(array_column($before['resumen']['metas'], null, 'codigo')['I']);
		self::assertSame([2023 => 'sin datos comparables', 2024 => null, 2025 => null, 2026 => null], array_map(static fn (array $year): ?string => $year['estado'], $i));
		self::assertSame([2023 => null, 2024 => 40.0, 2025 => 50.0, 2026 => null], array_map(static fn (array $year): ?float => $year['cierre'], $i));
		self::assertSame(2026, $before['configuracion']['anio_cifras']);
		self::assertSame(Http::STATUS_OK, $before['guardar'], 'no figure of 2022 is the REM\'s to Configuración');

		foreach (range(2017, 2022) as $year) {
			$this->loadYear($year);
		}

		self::assertSame($before, $this->answers());
		self::assertSame(range(2026, 2017), array_values(array_intersect(array_column(Server::get(Sources::class)->all()[0]['anios'], 'anio'), range(2017, 2026))), 'every year is loaded');
	}

	/**
	 * #288: the same with 2023 the latest year with a figure, whose Meta I
	 * opens before the metas' years: October 2022's 10, once it loads, is no
	 * denominador of it. The one typed for 2023 stays, and so does its field.
	 */
	public function testTheMonthsBeforeTheMetasYearsStayOutOfTheirFirstYear(): void {
		$this->on2026();
		$this->goals()->store(self::seed(2023));
		$this->loadYear(2023);
		$this->rebuild();
		$i = self::historico($this->card('I'));
		self::assertSame([2023], array_keys($i), '2023 is the current year');
		$december = array_column($i[2023]['meses'], null, 'mes')['2023-12'];
		self::assertSame([3.0, null, null], [$december['numerador'], $december['denominador'], $december['porcentaje']]);

		$before = $this->answers(2023, 'denominador');
		self::assertSame(Http::STATUS_OK, $before['guardar'], 'the REM gives no denominador of 2023');

		foreach (range(2017, 2022) as $year) {
			$this->loadYear($year);
		}

		self::assertSame($before, $this->answers(2023, 'denominador'));
	}

	/**
	 * #288: a centre with no figure in the metas' years is counted over the
	 * metas' own year, without one, though DEIS has figures of 2017 to 2022.
	 * A planilla counts whatever its year, as it always did, and alone: DEIS's
	 * months of that year stay out.
	 */
	public function testTheCurrentYearIsNeverOneOfDeisBeforeTheMetasYears(): void {
		$this->on2026();
		$before = $this->answers();
		self::assertSame([2023, 2024, 2025, 2026], array_keys(self::historico($before['resumen']['metas'][0])));
		foreach (range(2017, 2022) as $year) {
			$this->loadYear($year);
		}

		self::assertSame($before, $this->answers());

		$this->clock = $this->clockAt(gmmktime(12, 0, 0, 1, 15, 2104));
		$this->goals()->store(self::seed(2100));
		$current = function (): int {
			$this->rebuild();

			return array_key_last(self::historico($this->api()->resumen()->getData()['metas'][0]));
		};
		self::assertSame(2100, $current(), 'DEIS\'s 2099 is before 2101, the first of the metas\' years');
		$this->planilla('2099-01.xlsm', 'ENERO', ['02010420' => [8 => 2]], self::SAVED);
		$this->scan();
		self::assertSame(2099, $current());
		$i = $this->card('I');
		self::assertSame('2099-01', $i['datos_al'], 'DEIS\'s October is before 2101');
		$numeradores = array_column(self::historico($i)[2099]['meses'], 'numerador', 'mes');
		self::assertSame(2.0, $numeradores['2099-01']);
		self::assertSame([null], array_values(array_unique(array_slice($numeradores, 1), SORT_REGULAR)), 'DEIS\'s March is before 2101');
	}

	/** 15 December 2026, with 2026's metas the newest and 2022's held; the shipped ones come back in tearDown. */
	private function on2026(): void {
		$this->clock = $this->clockAt(gmmktime(12, 0, 0, 12, 15, 2026));
		$this->years = [...self::YEARS, ...range(2017, 2027)];
		$this->droppedYear = 2026;
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal');
		$this->goals()->store(self::seed(2022));
		$this->goals()->store(self::seed(2026));
	}

	/** $year's REM: Meta I's numerador, its last digit, in December; the next year's denominador, 10, in October; and Meta T's cortes. */
	private function loadYear(int $year): void {
		$this->load($year, 'A', ZipFixture::row($year, 10, '900001', '02010321', [8 => '10'])
			. ZipFixture::row($year, 12, '900001', '02010420', [8 => (string)($year % 10)]), self::LABELS_A);
		$this->load($year, 'P', ZipFixture::row($year, 6, '900001', 'P1206010', [1 => (string)$year])
			. ZipFixture::row($year, 12, '900001', 'P1206010', [1 => (string)($year + 1)]), self::LABELS_P);
	}

	/**
	 * What the app answers over the metas: the Resumen, Configuración and
	 * 2026's metas, whole, and whether Configuración takes a figure of Meta I
	 * for $anio. It is typed before the rebuild, so two answers differ in the
	 * loads between them alone.
	 *
	 * @return array{resumen: array<string, mixed>, configuracion: array<string, mixed>, metas: list<array<string, mixed>>, guardar: int}
	 */
	private function answers(int $anio = 2022, string $side = 'numerador'): array {
		$guardar = $this->admin()->goals($anio, [['codigo' => 'I', $side => 5]])->getStatus();
		$this->rebuild();

		return [
			'guardar' => $guardar,
			'resumen' => $this->api()->resumen()->getData(),
			'configuracion' => $this->configuracion()->view(),
			'metas' => $this->api()->indicadores(2026, '')->getData()['indicadores'],
		];
	}

	/**
	 * #188: the shipped 2027 metas, counted by Res. Exenta 732's formulas over
	 * temporary copies of DEIS's own blank 2027 forms that this test fills,
	 * read through DEIS's own 2027 diccionarios. Every expected number is
	 * summed by hand from the cells below; the cells a formula leaves out
	 * carry figures that would change it.
	 *
	 * Serie A, January and October 2027 (A03 J:M are col08–col11, A09 G:L
	 * col04–col09 and S:T col16–col17):
	 *
	 *     I    numerador J26=3 M26=1 K28=2, October J26=5: 11; denominador J23=10
	 *          M23=2 over DEIS's October 2026 4+1: 17. J37 and J40 (derivados,
	 *          traslados) are not subtracted; October's J23=100 is past September
	 *     III  G55=4 L55=2, October G55=1: 7. M55 (3 años) is not counted
	 *     IV   S55=3 T55=1, October S55=2: 6
	 *
	 * Serie P, June 2027: II P12 B12=10 B19=5 (C12, column 2, is not counted):
	 * 15. V (C31=6 + C32=2) / C17=20. VI (C29=9 + C30=3) / C16=30. VII (H65=4
	 * + AM65=1 + C69=3) / (H15=6 + AM17=2 + C18=1 + C19=1). II, III and IV
	 * have no denominador until the centre types 50, 20 and 12. It is 15
	 * December 2027, so October 2026 is in the años de las metas.
	 */
	public function testTheShipped2027MetasAreRes732sOverDeisOwnForms(): void {
		$this->clock = $this->clockAt(gmmktime(12, 0, 0, 12, 15, 2027));
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal WHERE anio = 2099');
		$this->goals()->store(self::shipped(2027));
		$this->goals()->commit(2027, [['codigo' => 'VIII', 'cumplimiento' => 100]]);

		try {
			$this->load(2026, 'A', ZipFixture::row(2026, 10, '900001', '02010321', [8 => '4', 9 => '1']), null);
			// DEIS's 2027 brings its diccionarios; its one row is another establishment's, so every figure of ours is a planilla's.
			foreach (['A' => 1, 'P' => 6] as $serie => $mes) {
				$name = "DICCIONARIO CODIGOS S{$serie}_27_V1.0.xlsm";
				Server::get(RemImporter::class)->import(new LocalRange(ZipFixture::zip([
					"Serie{$serie}2027.csv" => ZipFixture::header() . ZipFixture::row(2027, $mes, '900002', '01010101', [1 => '1']),
					"Diccionarios/$name" => (string)file_get_contents(self::DICCIONARIOS . "/$name"),
				])), 2027, $serie, IngestState::ORIGIN_FILE);
			}
			$this->filled('SA_27_V1.0.xlsm', 'ENERO', [
				'A03' => ['J26' => 3, 'M26' => 1, 'K28' => 2, 'J23' => 10, 'M23' => 2, 'J37' => 5, 'J40' => 1],
				'A09' => ['G55' => 4, 'L55' => 2, 'M55' => 50, 'S55' => 3, 'T55' => 1],
			]);
			$this->filled('SA_27_V1.0.xlsm', 'OCTUBRE', ['A03' => ['J26' => 5, 'J23' => 100], 'A09' => ['G55' => 1, 'S55' => 2]]);
			$this->filled('SP_27_V1.0.xlsm', 'JUNIO', [
				'P12' => ['B12' => 10, 'B19' => 5, 'C12' => 7],
				'P4' => ['C31' => 6, 'C32' => 2, 'C17' => 20, 'C29' => 9, 'C30' => 3, 'C16' => 30],
				'P3' => ['H65' => 4, 'AM65' => 1, 'C69' => 3, 'H15' => 6, 'AM17' => 2, 'C18' => 1, 'C19' => 1],
			]);
			$this->scan();

			$before = array_column($this->api()->resumen()->getData()['metas'], null, 'codigo');
			$this->goals()->commit(2027, [
				['codigo' => 'II', 'denominador' => 50],
				['codigo' => 'III', 'denominador' => 20],
				['codigo' => 'IV', 'denominador' => 12],
				['codigo' => 'VIII', 'cumplimiento' => 100],
			]);
			$after = array_column($this->api()->resumen()->getData()['metas'], null, 'codigo');
		} finally {
			foreach ([2026, 2027] as $anio) {
				foreach (['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
					$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = ? AND serie IN ('A', 'P')", [$anio]);
				}
			}
		}

		$counted = static fn (array $card): ?float => array_values(array_filter(array_column($card['historico'][array_key_last($card['historico'])]['meses'], 'numerador'), 'is_float'))[0] ?? null;
		foreach (['II' => 15.0, 'III' => 6.0, 'IV' => 4.0] as $codigo => $first) {
			self::assertSame([null, null, null, null, null, 'falta el denominador oficial de 2027'], self::figures($before[$codigo]), "Meta $codigo without its denominador");
			self::assertSame($first, $counted($before[$codigo]), "Meta $codigo shows its numerador");
		}
		self::assertSame([
			'I' => ['2027-10', 11.0, 17.0, 64.71, false, null],
			'II' => ['2027-12', 15.0, 50.0, 30.0, false, null],
			'III' => ['2027-10', 7.0, 20.0, 35.0, false, null],
			'IV' => ['2027-10', 6.0, 12.0, 50.0, true, null],
			'V' => ['2027-12', 8.0, 20.0, 40.0, false, null],
			'VI' => ['2027-12', 12.0, 30.0, 40.0, false, null],
			'VII' => ['2027-12', 8.0, 10.0, 80.0, true, null],
		], array_map(self::figures(...), array_diff_key($after, ['VIII' => null])));
	}

	/**
	 * DEIS's blank $form of 2027, copied, filled with this establishment's
	 * code, $mes and $figures (hoja → cell → number), and saved in the planilla
	 * folder.
	 *
	 * @param array<string, array<string, int>> $figures
	 */
	private function filled(string $form, string $mes, array $figures): void {
		$path = ZipFixture::file((string)file_get_contents(self::FORMS . "/$form"));
		$zip = new ZipArchive();
		self::assertTrue($zip->open($path));
		$book = (string)$zip->getFromName('xl/workbook.xml');
		$rels = (string)$zip->getFromName('xl/_rels/workbook.xml.rels');
		$figures['NOMBRE'] = ['B6' => $mes, 'B7' => 2027, ...array_combine(['C3', 'D3', 'E3', 'F3', 'G3', 'H3'], str_split('900001'))];
		foreach ($figures as $hoja => $cells) {
			self::assertSame(1, preg_match('/<sheet name="' . $hoja . '"[^>]*r:id="([^"]+)"/', $book, $sheet), $hoja);
			self::assertSame(1, preg_match('/<Relationship(?=[^>]*Id="' . $sheet[1] . '")[^>]*Target="\/?(?:xl\/)?([^"]+)"/', $rels, $target), $hoja);
			$xml = (string)$zip->getFromName("xl/$target[1]");
			foreach ($cells as $cell => $value) {
				// The cell keeps its style and its formula; only its value is written, as Excel saves it.
				$xml = (string)preg_replace_callback(
					'/<c r="' . $cell . '"((?: s="\d+")?)(?: t="\w+")?(?:\/>|>(<f[^>]*?(?:\/>|>[^<]*<\/f>))?(?:<v>[^<]*<\/v>)?<\/c>)/',
					static fn (array $c): string => sprintf('<c r="%s"%s%s>%s<v>%s</v></c>', $cell, $c[1], is_int($value) || ctype_digit($value) ? '' : ' t="str"', $c[2] ?? '', $value),
					$xml,
					count: $written,
				);
				self::assertSame(1, $written, "$hoja!$cell is a cell of DEIS's form");
			}
			$zip->addFromString("xl/$target[1]", $xml);
		}
		$zip->close();

		$file = $this->planillaFolder()->newFile("$mes $form");
		$file->putContent((string)file_get_contents($path));
	}

	/**
	 * Res. Exenta 732: a meta mínima follows the projection to December of the
	 * year before the metas'. It starts as the last figure read of 2098, Meta
	 * I's 50 %, and follows what is typed; Meta II's rule reads «Cumple la de
	 * 2098». A meta comprometida under it is kept.
	 */
	public function testTheMetaMinimaFollowsTheProjection(): void {
		$this->fonasa('31-12-2098');
		$this->goals()->store(self::ruled(['I' => ['brecha' => 30, 'piso' => 60], 'T' => ['brecha' => 40, 'brecha_si_cumplio' => 30], 'VIII' => ['fija' => 100]]));
		$this->goals()->store(self::seed(2098));
		$shown = static fn (?float $porcentaje, ?int $base = 2098, ?string $motivo = null): array => ['porcentaje' => $porcentaje, 'base' => $base, 'motivo' => $motivo];
		$rows = fn (): array => array_column($this->configuracion()->view()['metas'], null, 'codigo');

		self::assertSame($shown(62.0), $this->minima()['I'], 'from the 50 % read');
		self::assertSame(['valor' => 50.0, 'typed' => false], $rows()['I']['proyeccion']);
		self::assertSame($shown(100.0, null), $this->minima()['VIII']);
		self::assertNull($rows()['VIII']['proyeccion'], 'a fija minimum has none');

		$this->admin()->goals(2098, [['codigo' => 'I', 'proyeccion' => 70], ['codigo' => 'T', 'proyeccion' => 10]]);
		self::assertSame($shown(76.0), $this->minima()['I']);
		self::assertSame(['valor' => 70.0, 'typed' => true], $rows()['I']['proyeccion']);
		self::assertSame($shown(38.0), $this->minima()['T']);
		$this->admin()->goals(2098, [['codigo' => 'T', 'cumplio' => true]]);
		self::assertSame([$shown(31.0), true], [$this->minima()['T'], $rows()['T']['cumplio']]);

		self::assertSame(Http::STATUS_OK, $this->admin()->goals(2099, [['codigo' => 'I', 'meta' => 60]])->getStatus());
		self::assertSame(60.0, $rows()['I']['comprometida'], 'under the minimum, and kept');

		$this->admin()->goals(2098, [['codigo' => 'I', 'proyeccion' => null]]);
		self::assertSame($shown(62.0), $this->minima()['I'], 'back to the figure read');
	}

	/** A row typed before the update keeps its figures. */
	public function testACommitmentTypedBeforeTheUpdateIsKept(): void {
		$this->db()->executeStatement('INSERT INTO *PREFIX*estadistica_commitment (anio, codigo, estab, meta, denominador, cumplimiento, updated_at) VALUES (2099, ?, 900001, 75, NULL, 80, 1)', ['VIII']);

		$this->commit([['codigo' => 'VIII', 'numerador' => 1]]);

		$row = $this->goals()->commitments(2099, 900001)['VIII'];
		self::assertSame([75.0, 80.0, 1.0, null], [$row['meta'], $row['cumplimiento'], $row['numerador'], $row['cumplio']]);
		self::assertSame(80.0, $this->card('VIII')['porcentaje']);
	}

	/** @return array<string, ?array<string, mixed>> each card's meta mínima, by codigo, as GET resumen serves it */
	private function minima(): array {
		$metas = $this->api()->resumen()->getData()['metas'];

		return array_combine(array_column($metas, 'codigo'), array_map(static fn (array $card): ?array => $card['meta_minima'], $metas));
	}

	/**
	 * @param array<string, array<string, int>> $rules a meta mínima rule by codigo
	 * @return array<string, mixed> 2099's metas, the metas $rules names carrying their rule
	 */
	private static function ruled(array $rules): array {
		$seed = self::seed();
		foreach ($seed['indicadores'] as &$meta) {
			if (isset($rules[$meta['codigo']])) {
				$meta['meta_minima'] = $rules[$meta['codigo']];
			}
		}
		unset($meta);

		return $seed;
	}

	/**
	 * @param array<string, mixed> $card
	 * @return array<int, array<string, mixed>> a card's histórico, by year
	 */
	private static function historico(array $card): array {
		return array_column($card['historico'], null, 'anio');
	}

	/**
	 * docs/adr/0009, computed once per change: a committed REM load, an admin
	 * write of the commitments, the population (FONASA's file, or the one an
	 * admin types: the PIV, the denominador of the metas that count people)
	 * and a new metas seed each queue one rebuild in the background work. A
	 * refused file or write and a reading queue none.
	 */
	public function testEachChangeQueuesOneRebuildAndNothingElseDoes(): void {
		self::assertSame(1, self::queued(), 'the REM loads and the seed of setUp wait as one rebuild');
		$this->rebuild();

		try {
			$this->piv()->import(ZipFixture::file(PivFixture::csv([PivFixture::row('31-12-2098', 900001, 'A', '20 a 29 años', 'Mujeres', 100) . ',11111111-1'], PivFixture::HEADER . ',"RUT"')));
			self::fail('a FONASA file with a RUT was loaded');
		} catch (RefusedException $e) {
			self::assertStringContainsString('Sobra: RUT.', $e->getMessage());
		}
		$this->admin()->goals(2099, [['codigo' => 'IX', 'meta' => 50]]);
		$this->admin()->piv(2098, [['edad' => 25, 'sexo' => 'M', 'inscritos' => 1]]);
		$this->api()->resumen();
		self::assertSame(0, self::queued(), 'a refused file or write and a reading are not changes the Resumen waits for');

		$seed = self::seed();
		$seed['version'] = 2;
		foreach ([
			'a REM load' => fn () => Server::get(RemImporter::class)->import(new LocalRange(ZipFixture::zip(['SerieA2097.csv' => ZipFixture::header() . ZipFixture::row(2097, 3, '900001', '02010420', [11 => '4'])])), 2097, 'A', IngestState::ORIGIN_FILE),
			'an admin write' => fn () => $this->admin()->goals(2099, [['codigo' => 'I', 'meta' => 50]]),
			'a FONASA load' => fn () => $this->fonasa('31-12-2098'),
			'a typed population' => fn () => $this->admin()->piv(2098, [['edad' => 20, 'sexo' => 'M', 'inscritos' => 120]]),
			'a new metas seed' => fn () => $this->goals()->store($seed),
		] as $change => $make) {
			$make();
			self::assertSame(1, self::queued(), "$change queues one rebuild");
			$this->rebuild();
		}
	}

	/**
	 * docs/adr/0009: the population and its rebuild commit together, so a
	 * write that fails after queueing leaves the PIV as it was and nothing
	 * queued.
	 */
	public function testAPopulationWriteRolledBackQueuesNoRebuild(): void {
		$this->rebuild();
		$failure = new \RuntimeException('the write fails after queueing its rebuild');
		$jobs = $this->createMock(IJobList::class);
		$jobs->method('add')->willReturnCallback(static function (string $job) use ($failure): never {
			Server::get(IJobList::class)->add($job);
			throw $failure;
		});
		$before = $this->piv()->status();

		foreach ([
			'a FONASA load' => fn () => $this->piv($jobs)->import(ZipFixture::file(PivFixture::csv([PivFixture::row('31-12-2098', 900001, 'A', '20 a 29 años', 'Mujeres', 100)]))),
			'a typed population' => fn () => $this->piv($jobs)->enter(2098, [['edad' => 20, 'sexo' => 'M', 'inscritos' => 120]]),
		] as $write => $make) {
			$thrown = null;
			try {
				$make();
			} catch (\RuntimeException $e) {
				$thrown = $e;
			}
			self::assertSame($failure, $thrown, "$write queues its rebuild inside its transaction");
			self::assertSame($before, $this->piv()->status(), "$write is rolled back");
			self::assertSame(0, self::queued(), "$write rolled back queues none");
		}
	}

	/**
	 * docs/adr/0009: once stored, every reader sees the same Resumen until a
	 * change rebuilds it. FONASA's file gives Meta T its 350 mujeres, but the
	 * answer stays the stored one until the queued rebuild runs; that rebuild,
	 * after the commitment, reads both.
	 */
	public function testTheStoredResumenStaysUntilAChangeRebuildsIt(): void {
		$this->rebuild();
		$stored = $this->api()->resumen()->getData();
		self::assertSame([null, null, null, null, null, null], self::figures(array_column($stored['metas'], null, 'codigo')['T']), 'no corte yet, so no denominador');

		$this->fonasa('31-12-2098');
		self::assertSame($stored, $this->api()->resumen()->getData(), 'FONASA\'s file queues a rebuild and the stored Resumen keeps serving');
		$this->commit([['codigo' => 'I', 'meta' => 50]]);
		self::assertSame($stored, $this->api()->resumen()->getData(), 'the rebuild runs in the background work, not in the request');

		$this->rebuild();
		$cards = array_column($this->api()->resumen()->getData()['metas'], null, 'codigo');
		self::assertSame(['2099-12', 45.0, 350.0, 12.86, false, null], self::figures($cards['T']));
		self::assertSame(50.0, $cards['I']['meta_comprometida']);
	}

	/**
	 * docs/adr/0009: two builds from the same inputs store the same bytes and
	 * the same fingerprint. The build time sits beside the document, in the
	 * admin section, and never in it.
	 */
	public function testTheSameInputsGiveTheSameDocument(): void {
		$stored = fn (): array => $this->db()->executeQuery('SELECT document, fingerprint FROM *PREFIX*estadistica_resumen WHERE estab = 900001')->fetchAll();
		$this->rebuild();
		$first = $stored();

		$this->rebuild($this->clockAt(gmmktime(13, 0, 0, 12, 15, 2099)));

		self::assertCount(1, $first);
		self::assertSame($first, $stored());
		self::assertSame(['builtAt' => gmmktime(13, 0, 0, 12, 15, 2099), 'error' => null], $this->admin()->ingests()->getData()['resumen']);
	}

	/** An upgraded install may hold a nota in its column; GET resumen answers null. */
	public function testAStoredNotaIsNeverServed(): void {
		$this->rebuild();
		self::assertSame(1, $this->db()->executeStatement("UPDATE *PREFIX*estadistica_resumen SET nota = 'Texto guardado.' WHERE estab = 900001"));

		self::assertNull($this->api()->resumen()->getData()['nota']);
	}

	/**
	 * A rebuild that fails keeps the stored Resumen serving, and the admin
	 * section shows why, in Spanish, until a rebuild succeeds. Here the
	 * metas themselves are refused: on a clock in 2097, 2099 cannot be a
	 * metas year.
	 */
	public function testAFailedRebuildKeepsTheStoredResumenAndSaysWhy(): void {
		$this->rebuild();
		$stored = $this->api()->resumen()->getData();
		$this->fonasa('31-12-2098');

		$this->rebuild($this->clockAt(gmmktime(12, 0, 0, 12, 15, 2097)));

		self::assertSame($stored, $this->api()->resumen()->getData());
		self::assertSame(['builtAt' => gmmktime(12, 0, 0, 12, 15, 2099), 'error' => 'El año de las metas (anio) debe estar entre 2009 y 2098.'], $this->admin()->ingests()->getData()['resumen']);

		$this->rebuild();
		self::assertNull($this->admin()->ingests()->getData()['resumen']['error'], 'a rebuild that succeeds clears the reason');
		self::assertNotSame($stored, $this->api()->resumen()->getData());
	}

	/**
	 * Only the configured establishment's Resumen is stored. A rebuild for
	 * 900002 drops 900001's, so switching back to 900001 builds its Resumen
	 * on request, with what changed meanwhile (FONASA's file gives Meta T its
	 * 350 mujeres), never its stale stored one. Without an establishment, a
	 * rebuild drops every row.
	 */
	public function testOnlyTheConfiguredEstablishmentsResumenIsStored(): void {
		$this->rebuild();
		$this->provision(EstablishmentConfig::KEY_DEIS, '900002');
		$this->fonasa('31-12-2098');
		$this->rebuild();

		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');

		$t = array_column($this->api()->resumen()->getData()['metas'], null, 'codigo')['T'];
		self::assertSame(['2099-12', 45.0, 350.0, 12.86, false, null], self::figures($t));
		self::assertNull($this->resumen()->status(), 'nothing stored for 900001');

		$this->provision(EstablishmentConfig::KEY_DEIS, '');
		$this->rebuild();
		self::assertSame(0, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_resumen')->fetchOne());
	}

	/**
	 * docs/adr/0010: for each serie and month a planilla covers, the planilla
	 * is 900001's local series, and every other month reads DEIS. January's
	 * writes 02010420 col08 = 6 and leaves 03500366 blank, so January counts
	 * 6 where DEIS has 2 + 1 + 1: the blank cell is sin informar, not DEIS's
	 * 1. November's writes 02010420 col08 = 1 where DEIS's row is blank, so
	 * «datos al» and the card reach November: 6 + 3 + 1 = 10 de 12. Each
	 * month says where it came from.
	 */
	public function testAPlanillaMonthIsTheLocalSeriesAndEveryOtherMonthReadsDeis(): void {
		$this->planilla('enero.xlsm', 'ENERO', ['02010420' => [8 => 6]], self::SAVED);
		$this->planilla('noviembre.xlsm', 'NOVIEMBRE', ['02010420' => [8 => 1]], self::SAVED + 86400);
		$this->scan();
		$this->rebuild();

		$i = array_column($this->api()->resumen()->getData()['metas'], null, 'codigo')['I'];
		self::assertSame(['2099-11', 10.0, 12.0, 83.33, false, null], self::figures($i));
		self::assertSame(['2099-11', 'planilla del establecimiento', '2099-12-02'], [$i['datos_al'], $i['origen'], $i['fecha_corte']]);
		$meses = array_column(self::historico($i)[2099]['meses'], null, 'mes');
		self::assertSame([
			'2099-01' => [6.0, 9.0, 66.67, 'planilla del establecimiento', '2099-12-01'],
			'2099-02' => [6.0, 12.0, 50.0, 'datos públicos DEIS', '2099-10'],
			'2099-03' => [9.0, 12.0, 75.0, 'datos públicos DEIS', '2099-10'],
			'2099-11' => [10.0, 12.0, 83.33, 'planilla del establecimiento', '2099-12-02'],
		], array_map(
			static fn (array $mes): array => [$mes['numerador'], $mes['denominador'], $mes['porcentaje'], $mes['origen'], $mes['fecha_corte']],
			array_intersect_key($meses, array_flip(['2099-01', '2099-02', '2099-03', '2099-11'])),
		));
	}

	/**
	 * docs/adr/0010: the local series reads January's planilla, 6 in 02010420
	 * col08 and nothing in 03500366 col10, where DEIS has 2 and 1.
	 */
	public function testTheLocalSeriesReadsThePlanillaAlone(): void {
		$this->planilla('enero.xlsm', 'ENERO', ['02010420' => [8 => 6]], self::SAVED);
		$this->scan();

		self::assertSame(['2099-01' => 6.0], $this->series('rem-a', '2099-01', '2099-01', ['02010420'], ['col08']));
		self::assertSame([], $this->series('rem-a', '2099-01', '2099-01', ['03500366'], ['col10']), 'a blank planilla cell is sin informar while DEIS has 1');
	}

	/**
	 * docs/adr/0010: a planilla read before migration
	 * 13 names no establishment, so it counts nowhere until the next scan
	 * judges it again. Meanwhile January's local series is DEIS's 2 alone,
	 * never DEIS's 2 plus the planilla's 6.
	 */
	public function testAPlanillaReadBeforeMigration13CountsFromTheNextScan(): void {
		$this->planilla('enero.xlsm', 'ENERO', ['02010420' => [8 => 6]], self::SAVED);
		$this->scan();
		$this->db()->executeStatement('UPDATE *PREFIX*estadistica_planilla SET estab = NULL');
		(new Version000013Date20261109120000($this->db()))->postSchemaChange($this->createStub(IOutput::class), static fn () => null, []);
		$local = fn (): array => $this->series('rem-a', '2099-01', '2099-01', ['02010420'], ['col08']);

		self::assertSame(['2099-01' => 2.0], $local(), 'DEIS\'s alone');
		$this->scan();
		self::assertSame(['2099-01' => 6.0], $local(), 'the planilla, judged again');
	}

	/**
	 * docs/adr/0010 and 0009: the newest planilla of a serie and month wins,
	 * a removed one gives the month back to the one before it, and the last
	 * one removed gives it back to DEIS. Each scan that reads or removes a
	 * planilla queues one rebuild; one that finds nothing new, or only a
	 * refused planilla, queues none.
	 */
	public function testTheNewestPlanillaWinsAndEachChangeQueuesOneRebuild(): void {
		$january = fn (): array => array_intersect_key(
			self::historico(array_column($this->api()->resumen()->getData()['metas'], null, 'codigo')['I'])[2099]['meses'][0],
			array_flip(['numerador', 'origen', 'fecha_corte']),
		);
		$this->rebuild();
		$older = $this->planilla('enero.xlsm', 'ENERO', ['02010420' => [8 => 1, 9 => 1]], self::SAVED);
		$newer = $this->planilla('enero corregida.xlsm', 'ENERO', ['02010420' => [8 => 6]], self::SAVED + 60);

		$this->scan();
		self::assertSame(1, self::queued(), 'two planillas read in one scan wait as one rebuild');
		$this->rebuild();
		self::assertSame(['numerador' => 6.0, 'origen' => 'planilla del establecimiento', 'fecha_corte' => '2099-12-01'], $january());

		$this->planilla('otro cesfam.xlsm', 'ENERO', ['02010420' => [8 => 50]], self::SAVED + 120, ['H3' => 2]);
		$this->scan();
		$this->scan();
		self::assertSame(0, self::queued(), 'a refused planilla, and a scan that finds nothing new, change no figure');

		$newer->delete();
		$this->scan();
		self::assertSame(1, self::queued(), 'a removed planilla queues one rebuild');
		$this->rebuild();
		self::assertSame(['numerador' => 2.0, 'origen' => 'planilla del establecimiento', 'fecha_corte' => '2099-12-01'], $january());

		$older->delete();
		$this->scan();
		self::assertSame(1, self::queued());
		$this->rebuild();
		self::assertSame(['numerador' => 4.0, 'origen' => 'datos públicos DEIS', 'fecha_corte' => '2099-10'], $january(), 'January is DEIS\'s again: 2 + 1 + 1');
	}

	/** @param array<string, mixed> $card @return list<mixed> what a Resumen card shows: mes, N, D, %, cumple and estado */
	private static function figures(array $card): array {
		return [$card['mes'], $card['numerador'], $card['denominador'], $card['porcentaje'], $card['cumple'], $card['estado']];
	}

	/** The OCS routes, on this test's clock and fixtures; the wiring is smoke's (scripts/smoke.sh). */
	private function api(): ApiController {
		return new ApiController(
			Server::get(IRequest::class),
			Server::get(EstablishmentConfig::class),
			$this->window(),
			$this->evaluator(),
			$this->resumen(),
			Server::get(Planillas::class),
		);
	}

	/**
	 * a10: the commitments are a delegated admin write, through the section's
	 * controller; each refusal is Spanish and writes nothing. A write changes
	 * only the figures it names. The delegation itself (a delegate 200, an
	 * outsider 403) is smoke's: only core's middleware on a real request
	 * decides it.
	 */
	public function testTheCommitmentsAreWrittenThroughTheAdminSection(): void {
		$admin = $this->admin();
		$this->goals()->store(self::ruled(['II' => ['brecha' => 40, 'brecha_si_cumplio' => 30], 'VIII' => ['fija' => 100]]));

		$saved = $admin->goals(2099, [['codigo' => 'I', 'meta' => 75.5]]);
		self::assertSame(Http::STATUS_OK, $saved->getStatus());
		self::assertSame(75.5, array_column($saved->getData()['metas'], null, 'codigo')['I']['comprometida']);

		foreach ([
			'no metas that year' => [2097, [['codigo' => 'I', 'meta' => 50]], 'No hay Metas Sanitarias cargadas para 2097.'],
			'a meta the year lacks' => [2099, [['codigo' => 'IX', 'meta' => 50]], 'Cada compromiso nombra una meta de 2099: I, II, T, C, VIII.'],
			'a numerador the REM gives' => [2099, [['codigo' => 'I', 'numerador' => 10]], 'El numerador de la Meta I sale del REM: se corrige en la planilla.'],
			'a denominador the REM gives' => [2099, [['codigo' => 'I', 'denominador' => 10]], 'El denominador de la Meta I sale del REM: se corrige en la planilla.'],
			'a computed meta\'s cumplimiento' => [2099, [['codigo' => 'II', 'cumplimiento' => 80]], 'La Meta II se calcula de las cifras: su cumplimiento no se escribe a mano.'],
			'a projection for a fija minimum' => [2099, [['codigo' => 'VIII', 'proyeccion' => 80]], 'El mínimo de la Meta VIII no sale de una proyección.'],
			'a tick for a meta whose rule has none' => [2099, [['codigo' => 'I', 'cumplio' => true]], 'El mínimo de la Meta I no depende de cumplir la anterior.'],
			'a tick as text' => [2099, [['codigo' => 'II', 'cumplio' => 'si']], '«Cumple» de la Meta II se marca o no se marca.'],
			'a percentage over 100' => [2099, [['codigo' => 'I', 'meta' => 101]], 'La meta comprometida de la Meta I es un porcentaje de 0 a 100.'],
			'a projection over 100' => [2099, [['codigo' => 'II', 'proyeccion' => 101]], 'La proyección de la Meta II es un porcentaje de 0 a 100.'],
			'a figure as text' => [2099, [['codigo' => 'II', 'denominador' => '200']], 'El denominador comprometido de la Meta II es un número de personas, de cero para arriba.'],
			'a meta twice' => [2099, [['codigo' => 'I', 'meta' => 1], ['codigo' => 'I', 'meta' => 2]], 'El compromiso de la Meta I viene dos veces.'],
		] as $case => [$year, $commitments, $sentence]) {
			$refused = $admin->goals($year, $commitments);
			self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, $sentence], [$refused->getStatus(), $refused->getData()['message']], $case);
		}
		$typed = fn (): array => array_map(static fn (array $row): array => array_filter($row, static fn (mixed $value): bool => $value !== null), $this->goals()->commitments(2099, 900001));
		self::assertSame(['I' => ['meta' => 75.5]], $typed(), 'every refusal left the commitment as it was');

		$admin->goals(2099, [['codigo' => 'II', 'denominador' => 200]]);
		$admin->goals(2099, [['codigo' => 'II', 'cumplio' => true]]);
		self::assertSame(['I' => ['meta' => 75.5], 'II' => ['denominador' => 200.0, 'cumplio' => true]], $typed(), 'a key or meta left out stays');

		$admin->goals(2099, [['codigo' => 'I', 'meta' => null]]);
		self::assertSame(['II'], array_keys($typed()), 'null clears');

		$this->occ('config:app:delete', 'estadistica', EstablishmentConfig::KEY_DEIS);
		$this->appConfig()->clearCache(true);
		$refused = $admin->goals(2099, [['codigo' => 'I', 'meta' => 50]]);
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getStatus());
		self::assertStringContainsString('no se ha configurado el establecimiento', $refused->getData()['message']);
	}

	/**
	 * «Metas Sanitarias» of Configuración: what the REM gives is read, the rest
	 * is typed and counts. Meta I is 7 de 12 from the REM; Meta C's numerador
	 * too, its denominador typed. VIII keeps the percentage typed before until numerador
	 * and denominador are both typed, and a numerador larger than its
	 * denominador is kept as typed.
	 */
	public function testConfiguracionReadsTheRemAndTakesOnlyWhatItDoesNotGive(): void {
		$rows = fn (): array => array_column($this->configuracion()->view()['metas'], null, 'codigo');
		$this->commit([['codigo' => 'VIII', 'cumplimiento' => 80]]);

		$view = $this->configuracion()->view();
		self::assertSame([2099, 2099, true], [$view['anio'], $view['anio_cifras'], $view['establecimiento']]);
		$before = $rows();
		self::assertSame([['valor' => 7.0, 'rem' => true], ['valor' => 12.0, 'rem' => true]], [$before['I']['numerador'], $before['I']['denominador']]);
		self::assertSame([true, ['valor' => null, 'rem' => false]], [$before['C']['numerador']['rem'], $before['C']['denominador']]);
		self::assertSame([['valor' => null, 'rem' => false], 80.0], [$before['VIII']['numerador'], $before['VIII']['cumplimiento']]);
		self::assertSame(80.0, $this->card('VIII')['porcentaje'], 'the percentage typed before counts');

		$this->admin()->goals(2099, [['codigo' => 'VIII', 'numerador' => 3]]);
		self::assertSame(80.0, $this->card('VIII')['porcentaje'], 'still, with a numerador alone');
		$this->admin()->goals(2099, [['codigo' => 'VIII', 'denominador' => 2]]);
		self::assertSame(150.0, $this->card('VIII')['porcentaje']);
		self::assertSame(['valor' => 3.0, 'rem' => false], $rows()['VIII']['numerador']);

		self::assertSame(Http::STATUS_OK, $this->admin()->goals(2099, [['codigo' => 'II', 'denominador' => 400]])->getStatus());
		self::assertSame(['valor' => 400.0, 'rem' => false], $rows()['II']['denominador']);

		// A meta whose códigos 900001 never reported: both figures are typed, count, and say so.
		$seed = self::seed();
		$none = ['fuente' => 'rem-a', 'periodo' => ['desde' => '2099-01', 'hasta' => '2099-12'], 'sumar' => [['codigos' => ['99999999'], 'columnas' => ['col08']]]];
		$seed['indicadores'][] = ['codigo' => 'N', 'nombre' => 'Sin cifras', 'indicador' => 'Sin cifras', 'meta_nacional' => 50, 'numerador' => $none, 'denominador' => $none];
		$this->goals()->store($seed);
		self::assertSame([['valor' => null, 'rem' => false], ['valor' => null, 'rem' => false]], [$rows()['N']['numerador'], $rows()['N']['denominador']]);

		$this->admin()->goals(2099, [['codigo' => 'N', 'numerador' => 3, 'denominador' => 4]]);
		$card = $this->card('N');
		self::assertSame([3.0, 4.0, 75.0, 'escrito en Configuración'], [$card['numerador'], $card['denominador'], $card['porcentaje'], $card['origen']]);
		self::assertSame(['valor' => 3.0, 'rem' => false], $rows()['N']['numerador']);
	}

	/**
	 * The 2027 Metas III and IV, which 2026's seed does not know, take their
	 * denominador of the year being counted: 2098 here, under 2099's metas.
	 */
	public function testAMetaOfTheNewestMetasTakesADenominadorOfTheYearCounted(): void {
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal WHERE anio = 2099');
		$this->goals()->store(self::seed(2098));
		$newest = self::seed();
		$newest['indicadores'][] = ['codigo' => 'III', 'nombre' => 'Tres', 'indicador' => 'Contra lo que dice el centro', 'meta_nacional' => 65, 'numerador' => $newest['indicadores'][0]['numerador'], 'denominador' => ['comprometido' => true]];
		$this->goals()->store($newest);

		$this->commitFor(2098, [['codigo' => 'III', 'denominador' => 10]]);

		self::assertSame(10.0, $this->goals()->commitments(2098, 900001, 2099)['III']['denominador']);
		$year = array_column($this->card('III')['historico'], null, 'anio')[2098];
		self::assertSame(10.0, array_column($year['meses'], 'denominador', 'mes')['2098-12']);
	}

	/** Meta VIII's figures are the metas' year's, whatever year is counted over them: 2099 under 2100's metas. */
	public function testAManualMetasFiguresBelongToTheMetasYear(): void {
		$this->goals()->store(self::seed(2100));
		$this->commit([['codigo' => 'VIII', 'cumplimiento' => 90]]);

		$this->admin()->goals(2100, [['codigo' => 'VIII', 'numerador' => 1, 'denominador' => 2]]);

		self::assertSame(50.0, $this->card('VIII')['porcentaje']);
		self::assertSame(90.0, $this->evaluate()['VIII']['cumplimiento']);
		$this->db()->executeStatement('INSERT INTO *PREFIX*estadistica_rem (serie, anio, mes, estab, codigo, col08) VALUES (\'A\', 2100, 1, 900001, \'02010420\', 1)');
		$this->rebuild();
		self::assertSame(50.0, $this->card('VIII')['porcentaje'], '2100 is the year counted');
	}

	/** 2100's T is another meta than 2099's: REM routes with no figures, typed in Configuración over 2099. */
	public function testAFigureTypedForTheNewestMetasStaysWithTheirOwnMeta(): void {
		$this->fonasa('31-12-2098');
		$this->goals()->store(self::otherT());

		$this->admin()->goals(2099, [['codigo' => 'T', 'numerador' => 3, 'denominador' => 4]]);

		self::assertSame(75.0, $this->card('T')['porcentaje']);
		self::assertSame([45.0, 350.0, 12.86], self::december($this->evaluate()['T']));
	}

	/**
	 * A row typed before the update is its own year's: 2099's T keeps it and
	 * 2100's T, another meta, never reads it; 2100's C, counted against a
	 * commitment as 2099's, still does.
	 */
	public function testADenominadorTypedBeforeTheUpdateIsItsOwnYears(): void {
		$this->fonasa('31-12-2098');
		$this->goals()->store(self::otherT());
		foreach (['T' => 400, 'C' => 20] as $codigo => $denominador) {
			$this->db()->executeStatement('INSERT INTO *PREFIX*estadistica_commitment (anio, codigo, estab, denominador, updated_at) VALUES (2099, ?, 900001, ?, 1)', [$codigo, $denominador]);
		}
		$rows = fn (): array => array_column($this->configuracion()->view()['metas'], null, 'codigo');

		self::assertSame([45.0, 400.0, 11.25], self::december($this->evaluate()['T']));
		self::assertSame(['valor' => null, 'rem' => false], $rows()['T']['denominador']);
		self::assertSame(['valor' => 20.0, 'rem' => false], $rows()['C']['denominador']);
		self::assertSame(20.0, $this->card('C')['denominador']);

		$this->admin()->goals(2099, [['codigo' => 'T', 'numerador' => 3, 'denominador' => 4]]);

		self::assertSame([45.0, 400.0, 11.25], self::december($this->evaluate()['T']), 'the 400 is still stored');
		self::assertSame(['valor' => 4.0, 'rem' => false], $rows()['T']['denominador']);
	}

	/** A Serie P meta whose cortes never hold both sides: the REM still gives each, and neither is typed over. */
	public function testARemFigureNoMonthWithANumeradorHoldsIsLockedToo(): void {
		$seed = self::seed();
		$route = static fn (string $codigo): array => ['fuente' => 'rem-p', 'periodo' => ['desde' => '2099-01', 'hasta' => '2099-12'], 'sumar' => [['codigos' => [$codigo], 'columnas' => ['col01']]]];
		$seed['indicadores'][] = ['codigo' => 'P', 'nombre' => 'Cortes', 'indicador' => 'Cortes', 'meta_nacional' => 50, 'numerador' => $route('88888801'), 'denominador' => $route('88888802')];
		$this->goals()->store($seed);
		foreach ([[12, '88888801', 5], [6, '88888802', 8]] as [$mes, $codigo, $value]) {
			$this->db()->executeStatement('INSERT INTO *PREFIX*estadistica_rem (serie, anio, mes, estab, codigo, col01) VALUES (\'P\', 2099, ?, 900001, ?, ?)', [$mes, $codigo, $value]);
		}

		self::assertSame(['valor' => 8.0, 'rem' => true], array_column($this->configuracion()->view()['metas'], null, 'codigo')['P']['denominador']);
		$refused = $this->admin()->goals(2099, [['codigo' => 'P', 'denominador' => 3]]);
		self::assertSame('El denominador de la Meta P sale del REM: se corrige en la planilla.', $refused->getData()['message'] ?? null);
	}

	/** @return array<string, mixed> 2100's metas, T counted by REM códigos 900001 never reported */
	private static function otherT(): array {
		$seed = self::seed(2100);
		$none = ['fuente' => 'rem-a', 'periodo' => ['desde' => '2100-01', 'hasta' => '2100-12'], 'sumar' => [['codigos' => ['99999999'], 'columnas' => ['col08']]]];
		$seed['indicadores'][2] = ['numerador' => $none, 'denominador' => $none] + $seed['indicadores'][2];

		return $seed;
	}

	/**
	 * @param array<string, mixed> $meta one of GET indicadores'
	 * @return list<?float> December's numerador, denominador and %
	 */
	private static function december(array $meta): array {
		$mes = array_column($meta['meses'], null, 'mes')['2099-12'];

		return [$mes['numerador'], $mes['denominador'], $mes['porcentaje']];
	}

	/**
	 * a9: the app ships 2026's and 2027's metas, loaded when it was enabled;
	 * running the step again changes nothing, and a year left without them is
	 * loaded anew.
	 */
	public function testTheShippedMetasAreLoadedOnceAndAgainWhenMissing(): void {
		$goals = Server::get(Goals::class);
		$shipped = self::shipped(2026);
		if ($goals->version(2026) !== $shipped['version'] || $goals->version(2027) !== self::shipped(2027)['version']) {
			self::markTestSkipped('this instance holds metas of another version than the shipped files; run the integration suite on a throwaway instance');
		}
		self::assertSame(['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII'], array_column($goals->get(2027)['indicadores'], 'codigo'), 'Res. Exenta 732\'s');
		$loadedAt = static fn (IDBConnection $db): int => (int)$db->executeQuery('SELECT loaded_at FROM *PREFIX*estadistica_goal WHERE anio = 2026')->fetchOne();
		$before = $loadedAt($this->db());
		self::assertSame(['I', 'II', 'III.A', 'III.B', 'IV.A', 'IV.B', 'V', 'VI', 'VII', 'VIII'], array_column($goals->get(2026)['indicadores'], 'codigo'));

		// A mark no load writes, so a second load in the same second still shows.
		$this->db()->executeStatement('UPDATE *PREFIX*estadistica_goal SET loaded_at = 1 WHERE anio = 2026');
		$step = Server::get(EnsureSeedData::class);
		$step->run($this->createStub(IOutput::class));
		self::assertSame(1, $loadedAt($this->db()), 'the same version is not loaded again');
		$this->db()->executeStatement('UPDATE *PREFIX*estadistica_goal SET loaded_at = ? WHERE anio = 2026', [$before]);

		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_goal WHERE anio = 2026');
		$step->run($this->createStub(IOutput::class));
		self::assertSame($shipped['version'], $goals->version(2026), 'a year without metas gets the shipped ones');
	}

	/**
	 * a9: a later year's metas are a file an admin picks in Files, through the
	 * section's door, with no code change: next year's, as they are fixed in
	 * October.
	 */
	public function testALaterYearsMetasArriveThroughTheDoor(): void {
		$next = (int)gmdate('Y') + 1;
		if (Server::get(Goals::class)->version($next) !== (self::shipped($next)['version'] ?? null)) {
			self::markTestSkipped("this instance already holds metas for $next other than the shipped ones");
		}
		$this->putInFiles('admin', self::DROPPED, ZipFixture::file(json_encode(self::seed($next), JSON_THROW_ON_ERROR)));
		$this->droppedYear = $next;

		$response = $this->admin()->drop('/' . self::DROPPED);

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['metas' => ['anio' => $next, 'version' => 1, 'indicadores' => 5]], $response->getData());
		self::assertSame(['I', 'II', 'T', 'C', 'VIII'], array_column(Server::get(Goals::class)->get($next)['indicadores'], 'codigo'));
		self::assertContains($next, Server::get(Goals::class)->years());

		// A second file for the year replaces the first whole.
		$corrected = self::seed($next);
		$corrected['version'] = 2;
		array_pop($corrected['indicadores']);
		Server::get(IRootFolder::class)->getUserFolder('admin')->get(self::DROPPED)->delete();
		$this->putInFiles('admin', self::DROPPED, ZipFixture::file(json_encode($corrected, JSON_THROW_ON_ERROR)));
		self::assertSame(['metas' => ['anio' => $next, 'version' => 2, 'indicadores' => 4]], $this->admin()->drop('/' . self::DROPPED)->getData());
		self::assertSame(['I', 'II', 'T', 'C'], array_column(Server::get(Goals::class)->get($next)['indicadores'], 'codigo'));
	}

	/** A metas file the seed cannot read is refused whole, in Spanish, and the stored year stays. */
	public function testAMetasFileItCannotReadIsRefusedInSpanish(): void {
		$next = (int)gmdate('Y') + 1;
		$broken = self::seed($next);
		$broken['indicadores'][0]['numerador']['sumar'][0]['columnas'] = ['col51'];
		$this->putInFiles('admin', self::DROPPED, ZipFixture::file(json_encode($broken, JSON_THROW_ON_ERROR)));

		$response = $this->admin()->drop('/' . self::DROPPED);

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		self::assertStringStartsWith('Meta I, numerador: «col51» no es una columna del REM', $response->getData()['message']);
	}

	/** The admin section's controller, acting for admin through the same door; the PIV's year window on this test's clock. */
	private function admin(): AdminController {
		return new AdminController(
			Server::get(IRequest::class),
			Server::get(YearWindow::class),
			$this->dropsFor('admin'),
			Server::get(IngestStateMapper::class),
			Server::get(DeisRepository::class),
			Server::get(Catalog::class),
			Server::get(Register::class),
			$this->piv(),
			$this->configuracion(),
			$this->planillasFor('admin'),
			$this->resumen(),
			Server::get(FormCheck::class),
			Server::get(HandLoad::class),
			Server::get(TeamFolder::class),
		);
	}
}
