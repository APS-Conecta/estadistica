<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Form\FormCheck;
use OCA\Estadistica\Form\FormVersions;
use OCA\Estadistica\Form\HandLoad;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IRootFolder;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IConfig;
use OCP\ITempManager;
use OCP\IUser;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;

/**
 * The daily look for new versiones de formulario (docs/adr/0012), against the
 * instance's real app data and app config. DEIS is a fake server that answers
 * HEAD, If-None-Match and Range as repositoriodeis.minsal.cl does; no test
 * calls DEIS. The files are DEIS's own blank 2027 forms and diccionarios; a
 * version DEIS has not published is a temporary copy of the Serie D pair with
 * its NOMBRE rewritten.
 */
final class FormVersionsTest extends RemTestCase {
	private const FOLDER = 'https://repositoriodeis.minsal.cl/ContenidoSitioWeb2020/REM/2027/SERIE/';

	private const OFFICIAL = ['SA_27_V1.0', 'SBM_27_V1.0', 'SBS_27_V1.0', 'SD_27_V1.0', 'SP_27_V1.0'];

	/** @var list<string> names the fake page links */
	private array $links = [];

	/** @var array<string, string> file name → local path: what the fake repository publishes */
	private array $files = [];

	/** @var array<string, int> file name → the Content-Length it claims instead of its own */
	private array $claimed = [];

	/** @var list<array{string, string}> method and file name (or PAGE) of every request */
	private array $requests = [];

	private string $pagePrefix = '';

	private bool $pageDown = false;

	private bool $rangesDown = false;

	/** Who chooses the files by hand, and whose Files they are read from: a new account per test. */
	private ?IUser $person = null;

	protected function setUp(): void {
		parent::setUp();
		$this->forgetAll();
		foreach (self::OFFICIAL as $name) {
			$this->publish($name, self::official('form', $name), self::official('dictionary', $name));
		}
	}

	protected function tearDown(): void {
		$this->person?->delete();
		$this->person = null;
		$this->forgetAll();
		parent::tearDown();
	}

	private function forgetAll(): void {
		$this->forgetFormVersions();
		$this->appConfig()->deleteKey(Application::APP_ID, FormCheck::KEY_FAILURES);
		$this->appConfig()->deleteKey(Application::APP_ID, FormCheck::KEY_ERROR);
		$this->appConfig()->deleteKey(Application::APP_ID, 'form_checked_at');
	}

	/** Links $name on the page; a null path is a file the repository does not publish. */
	private function publish(string $name, ?string $form, ?string $dictionary): void {
		$this->links[] = $name;
		foreach ([FormVersions::formFile($name) => $form, FormVersions::dictionaryFile($name) => $dictionary] as $file => $path) {
			if ($path !== null) {
				$this->files[$file] = $path;
			}
		}
	}

	/** Every row of its D15 sheet (the second in the workbook) one lower. */
	private function shifted(string $path): string {
		return $this->copy($path, static fn (string $part, string $xml): string => $part !== 'xl/worksheets/sheet2.xml' ? $xml : (string)preg_replace_callback(
			'/(<(?:row|c) r="[A-Z]*)(\d+)"/',
			static fn (array $match): string => $match[1] . ((int)$match[2] + 1) . '"',
			$xml,
		));
	}

	private function formCheck(?LoggerInterface $logger = null, ?ITimeFactory $time = null): FormCheck {
		return new FormCheck(
			$this->clients(),
			$this->appConfig(),
			Server::get(DeisRepository::class),
			Server::get(FormVersions::class),
			Server::get(ITempManager::class),
			$logger ?? Server::get(LoggerInterface::class),
			Server::get(IAppManager::class),
			// Stopped, so two looks leave the same status.
			$time ?? $this->clockAt(1_700_000_000),
			$logger === null ? Server::get(Catalog::class) : new Catalog($this->db(), Server::get(ITempManager::class), Server::get(ITimeFactory::class), $logger, Server::get(FormVersions::class)),
		);
	}

	/** What each warning names as its $key, in order. */
	private static function logger(string $key): AbstractLogger {
		return new class($key) extends AbstractLogger {
			/** @var list<string> */
			public array $warned = [];

			public function __construct(
				private string $key,
			) {
			}

			public function log($level, string|\Stringable $message, array $context = []): void {
				if ($level === LogLevel::WARNING) {
					$this->warned[] = (string)($context[$this->key] ?? '');
				}
			}
		};
	}

	private function check(): void {
		$this->formCheck()->check();
	}

	/** @return array{inUse: list<array{serie: string, name: ?string, since: ?int}>, failures: list<array{name: string, reason: string}>, error: ?string, checked: ?int} */
	private function formStatus(): array {
		return $this->formCheck()->status();
	}

	/** @return array<string, ?string> serie → the version in use */
	private function inUse(): array {
		return array_column($this->formStatus()['inUse'], 'name', 'serie');
	}

	/** @return list<string> the files downloaded, in order */
	private function downloads(): array {
		return array_column(array_filter($this->requests, static fn (array $r): bool => $r[0] === 'get' && $r[1] !== 'PAGE'), 1);
	}

	public function testTheFiveOfficialPairsOf2027ComeIntoUseKeptAsPublishedWithTheirChecksums(): void {
		// An older form whose diccionario travels in the yearly zip instead.
		$this->publish('SA_26_V1.2', self::official('form', 'SA_27_V1.0'), null);

		$this->check();

		self::assertSame(['A' => 'SA_27_V1.0', 'BM' => 'SBM_27_V1.0', 'BS' => 'SBS_27_V1.0', 'D' => 'SD_27_V1.0', 'P' => 'SP_27_V1.0'], $this->inUse());
		self::assertSame([], $this->formStatus()['failures'], 'a version older than the one in use is not a failure to show');
		self::assertNull($this->formStatus()['error']);

		foreach (self::OFFICIAL as $name) {
			$this->assertKeptAsPublished($name);
		}
	}

	/** @return array{?string, int} the código and the year of the first row that «mapas de activos comunitarios» finds: only the 2027 form has it */
	private static function found(): array {
		$row = Server::get(RemController::class)->buscar('mapas de activos comunitarios')->getData()['filas'][0];

		return [$row['codigo'], $row['anio']];
	}

	/** @return array<string, array{callable(self): mixed}> */
	public static function waysIn(): array {
		$pair = [self::official('form', 'SP_27_V1.0'), self::official('dictionary', 'SP_27_V1.0')];

		return [
			'taken by the daily check' => [static fn (self $test) => $test->check()],
			'chosen by hand' => [static fn (self $test) => $test->byHand('SP_27_V1.0', ...$pair)],
			'held before the check, and never read' => [static function (self $test) use ($pair): void {
				Server::get(FormVersions::class)->add('SP_27_V1.0', ...$pair);
				$test->check();
			}],
		];
	}

	#[DataProvider('waysIn')]
	public function testAVersionIsSearchedWithNobodyOpeningItsYear(callable $comesIn): void {
		self::loadP();
		self::assertNotSame(2027, self::found()[1]);

		$comesIn($this);

		self::assertSame(['P7201110', 2027], self::found());
	}

	public function testAHeldVersionThatCannotBeReadIsLoggedAndStopsNoOther(): void {
		Server::get(FormVersions::class)->add('SD_27_V1.0', self::official('form', 'SD_27_V1.0'), self::official('dictionary', 'SD_27_V1.0'));
		Server::get(IAppDataFactory::class)->get(Application::APP_ID)->getFolder('form-SD_27_V1.0')->getFile(FormVersions::dictionaryFile('SD_27_V1.0'))->putContent('not a workbook');
		$logger = self::logger('serie');

		$this->formCheck($logger)->check();

		self::assertSame(['D'], $logger->warned);
		self::assertSame(['P7201110', 2027], self::found());
		self::assertSame([], $this->formStatus()['failures']);
	}

	/** @return array<string, array{string, string}> the case and what the reason says */
	public static function unusable(): array {
		return [
			'its diccionario is not out yet' => ['missing', 'El DEIS no publica DICCIONARIO CODIGOS SD_27_V1.1.xlsm.'],
			'its diccionario is of another version' => ['other', 'El diccionario publicado como SD_27_V1.1 dice ser SD_27_V1.0'],
			'its diccionario is shifted one row' => ['shifted', 'El diccionario no calza con el formulario: en la hoja D15'],
			'its diccionario inflates past its declared size' => ['past its size', 'no es una planilla Excel'],
			'its diccionario is not a REM form' => ['not REM', 'dice ser ninguna versión de un formulario REM'],
		];
	}

	#[DataProvider('unusable')]
	public function testAVersionThatCannotBeUsedSaysWhyAndTheEarlierOneStays(string $case, string $reason): void {
		$this->check();

		$dictionary = self::official('dictionary', 'SD_27_V1.0');
		$this->publish('SD_27_V1.1', $this->asVersion11(self::official('form', 'SD_27_V1.0')), match ($case) {
			'missing' => null,
			'other' => $dictionary,
			'shifted' => $this->shifted($this->asVersion11($dictionary)),
			'past its size' => $this->temporary[] = XlsxFixture::declaring($this->asVersion11($dictionary), 'xl/sharedStrings.xml', 0.5),
			'not REM' => $this->temporary[] = XlsxFixture::register([XlsxFixture::establishment(900001)]),
		});
		$this->check();

		self::assertSame('SD_27_V1.0', $this->inUse()['D']);
		$failures = $this->formStatus()['failures'];
		self::assertSame(['SD_27_V1.1'], array_column($failures, 'name'));
		self::assertStringContainsString($reason, $failures[0]['reason']);
		self::assertFalse(Server::get(FormVersions::class)->holds('SD_27_V1.1'));
	}

	public function testANewVersionIsAddedAndTheOneHeldIsKept(): void {
		$this->check();
		$this->publish('SD_27_V1.1', $this->asVersion11(self::official('form', 'SD_27_V1.0')), $this->asVersion11(self::official('dictionary', 'SD_27_V1.0')));

		$this->check();

		self::assertSame('SD_27_V1.1', $this->inUse()['D']);
		self::assertTrue(Server::get(FormVersions::class)->holds('SD_27_V1.0'));
		// Held: whatever is handed in under its name changes nothing.
		Server::get(FormVersions::class)->add('SD_27_V1.0', self::official('form', 'SP_27_V1.0'), self::official('dictionary', 'SP_27_V1.0'));
		self::assertSame(
			hash_file('sha256', self::official('form', 'SD_27_V1.0')),
			hash('sha256', Server::get(IAppDataFactory::class)->get(Application::APP_ID)->getFolder('form-SD_27_V1.0')->getFile('SD_27_V1.0.xlsm')->getContent()),
		);
	}

	public function testTwoChecksWithNothingNewDownloadNoFile(): void {
		$this->publish('SD_27_V1.1', $this->asVersion11(self::official('form', 'SD_27_V1.0')), self::official('dictionary', 'SD_27_V1.0'));
		$this->publish('SD_27_V1.2', self::official('form', 'SD_27_V1.0'), null);
		$this->check();
		$first = $this->formStatus();
		$this->requests = [];

		$this->check();
		$this->check();

		self::assertSame([], $this->downloads());
		self::assertSame($first, $this->formStatus(), 'what failed is still said');
	}

	public function testARefusedPairIsDownloadedAgainOnceOneOfItsFilesChanges(): void {
		$dictionary = $this->asVersion11(self::official('dictionary', 'SD_27_V1.0'));
		$this->publish('SD_27_V1.1', $this->asVersion11(self::official('form', 'SD_27_V1.0')), $this->shifted($dictionary));
		$this->check();
		$this->requests = [];

		$this->files[FormVersions::dictionaryFile('SD_27_V1.1')] = $dictionary;
		$this->check();

		self::assertContains(FormVersions::dictionaryFile('SD_27_V1.1'), $this->downloads());
		self::assertSame('SD_27_V1.1', $this->inUse()['D']);
	}

	public function testAPairRefusedByAnotherAppVersionIsJudgedAgain(): void {
		$form = $this->asVersion11(self::official('form', 'SD_27_V1.0'));
		$dictionary = $this->asVersion11(self::official('dictionary', 'SD_27_V1.0'));
		$this->publish('SD_27_V1.1', $form, $dictionary);
		$this->appConfig()->setValueArray(Application::APP_ID, FormCheck::KEY_FAILURES, ['SD_27_V1.1' => [
			'reason' => 'Lo rechazó la versión anterior.',
			'form' => '"' . hash_file('crc32b', $form) . '"',
			'dictionary' => '"' . hash_file('crc32b', $dictionary) . '"',
			'app' => '0.0.0',
		]]);

		$this->check();

		self::assertContains(FormVersions::formFile('SD_27_V1.1'), $this->downloads());
		self::assertContains(FormVersions::dictionaryFile('SD_27_V1.1'), $this->downloads());
		self::assertSame('SD_27_V1.1', $this->inUse()['D']);
		self::assertSame([], $this->formStatus()['failures']);
	}

	/** #286: row 13 of D15 writes «COL01» in every column, so it has none to tell its text from its figures: the version is taken. */
	public function testARowWhoseEveryColumnIsLeftOutRefusesNoVersion(): void {
		$dictionary = $this->copy($this->asVersion11(self::official('dictionary', 'SD_27_V1.0')), static fn (string $part, string $xml): string => $part !== 'xl/worksheets/sheet2.xml' ? $xml : (string)preg_replace_callback(
			'#<row r="13".*?</row>#s',
			// Its «COL01» to «COL13» are the shared strings 176 to 188.
			static fn (array $row): string => (string)preg_replace('#<v>1(7[6-9]|8[0-8])</v>#', '<v>176</v>', $row[0]),
			$xml,
		));
		$this->publish('SD_27_V1.1', $this->asVersion11(self::official('form', 'SD_27_V1.0')), $dictionary);

		$this->check();

		self::assertSame([], $this->formStatus()['failures']);
		self::assertSame('SD_27_V1.1', $this->inUse()['D']);
	}

	public function testARefusalIsLoggedOnceWhileItsReasonStaysTheSame(): void {
		$this->publish('SD_27_V1.2', self::official('form', 'SD_27_V1.0'), null);
		$logger = self::logger('name');

		$this->formCheck($logger)->check();
		self::assertSame(['SD_27_V1.2'], $logger->warned);
		$logger->warned = [];
		$this->formCheck($logger)->check();

		self::assertSame([], $logger->warned);
		self::assertSame(['SD_27_V1.2'], array_column($this->formStatus()['failures'], 'name'));
	}

	public function testADownloadThatFailsIsTriedAgainAtTheNextCheck(): void {
		$this->rangesDown = true;
		$this->check();
		self::assertNull($this->inUse()['D']);
		self::assertContains('SD_27_V1.0', array_column($this->formStatus()['failures'], 'name'));

		$this->rangesDown = false;
		$this->check();

		self::assertSame('SD_27_V1.0', $this->inUse()['D']);
		self::assertSame([], $this->formStatus()['failures']);
	}

	public function testAFileOver64MegabytesIsNotDownloaded(): void {
		$this->claimed[FormVersions::formFile('SD_27_V1.0')] = 64 * 1024 * 1024 + 1;
		$this->claimed[FormVersions::formFile('SP_27_V1.0')] = 64 * 1024 * 1024;

		$this->check();

		self::assertNotContains(FormVersions::formFile('SD_27_V1.0'), $this->downloads());
		self::assertContains(FormVersions::formFile('SP_27_V1.0'), $this->downloads());
		self::assertStringContainsString('más de 64 MB', array_column($this->formStatus()['failures'], 'reason', 'name')['SD_27_V1.0']);
	}

	/** @return array<string, array{bool, string, string}> */
	public static function unreadablePages(): array {
		return [
			'it does not answer' => [true, '', 'No se pudo leer la página del REM del DEIS.'],
			'its links are past 4 MB' => [false, str_repeat(' ', 4 * 1024 * 1024), 'no trae enlaces a formularios'],
		];
	}

	#[DataProvider('unreadablePages')]
	public function testAPageThatCannotBeReadIsSaid(bool $down, string $prefix, string $error): void {
		$this->pageDown = $down;
		$this->pagePrefix = $prefix;

		$this->check();

		self::assertStringContainsString($error, (string)$this->formStatus()['error']);
		self::assertSame([], $this->downloads());
	}

	public function testAnInstallWithoutInternetMakesNoCall(): void {
		$this->withoutInternet($this->check(...));

		self::assertSame([], $this->requests);
	}

	public function testTheStatusSaysWhenDeisWasLastLookedAt(): void {
		self::assertNull($this->formStatus()['checked']);

		$this->formCheck(time: $this->clockAt(1_800_000_000))->check();
		self::assertSame(1_800_000_000, $this->formStatus()['checked']);

		$this->pageDown = true;
		$this->formCheck(time: $this->clockAt(1_800_086_400))->check();
		self::assertSame(1_800_086_400, $this->formStatus()['checked'], 'a look that failed is a look');
	}

	public function testAnInstallWithoutInternetTakesItsFiveFormsFromFilesAlone(): void {
		$this->withoutInternet(function (): void {
			$this->check();
			self::assertSame([null], array_values(array_unique($this->inUse())), 'it starts with none');

			foreach (self::OFFICIAL as $name) {
				self::assertSame(['name' => $name, 'added' => true], $this->byHand($name, self::official('form', $name), self::official('dictionary', $name)));
			}
		});

		self::assertSame([], $this->requests);
		self::assertSame(['A' => 'SA_27_V1.0', 'BM' => 'SBM_27_V1.0', 'BS' => 'SBS_27_V1.0', 'D' => 'SD_27_V1.0', 'P' => 'SP_27_V1.0'], $this->inUse());
		$this->assertKeptAsPublished('SD_27_V1.0');
	}

	public function testAVersionAlreadyHeldIsNotReplacedByHand(): void {
		$this->byHand('SD_27_V1.0', self::official('form', 'SD_27_V1.0'), self::official('dictionary', 'SD_27_V1.0'));

		// Another pair under the same names.
		self::assertSame(['name' => 'SD_27_V1.0', 'added' => false], $this->byHand('SD_27_V1.0', self::official('form', 'SP_27_V1.0'), self::official('dictionary', 'SP_27_V1.0')));

		$this->assertKeptAsPublished('SD_27_V1.0');
	}

	/** @return array<string, array{string, string}> the case and what the reason says */
	public static function refusedByHand(): array {
		return [
			'its diccionario is of another version' => ['other', 'El diccionario publicado como SD_27_V1.1 dice ser SD_27_V1.0'],
			'its diccionario is shifted one row' => ['shifted', 'El diccionario no calza con el formulario: en la hoja D15'],
			'its form says another version than its name' => ['misnamed', 'El formulario publicado como SD_27_V1.1 dice ser SD_27_V1.0'],
			'its form inflates past its declared size' => ['past its size', 'no es una planilla Excel'],
			'its diccionario is not a workbook' => ['not a workbook', 'no es una planilla Excel'],
			'its form was renamed' => ['renamed', 'El formulario debe conservar el nombre con que lo publica el DEIS'],
		];
	}

	#[DataProvider('refusedByHand')]
	public function testARefusedPairChosenByHandSaysWhyAndStoresNothing(string $case, string $reason): void {
		$form = $this->asVersion11(self::official('form', 'SD_27_V1.0'));
		$dictionary = $this->asVersion11(self::official('dictionary', 'SD_27_V1.0'));
		$name = 'SD_27_V1.1';
		$as = match ($case) {
			'misnamed' => ['form' => self::official('form', 'SD_27_V1.0')],
			'other' => ['dictionary' => self::official('dictionary', 'SD_27_V1.0')],
			'shifted' => ['dictionary' => $this->shifted($dictionary)],
			'past its size' => ['form' => $this->temporary[] = XlsxFixture::declaring($form, 'xl/sharedStrings.xml', 0.5)],
			'not a workbook' => ['dictionary' => __FILE__],
			'renamed' => [],
		};

		try {
			$this->byHand($name, $as['form'] ?? $form, $as['dictionary'] ?? $dictionary, $case === 'renamed' ? 'SD_27_V1.1 (1).xlsm' : null);
			self::fail('the pair was taken');
		} catch (RefusedException $e) {
			self::assertStringContainsString($reason, $e->getMessage());
		}

		self::assertFalse(Server::get(FormVersions::class)->holds($name));
		$folder = 'form-' . $name;
		$appData = Server::get(IAppDataFactory::class)->get(Application::APP_ID);
		foreach ($appData->getDirectoryListing() as $held) {
			if ($held->getName() === $folder) {
				self::assertSame([], $held->getDirectoryListing(), 'neither the form nor the diccionario is stored');
			}
		}
	}

	/** @return array<string, array{int, string}> */
	public static function sizes(): array {
		return [
			// Read, and then found not to be a workbook.
			'64 MB' => [64 * 1024 * 1024, 'no es una planilla Excel'],
			'a byte over' => [64 * 1024 * 1024 + 1, 'El archivo pesa más de 64 MB'],
		];
	}

	#[DataProvider('sizes')]
	public function testAFileChosenByHandIsReadUpTo64Mb(int $size, string $reason): void {
		$big = $this->temporary[] = (string)tempnam(sys_get_temp_dir(), 'form');
		$handle = fopen($big, 'wb');
		ftruncate($handle, $size);
		fclose($handle);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage($reason);

		$this->byHand('SD_27_V1.0', $big, self::official('dictionary', 'SD_27_V1.0'));
	}

	public function testOnlyTheChoosersOwnFilesAreRead(): void {
		$other = self::newUser('forms-other-' . bin2hex(random_bytes(4)));
		$form = FormVersions::formFile('SD_27_V1.0');
		$dictionary = FormVersions::dictionaryFile('SD_27_V1.0');
		try {
			$this->putInFiles($other->getUID(), $form, self::official('form', 'SD_27_V1.0'));
			$this->putInFiles($other->getUID(), $dictionary, self::official('dictionary', 'SD_27_V1.0'));

			foreach (['/', '/../../' . $other->getUID() . '/files/'] as $prefix) {
				try {
					$this->handLoad()->load($prefix . $form, $prefix . $dictionary);
					self::fail("another person's files were read through $prefix");
				} catch (RefusedException $e) {
					self::assertSame('No se encontró ese archivo en tus archivos de Nextcloud.', $e->getMessage());
				}
				self::assertFalse(Server::get(FormVersions::class)->holds('SD_27_V1.0'));
			}
		} finally {
			$other->delete();
		}
	}

	public function testAFolderChosenByHandIsNotAForm(): void {
		$uid = $this->byHandUser();
		$folder = FormVersions::formFile('SD_27_V1.0');
		$dictionary = FormVersions::dictionaryFile('SD_27_V1.0');
		Server::get(IRootFolder::class)->getUserFolder($uid)->newFolder($folder);
		$this->putInFiles($uid, $dictionary, self::official('dictionary', 'SD_27_V1.0'));

		try {
			$this->handLoad()->load('/' . $folder, '/' . $dictionary);
			self::fail('a folder was taken as the form');
		} catch (RefusedException $e) {
			self::assertSame('Eso es una carpeta, no un archivo.', $e->getMessage());
		}
		self::assertFalse(Server::get(FormVersions::class)->holds('SD_27_V1.0'));
	}

	/** Runs $run on the instance set as one without internet. */
	private function withoutInternet(callable $run): void {
		$config = Server::get(IConfig::class);
		$config->setSystemValue('has_internet_connection', false);
		try {
			$run();
		} finally {
			$config->deleteSystemValue('has_internet_connection');
		}
	}

	private function assertKeptAsPublished(string $name): void {
		$folder = Server::get(IAppDataFactory::class)->get(Application::APP_ID)->getFolder('form-' . $name);
		$sums = '';
		foreach (['form' => FormVersions::formFile($name), 'dictionary' => FormVersions::dictionaryFile($name)] as $kind => $file) {
			self::assertSame(hash_file('sha256', self::official($kind, $name)), hash('sha256', $folder->getFile($file)->getContent()), "$file is kept as published");
			$sums .= hash_file('sha256', self::official($kind, $name)) . '  ' . $file . "\n";
		}
		self::assertSame($sums, $folder->getFile('SHA256SUMS')->getContent());
	}

	private function byHandUser(): string {
		$this->person ??= self::newUser('forms-by-hand-' . bin2hex(random_bytes(4)));

		return $this->person->getUID();
	}

	private function handLoad(): HandLoad {
		return new HandLoad(Server::get(IRootFolder::class), $this->sessionOf($this->byHandUser()), Server::get(ITempManager::class), Server::get(FormVersions::class), Server::get(Catalog::class));
	}

	/**
	 * The pair put in the chooser's Files under DEIS's names for $name, and chosen there.
	 *
	 * @return array{name: string, added: bool}
	 */
	private function byHand(string $name, string $form, string $dictionary, ?string $formAs = null): array {
		$uid = $this->byHandUser();
		$files = Server::get(IRootFolder::class)->getUserFolder($uid);
		$paths = [];
		foreach ([[$formAs ?? FormVersions::formFile($name), $form], [FormVersions::dictionaryFile($name), $dictionary]] as [$file, $local]) {
			if ($files->nodeExists($file)) {
				$files->get($file)->delete();
			}
			$this->putInFiles($uid, $file, $local);
			$paths[] = '/' . $file;
		}

		return $this->handLoad()->load(...$paths);
	}

	private function clients(): IClientService {
		$client = $this->createStub(IClient::class);
		$client->method('head')->willReturnCallback(fn (string $url, array $options): IResponse => $this->serve('head', $url, $options));
		$client->method('get')->willReturnCallback(fn (string $url, array $options): IResponse => $this->serve('get', $url, $options));
		$client->method('getResponseFromThrowable')->willReturnCallback(
			fn (\Throwable $e): IResponse => $e->getCode() === 404 ? $this->response(404) : throw $e,
		);
		$clients = $this->createStub(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		return $clients;
	}

	/** @param array{headers: array<string, string>} $options */
	private function serve(string $method, string $url, array $options): IResponse {
		if ($url === FormCheck::PAGE) {
			$this->requests[] = [$method, 'PAGE'];
			if ($this->pageDown) {
				throw new RuntimeException('down');
			}
			$links = array_map(static fn (string $name): string => sprintf('<a href="%s%s">%s</a>', self::FOLDER, FormVersions::formFile($name), $name), $this->links);

			return $this->response(200, [], self::stream($this->pagePrefix . implode("\n", $links)));
		}

		self::assertStringStartsWith(self::FOLDER, $url);
		$file = rawurldecode(substr($url, strlen(self::FOLDER)));
		$this->requests[] = [$method, $file];
		$path = $this->files[$file] ?? throw new RuntimeException('not found', 404);
		$etag = '"' . hash_file('crc32b', $path) . '"';
		$size = $this->claimed[$file] ?? (int)filesize($path);

		if ($method === 'head') {
			return ($options['headers']['If-None-Match'] ?? '') === $etag
				? $this->response(304)
				: $this->response(200, ['Content-Length' => (string)$size, 'ETag' => $etag]);
		}

		if ($this->rangesDown) {
			throw new RuntimeException('down');
		}
		preg_match('/^bytes=(\d+)-(\d+)$/', $options['headers']['Range'], $range);
		$body = self::stream((string)file_get_contents($path, offset: (int)$range[1], length: (int)$range[2] - (int)$range[1] + 1));

		return $this->response(206, ['Content-Range' => "bytes $range[1]-$range[2]/$size"], $body);
	}

	/**
	 * A streamed body, as the real client hands one over.
	 *
	 * @return resource
	 */
	private static function stream(string $content) {
		$body = fopen('php://memory', 'w+b');
		fwrite($body, $content);
		rewind($body);

		return $body;
	}

	/**
	 * @param array<string, string> $headers
	 * @param resource|string $body
	 */
	private function response(int $status, array $headers = [], $body = ''): IResponse {
		$response = $this->createStub(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getHeader')->willReturnCallback(static fn (string $name): string => $headers[$name] ?? '');
		$response->method('getBody')->willReturn($body);

		return $response;
	}
}
