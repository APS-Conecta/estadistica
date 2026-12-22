<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Form\FormCheck;
use OCA\Estadistica\Form\FormVersions;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\App\IAppManager;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IConfig;
use OCP\ITempManager;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use ZipArchive;

/**
 * The daily look for new versiones de formulario (docs/adr/0012), against the
 * instance's real app data and app config. DEIS is a fake server that answers
 * HEAD, If-None-Match and Range as repositoriodeis.minsal.cl does; no test
 * calls DEIS. The files are DEIS's own blank 2027 forms and diccionarios; a
 * version DEIS has not published is a temporary copy of the Serie D pair with
 * its NOMBRE rewritten.
 */
final class FormVersionsTest extends IntegrationTestCase {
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

	/** @var list<string> */
	private array $temporary = [];

	protected function setUp(): void {
		parent::setUp();
		$this->forgetAll();
		foreach (self::OFFICIAL as $name) {
			$this->publish($name, self::official('form', $name), self::official('dictionary', $name));
		}
	}

	protected function tearDown(): void {
		$this->forgetAll();
		array_map('unlink', array_filter($this->temporary, 'is_file'));
		parent::tearDown();
	}

	private function forgetAll(): void {
		foreach (Server::get(IAppDataFactory::class)->get(Application::APP_ID)->getDirectoryListing() as $folder) {
			if (str_starts_with($folder->getName(), 'form-')) {
				// The files alone: app data remembers a folder it has handed out.
				foreach ($folder->getDirectoryListing() as $file) {
					$file->delete();
				}
			}
		}
		$this->appConfig()->deleteKey(Application::APP_ID, FormCheck::KEY_FAILURES);
		$this->appConfig()->deleteKey(Application::APP_ID, FormCheck::KEY_ERROR);
	}

	private static function official(string $kind, string $name): string {
		return $kind === 'form'
			? __DIR__ . '/../fixtures/deis-2027/' . FormVersions::formFile($name)
			: __DIR__ . '/../fixtures/dicc27/' . FormVersions::dictionaryFile($name);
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

	/** A temporary copy of $path with $edit applied to each part it names. */
	private function copy(string $path, callable $edit): string {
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
	private function asVersion11(string $path): string {
		return $this->copy($path, static fn (string $part, string $xml): string => str_replace('Versión 1.0: Febrero 2027', 'Versión 1.1: Marzo 2027', $xml));
	}

	/** Every row of its D15 sheet (the second in the workbook) one lower. */
	private function shifted(string $path): string {
		return $this->copy($path, static fn (string $part, string $xml): string => $part !== 'xl/worksheets/sheet2.xml' ? $xml : (string)preg_replace_callback(
			'/(<(?:row|c) r="[A-Z]*)(\d+)"/',
			static fn (array $match): string => $match[1] . ((int)$match[2] + 1) . '"',
			$xml,
		));
	}

	private function formCheck(?LoggerInterface $logger = null): FormCheck {
		return new FormCheck(
			$this->clients(),
			$this->appConfig(),
			Server::get(DeisRepository::class),
			Server::get(FormVersions::class),
			Server::get(ITempManager::class),
			$logger ?? Server::get(LoggerInterface::class),
			Server::get(IAppManager::class),
		);
	}

	private function check(): void {
		$this->formCheck()->check();
	}

	/** @return array{inUse: list<array{serie: string, name: ?string, since: ?int}>, failures: list<array{name: string, reason: string}>, error: ?string} */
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

		$appData = Server::get(IAppDataFactory::class)->get(Application::APP_ID);
		foreach (self::OFFICIAL as $name) {
			$folder = $appData->getFolder('form-' . $name);
			$sums = '';
			foreach (['form' => FormVersions::formFile($name), 'dictionary' => FormVersions::dictionaryFile($name)] as $kind => $file) {
				self::assertSame(hash_file('sha256', self::official($kind, $name)), hash('sha256', $folder->getFile($file)->getContent()), "$file is kept as published");
				$sums .= hash_file('sha256', self::official($kind, $name)) . '  ' . $file . "\n";
			}
			self::assertSame($sums, $folder->getFile('SHA256SUMS')->getContent());
		}
	}

	/** @return array<string, array{string, string}> the case and what the reason says */
	public static function unusable(): array {
		return [
			'its diccionario is not out yet' => ['missing', 'El DEIS no publica DICCIONARIO CODIGOS SD_27_V1.1.xlsm.'],
			'its diccionario is of another version' => ['other', 'El diccionario publicado como SD_27_V1.1 dice ser SD_27_V1.0'],
			'its diccionario is shifted one row' => ['shifted', 'El diccionario no calza con el formulario: en la hoja D15'],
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

	public function testARefusalIsLoggedOnceWhileItsReasonStaysTheSame(): void {
		$this->publish('SD_27_V1.2', self::official('form', 'SD_27_V1.0'), null);
		$logger = new class extends AbstractLogger {
			/** @var list<string> the version each warning names */
			public array $warned = [];

			public function log($level, string|\Stringable $message, array $context = []): void {
				if ($level === LogLevel::WARNING) {
					$this->warned[] = (string)($context['name'] ?? '');
				}
			}
		};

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
		$config = Server::get(IConfig::class);
		$config->setSystemValue('has_internet_connection', false);
		try {
			$this->check();
		} finally {
			$config->deleteSystemValue('has_internet_connection');
		}

		self::assertSame([], $this->requests);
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
