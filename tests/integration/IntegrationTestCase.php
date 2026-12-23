<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OC\DB\Connection;
use OC\DB\MigrationService;
use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Db\DashboardMapper;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Db\QuestionMapper;
use OCA\Estadistica\Form\FormVersions;
use OCA\Estadistica\Goals\Goals;
use OCA\Estadistica\Piv\PivImporter;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Service\Archivos;
use OCA\Estadistica\Service\DroppedFiles;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\SavedContent;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\TeamFolder;
use OCA\Estadistica\Service\YearWindow;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\ITempManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Server;
use OCP\Settings\IManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ZipArchive;

/**
 * Shared plumbing for tests against the throwaway instance's real PostgreSQL
 * (make deps && make instance-up, then make integration): app config written
 * the way occ writes it, the drop door driven the way the FilePicker drives
 * it, and saved content as one person saves it. Each test class cleans up the
 * rows it makes.
 */
abstract class IntegrationTestCase extends TestCase {
	/** The instance's occ, beside the lib/base.php the bootstrap requires. */
	private const OCC = '/var/www/html/occ';

	/** @var list<string> */
	protected array $temporary = [];

	/** @var array<string, ?string> app-config keys this test wrote, with what to put back (null = absent) */
	private array $restore = [];

	/** A clock stopped at $time. */
	final protected function clockAt(int $time): ITimeFactory {
		$clock = $this->createStub(ITimeFactory::class);
		$clock->method('getTime')->willReturn($time);

		return $clock;
	}

	/** The fuentes over $window, which a test clocks. */
	final protected function sourcesOn(YearWindow $window): Sources {
		return new Sources(
			Server::get(IngestStateMapper::class),
			Server::get(Catalog::class),
			Server::get(Register::class),
			$window,
			Server::get(PivImporter::class),
			Server::get(Archivos::class),
			Server::get(EstablishmentConfig::class),
			$this->db(),
		);
	}

	/** Empties app data of every versión de formulario. */
	final protected function forgetFormVersions(): void {
		foreach (Server::get(IAppDataFactory::class)->get(Application::APP_ID)->getDirectoryListing() as $folder) {
			if (str_starts_with($folder->getName(), 'form-')) {
				// The files alone: app data remembers a folder it has handed out.
				foreach ($folder->getDirectoryListing() as $file) {
					$file->delete();
				}
			}
		}
	}

	/** DEIS's own blank form ('form') or diccionario of $name, unchanged. */
	final protected static function official(string $kind, string $name): string {
		return $kind === 'form'
			? __DIR__ . '/../fixtures/deis-2027/' . FormVersions::formFile($name)
			: __DIR__ . '/../fixtures/dicc27/' . FormVersions::dictionaryFile($name);
	}

	/** A temporary copy of $path with $edit applied to each part it names. */
	final protected function copy(string $path, callable $edit): string {
		$copy = (string)tempnam(sys_get_temp_dir(), 'form');
		$this->temporary[] = $copy;
		copy($path, $copy);
		$zip = new ZipArchive();
		$zip->open($copy);
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$part = (string)$zip->getNameIndex($i);
			$content = (string)$zip->getFromName($part);
			$edited = $edit($part, $content);
			if ($edited !== $content) {
				$zip->addFromString($part, $edited);
			}
		}
		$zip->close();
		self::assertFileNotEquals($path, $copy);

		return $copy;
	}

	/** Its NOMBRE sheet says version 1.1. */
	final protected function asVersion11(string $path): string {
		return $this->copy($path, static fn (string $part, string $xml): string => str_replace('Versión 1.0: Febrero 2027', 'Versión 1.1: Marzo 2027', $xml));
	}

	final protected function db(): IDBConnection {
		return Server::get(IDBConnection::class);
	}

	final protected function appConfig(): IAppConfig {
		return Server::get(IAppConfig::class);
	}

	/** @return array<string, array{string}> every table that stores a serie */
	final public static function serieTables(): array {
		$tables = ['rem', 'ingest', 'code', 'dictionary', 'planilla', 'planilla_rem'];

		return array_combine($tables, array_map(static fn (string $table): array => ['estadistica_' . $table], $tables));
	}

	/** $table as the database spells it, with the instance's prefix. */
	final protected function prefixedTable(string $table): string {
		return Server::get(IConfig::class)->getSystemValueString('dbtableprefix', 'oc_') . $table;
	}

	/** Runs one of this app's migration steps again, as an upgrade past the step before does. */
	final protected function runStep(string $step): void {
		(new MigrationService('estadistica', Server::get(Connection::class)))->executeStep($step);
	}

	/** How many letters $table's serie column holds. */
	final protected function serieLength(string $table): int {
		return (int)$this->db()->executeQuery(
			'SELECT character_maximum_length FROM information_schema.columns WHERE table_name = ? AND column_name = ?',
			[$this->prefixedTable($table), 'serie'],
		)->fetchOne();
	}

	/** Runs the queued jobs of $class, those of $argument alone when given, as Nextcloud's cron does; how many there were. */
	final protected static function runJobs(string $class, ?string $argument = null): int {
		$jobs = Server::get(IJobList::class);
		$ran = 0;
		foreach (iterator_to_array($jobs->getJobsIterator($class, null, 0), false) as $job) {
			if ($argument === null || $job->getArgument() === $argument) {
				$job->start($jobs);
				$ran++;
			}
		}

		return $ran;
	}

	/** An account $uid with a password nobody knows; the caller deletes it. */
	final protected static function newUser(string $uid): IUser {
		return Server::get(IUserManager::class)->createUser($uid, bin2hex(random_bytes(12)) . 'Aa1!');
	}

	/**
	 * The drop door as the app wires it, acting for $uid, the way the
	 * FilePicker drives it. The session is the one thing stubbed; everything
	 * else is the instance's own (territorio's FilesImportTest).
	 */
	final protected function dropsFor(string $uid): DroppedFiles {
		return new DroppedFiles(
			Server::get(IRootFolder::class),
			$this->sessionOf($uid),
			Server::get(IAppDataFactory::class),
			Server::get(ITempManager::class),
			Server::get(ITimeFactory::class),
			Server::get(YearWindow::class),
			Server::get(IngestStateMapper::class),
			Server::get(Register::class),
			Server::get(PivImporter::class),
			Server::get(Goals::class),
		);
	}

	/** The planilla folder as the app wires it, chosen by $uid the way the FilePicker drives it; $rootFolder stands in for the instance's Files. */
	final protected function planillasFor(string $uid, ?IRootFolder $rootFolder = null, ?ITimeFactory $time = null, ?IAppManager $apps = null): Planillas {
		return new Planillas(
			Server::get(IDBConnection::class),
			Server::get(IAppConfig::class),
			$rootFolder ?? Server::get(IRootFolder::class),
			$this->sessionOf($uid),
			Server::get(EstablishmentConfig::class),
			Server::get(Catalog::class),
			Server::get(FormVersions::class),
			Server::get(ITempManager::class),
			$time ?? Server::get(ITimeFactory::class),
			Server::get(LoggerInterface::class),
			Server::get(IJobList::class),
			Server::get(TeamFolder::class),
			Server::get(INotificationManager::class),
			$apps ?? Server::get(IAppManager::class),
		);
	}

	/** The Archivos de la unidad as the app wires them, registered by $uid the way the FilePicker drives it. */
	final protected function archivosFor(string $uid): Archivos {
		return new Archivos(
			Server::get(IDBConnection::class),
			Server::get(IRootFolder::class),
			$this->sessionOf($uid),
			Server::get(ITimeFactory::class),
			Server::get(ITempManager::class),
			Server::get(QuestionMapper::class),
		);
	}

	/**
	 * Preguntas and tableros as $uid saves and reads them. The session is the
	 * one thing stubbed: who administers Estadística is the instance's own
	 * answer (its admin group and its delegations). A new instance per call, so
	 * that answer is asked afresh.
	 */
	final protected function savedFor(string $uid): SavedContent {
		return new SavedContent(
			Server::get(QuestionMapper::class),
			Server::get(DashboardMapper::class),
			$this->sessionOf($uid),
			Server::get(IUserManager::class),
			Server::get(IGroupManager::class),
			Server::get(IManager::class),
			Server::get(ITimeFactory::class),
			Server::get(YearWindow::class),
		);
	}

	/** A local file put in $uid's Files as $name, for dropsFor() to be handed. The caller deletes it. */
	final protected function putInFiles(string $uid, string $name, string $local): void {
		Server::get(IRootFolder::class)->getUserFolder($uid)->newFile($name, fopen($local, 'rb'));
	}

	/**
	 * Writes a key exactly the way the suite's provisioner does: `occ config:app:set`
	 * with no --type, which stores VALUE_MIXED (core SetConfig, "VALUE_MIXED as
	 * default"). Through occ itself, because OCP's IAppConfig has no mixed
	 * setter, and an app that only read keys it had typed itself would pass a
	 * setValueString test and fail on every provisioned install. The in-process
	 * cache is then reloaded, so the read that follows sees what occ wrote.
	 */
	final protected function provision(string $key, string $value): void {
		$config = $this->appConfig();
		if (!array_key_exists($key, $this->restore)) {
			$this->restore[$key] = $config->hasKey(Application::APP_ID, $key)
				? (string)$config->getDetails(Application::APP_ID, $key)['value']
				: null;
		}
		$this->occ('config:app:set', Application::APP_ID, $key, '--value=' . $value);
		$config->clearCache(true);
	}

	protected function tearDown(): void {
		array_map('unlink', array_filter($this->temporary, 'is_file'));
		foreach ($this->restore as $key => $value) {
			if ($value === null) {
				$this->occ('config:app:delete', Application::APP_ID, $key);
			} else {
				$this->occ('config:app:set', Application::APP_ID, $key, '--value=' . $value);
			}
		}
		if ($this->restore !== []) {
			$this->appConfig()->clearCache(true);
		}
		$this->restore = [];
		parent::tearDown();
	}

	final protected function sessionOf(string $uid): IUserSession {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}

	/**
	 * The instance's occ, as www-data runs it; a failure fails the test with occ's own output.
	 *
	 * @return list<string> what it printed, line by line
	 */
	final protected function occ(string ...$arguments): array {
		exec(
			'php ' . escapeshellarg(self::OCC) . ' ' . implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>&1',
			$output,
			$status,
		);
		self::assertSame(0, $status, 'occ ' . implode(' ', $arguments) . ' failed: ' . implode("\n", $output));

		return $output;
	}
}
