<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\BackgroundJob\PlanillaJob;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Exception\ForbiddenException;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Form\FormVersions;
use OCA\Estadistica\Notification\Notifier;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Rem\ZipDirectory;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\TeamFolder;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use OCA\Notifications\Handler;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Events\InvalidateMountCacheEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\ISetupManager;
use OCP\Files\Mount\IMountManager;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerInterface;
use ZipArchive;

/**
 * The planilla folders, the team folder «REM» and the chosen one, against the
 * instance's real Files and PostgreSQL: read by the job's scan, each file's
 * state, and the figures stored apart from DEIS's (docs/adr/0010). The forms are XlsxFixture's, in
 * DEIS's 2026 Serie A layout, dated 2096: that year belongs to this test, and
 * its diccionario is stored the way a REM load stores it (Catalog::load). The
 * versiones de formulario tests fill temporary copies of DEIS's blank 2027 forms.
 *
 * The user is `admin`, the only account compose.dev.yaml creates.
 */
final class PlanillasTest extends IntegrationTestCase {
	private const UID = 'admin';

	private const FOLDER = 'estadistica-planillas-test';

	private const YEAR = 2096;

	private Folder $folder;

	/** The id of the team folder «REM» a test created, to delete it. */
	private ?string $teamFolder = null;

	protected function setUp(): void {
		parent::setUp();
		$this->provision(EstablishmentConfig::KEY_DEIS, '900001');

		$this->forgetFormVersions();
		$this->loadZipDictionary('1.2');

		$this->folder = Server::get(IRootFolder::class)->getUserFolder(self::UID)->newFolder(self::FOLDER);
		$this->planillas()->choose('/' . self::FOLDER);
	}

	protected function tearDown(): void {
		$this->folder->delete();
		if ($this->teamFolder !== null) {
			$this->occ('groupfolders:delete', $this->teamFolder, '--force');
		}
		$this->appConfig()->deleteKey(Application::APP_ID, Planillas::KEY_OWNER);
		$this->appConfig()->deleteKey(Application::APP_ID, Planillas::KEY_FOLDER);
		$this->appConfig()->deleteKey(Application::APP_ID, Planillas::KEY_UNREPORTED);
		// No folder: the scan forgets every planilla it read.
		$this->planillas()->scan();
		Server::get(IUserSession::class)->setUser(null);
		Server::get(IJobList::class)->remove(PlanillaJob::class);
		$this->db()->executeStatement('DELETE FROM *PREFIX*estadistica_planilla_save');
		Server::get(INotificationManager::class)->markProcessed(Server::get(INotificationManager::class)->createNotification()->setApp(Application::APP_ID));
		foreach (['estadistica_code', 'estadistica_hoja', 'estadistica_dictionary', 'estadistica_rem'] as $table) {
			$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = ?", [self::YEAR]);
		}
		$this->forgetFormVersions();
		XlsxFixture::cleanup();
		ZipFixture::cleanup();
		parent::tearDown();
	}

	/** The 2096 Serie A diccionario of version $version, as the yearly zip brings it. */
	private function loadZipDictionary(string $version): void {
		$name = 'Diccionarios/DICCIONARIO CODIGOS SA_26_V' . $version . '.xlsm';
		$range = new LocalRange(ZipFixture::zip([$name => (string)file_get_contents(XlsxFixture::dictionary2026('A'))]));
		Server::get(Catalog::class)->load($range, ZipDirectory::read($range), self::YEAR, 'A');
	}

	private function planillas(): Planillas {
		return $this->planillasFor(self::UID);
	}

	/**
	 * A 2096 form of this establishment, saved in $folder (the chosen one by default) as $name at $mtime.
	 *
	 * @param array<string, array<int, int|array{string, int}>> $figures a figure, or a formula and the value it shows
	 * @param array<string, int|string|null> $nombre
	 */
	private function save(string $name, array $figures, int $mtime, array $nombre = [], ?Folder $folder = null): File {
		return $this->put($name, XlsxFixture::form2026('A', $figures, ['B7' => self::YEAR, ...$nombre]), $mtime, $folder);
	}

	/** The workbook at $path, saved in $folder (the chosen one by default) as $name at $mtime. */
	private function put(string $name, string $path, int $mtime, ?Folder $folder = null): File {
		$folder ??= $this->folder;
		$file = $folder->nodeExists($name) ? $folder->get($name) : $folder->newFile($name);
		self::assertInstanceOf(File::class, $file);
		$file->putContent((string)file_get_contents($path));
		$file->touch($mtime);

		return $file;
	}

	/** @return list<array{string, string, ?string, ?int}> each file's name, state, serie and month, as the section lists them */
	private function states(): array {
		return array_map(
			static fn (array $file): array => [$file['name'], $file['state'], $file['serie'], $file['mes']],
			$this->planillas()->status()['files'],
		);
	}

	/** @return array<string, list<?string>> the stored figures of $file: código → col01…col03 */
	private function figures(File $file): array {
		$rows = $this->db()->executeQuery(
			'SELECT codigo, col01, col02, col03 FROM *PREFIX*estadistica_planilla_rem WHERE file_id = ? ORDER BY codigo',
			[$file->getId()],
		)->fetchAll();

		return array_combine(array_column($rows, 'codigo'), array_map(
			static fn (array $row): array => [$row['col01'], $row['col02'], $row['col03']],
			$rows,
		));
	}

	/** The suite's team folder «REM», as its Provisionador creates it, as `admin`, a member, reaches it. */
	private function teamFolder(): Folder {
		$this->teamFolder = trim(implode('', $this->occ('groupfolders:create', TeamFolder::MOUNT_POINT)));
		$this->occ('groupfolders:group', $this->teamFolder, 'admin', 'read', 'write', 'delete');

		return $this->rereadTeamFolder();
	}

	/** The team folder «REM» once occ, which ran in another process, has changed it. */
	private function rereadTeamFolder(): Folder {
		// This process must read the person's mounts again.
		Server::get(IEventDispatcher::class)->dispatchTyped(new InvalidateMountCacheEvent(null));
		Server::get(ISetupManager::class)->tearDown();
		$folder = Server::get(IRootFolder::class)->getUserFolder(self::UID)->get(TeamFolder::MOUNT_POINT);
		self::assertInstanceOf(Folder::class, $folder);
		// An older handle of the chosen folder belongs to the mounts just torn down.
		$chosen = Server::get(IRootFolder::class)->getUserFolder(self::UID)->get(self::FOLDER);
		self::assertInstanceOf(Folder::class, $chosen);
		$this->folder = $chosen;

		return $folder;
	}

	public function testThePlanillasOfTheTeamFolderAndOfTheChosenOneAreReadAtAnyDepth(): void {
		$serie = $this->planillas()->serieFolder($this->teamFolder(), self::YEAR, 'A');
		$this->save('marzo.xlsm', ['01010101' => [1 => 5]], 1790000000, folder: $serie);
		$this->save('abril.xlsm', ['01010101' => [1 => 6]], 1790000000, ['B6' => 'ABRIL']);
		$older = $this->planillas()->serieFolder($this->folder, self::YEAR, 'A');
		$this->save('mayo.xlsm', ['01010101' => [1 => 7]], 1790000000, ['B6' => 'MAYO'], $older);

		$this->planillas()->scan();

		self::assertSame([['mayo.xlsm', 'leido', 'A', 5], ['abril.xlsm', 'leido', 'A', 4], ['marzo.xlsm', 'leido', 'A', 3]], $this->states());
		self::assertSame('/' . self::FOLDER, $this->planillas()->status()['folder']);
	}

	public function testAChosenFolderThatIsTheTeamFolderListsEachFileOnce(): void {
		$this->save('marzo.xlsm', ['01010101' => [1 => 5]], 1790000000, folder: $this->teamFolder());
		$this->planillas()->choose('/' . TeamFolder::MOUNT_POINT);

		$this->planillas()->scan();

		self::assertSame([['marzo.xlsm', 'leido', 'A', 3]], $this->states());
	}

	public function testTheTeamFolderIsStillReadWhenWhoeverChoseTheFolderIsDisabled(): void {
		$users = Server::get(IUserManager::class);
		$uid = 'estadistica-planillas-chooser';
		$chooser = $users->get($uid) ?? self::newUser($uid);
		try {
			Server::get(IRootFolder::class)->getUserFolder($uid)->newFolder('planillas');
			$this->planillasFor($uid)->choose('/planillas');
			$chooser->setEnabled(false);
			$this->save('marzo.xlsm', ['01010101' => [1 => 5]], 1790000000, folder: $this->teamFolder());

			$this->planillas()->scan();

			self::assertSame([['marzo.xlsm', 'leido', 'A', 3]], $this->states());
		} finally {
			$chooser->delete();
		}
	}

	public function testTheSubfoldersOfAYearAndSerieAreMadeOnce(): void {
		$made = $this->planillas()->serieFolder($this->folder, self::YEAR, 'BM');

		self::assertSame($made->getId(), $this->planillas()->serieFolder($this->folder, self::YEAR, 'BM')->getId());
		self::assertTrue($this->folder->nodeExists(self::YEAR . '/Serie BM'));

		$this->folder->newFile((string)(self::YEAR + 1), 'no es una carpeta');
		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('hay un archivo llamado «' . (self::YEAR + 1) . '»');
		$this->planillas()->serieFolder($this->folder, self::YEAR + 1, 'BM');
	}

	public function testThereIsNoTeamFolderWithoutTheAppOrWithoutOneNamedRem(): void {
		$this->teamFolder = trim(implode('', $this->occ('groupfolders:create', 'REM antiguo')));
		self::assertNull(Server::get(TeamFolder::class)->find(), 'another team folder is not the REM one');

		$off = $this->createStub(IAppManager::class);
		$off->method('isEnabledForAnyone')->willReturn(false);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');
		self::assertNull((new TeamFolder(
			$off,
			$container,
			Server::get(IRootFolder::class),
			Server::get(IMountManager::class),
			Server::get(IGroupManager::class),
			Server::get(IEventDispatcher::class),
		))->find());
	}

	/** The groups of the team folder «REM» as the Team folders app lists them: each one's permissions. */
	private function grants(): array {
		foreach (json_decode(implode('', $this->occ('groupfolders:list', '--output=json')), true) as $folder) {
			if ((string)$folder['id'] === $this->teamFolder) {
				$grants = array_map(static fn (array|int $grant): int => is_array($grant) ? $grant['permissions'] : $grant, $folder['groups_list'] ?? $folder['groups']);
				ksort($grants);

				return $grants;
			}
		}

		return [];
	}

	/** The team folder «REM» as $uid reaches it at their next request. */
	private function nextRequest(string $uid): Folder {
		Server::get(ISetupManager::class)->tearDown();
		$folder = Server::get(IRootFolder::class)->getUserFolder($uid)->get(TeamFolder::MOUNT_POINT);
		self::assertInstanceOf(Folder::class, $folder);

		return $folder;
	}

	public function testAChosenGroupFillsAndOnceTakenOutOnlyReadsAndNeverShares(): void {
		$this->teamFolder();
		$uid = 'estadistica-rem-llenador';
		$groups = Server::get(IGroupManager::class);
		$made = array_map($groups->createGroup(...), [TeamFolder::STAFF, 'role-jefe-some', 'estadistica-equipo', 'estadistica-a-mano', 'estadistica-lectura']);
		$person = Server::get(IUserManager::class)->get($uid) ?? self::newUser($uid);
		try {
			$groups->get(TeamFolder::STAFF)?->addUser($person);
			$groups->get('estadistica-equipo')?->addUser($person);
			$groups->get('estadistica-lectura')?->addUser($person);
			$this->occ('groupfolders:group', $this->teamFolder, 'estadistica-lectura', 'read', 'share');
			$this->occ('groupfolders:group', $this->teamFolder, 'estadistica-a-mano', 'read', 'write', 'share');
			$this->occ('groupfolders:group', $this->teamFolder, 'role-jefe-some', 'read', 'write', 'delete');
			$team = Server::get(TeamFolder::class);
			$fills = static fn (): array => array_column($team->choices() ?? [], 'fills', 'id');
			self::assertTrue($fills()['estadistica-a-mano'], 'a group added by hand is in the list');
			self::assertFalse($fills()['estadistica-equipo']);
			self::assertArrayNotHasKey(TeamFolder::STAFF, $fills());
			self::assertTrue($fills()['role-jefe-some'], 'Jefe/a de SOME is a group like the others');

			$team->choose(['estadistica-equipo', 'estadistica-a-mano', 'role-jefe-some']);

			self::assertTrue($fills()['estadistica-equipo']);
			self::assertSame(15, $this->grants()['role-jefe-some']);
			$folder = $this->nextRequest($uid);
			$file = $folder->newFile('llenada.xlsm', 'x');
			self::assertTrue($folder->isCreatable() && $file->isUpdateable() && $file->isDeletable());
			self::assertFalse($folder->isShareable(), 'the folder is not shared by whoever fills');
			self::assertFalse($file->isShareable(), 'nor is a file in it');
			self::assertSame(1, $this->grants()['estadistica-lectura'], 'added by hand with share, not chosen, it reads');

			$team->choose(['estadistica-a-mano']);

			$folder = $this->nextRequest($uid);
			$file = $folder->get('llenada.xlsm');
			self::assertTrue($file->isReadable());
			self::assertFalse($folder->isCreatable() || $file->isUpdateable() || $file->isDeletable());
			$grants = $this->grants();
			self::assertSame(1, $grants[TeamFolder::STAFF]);
			self::assertSame(1, $grants['role-jefe-some'], 'unticked, it reads');
			self::assertSame(15, $grants['estadistica-a-mano']);
			self::assertSame(1, $grants['estadistica-equipo'], 'taken out, it keeps reading');
		} finally {
			$person->delete();
			foreach ($made as $group) {
				$group?->delete();
			}
		}
	}

	public function testTheJefaturasTheRemPersonAndTheAdministratorsAlwaysFill(): void {
		$this->teamFolder();
		$groups = Server::get(IGroupManager::class);
		$made = array_map($groups->createGroup(...), array_diff([TeamFolder::STAFF, ...TeamFolder::ALWAYS], ['admin']));
		$people = [];
		try {
			foreach ([TeamFolder::STAFF, ...TeamFolder::ALWAYS] as $group) {
				$people[$group] = self::newUser('estadistica-' . $group);
				$groups->get(TeamFolder::STAFF)?->addUser($people[$group]);
				$groups->get($group)?->addUser($people[$group]);
			}
			$team = Server::get(TeamFolder::class);

			$team->choose([]);

			self::assertSame([], array_intersect(TeamFolder::ALWAYS, array_column($team->choices() ?? [], 'id')), 'they are not listed to choose');
			foreach (TeamFolder::ALWAYS as $group) {
				$folder = $this->nextRequest($people[$group]->getUID());
				$file = $folder->newFile($group . '.xlsm', 'x');
				$file->putContent('y');
				self::assertFalse($folder->isShareable() || $file->isShareable(), $group);
				$file->delete();
				self::assertFalse($folder->nodeExists($group . '.xlsm'), $group);
			}
			$folder = $this->nextRequest($people[TeamFolder::STAFF]->getUID());
			self::assertTrue($folder->isReadable());
			self::assertFalse($folder->isCreatable() || $folder->isUpdateable() || $folder->isDeletable(), 'everyone else reads');
		} finally {
			foreach ([...array_values($people), ...$made] as $one) {
				$one?->delete();
			}
		}
	}

	public function testWhatCannotBeChosenIsRefusedAndAGroupNobodyHasIsNotGranted(): void {
		$team = Server::get(TeamFolder::class);
		self::assertNull($team->choices(), 'no team folder');
		$this->assertRefused(static fn () => $team->choose([]), 'No hay una carpeta de equipo «REM»');

		$settings = $this->planillas()->settings();
		self::assertNull($settings['groups']);
		self::assertSame('/f/' . $this->folder->getId(), $settings['link']);

		$this->teamFolder();
		$this->assertRefused(static fn () => $team->choose(['estadistica-no-existe']), 'No existe el grupo «estadistica-no-existe»');
		$team->choose([]);
		self::assertSame(['admin' => 15], $this->grants(), 'this instance has none of the suite\'s groups');
		self::assertSame('/f/' . $team->find()?->getId(), $this->planillas()->settings()['link']);

		$this->occ('groupfolders:group', $this->teamFolder, 'admin', '--delete');
		Server::get(ISetupManager::class)->tearDown();
		self::assertNull($this->planillas()->settings()['link'], 'no link for whoever cannot reach the folder');
	}

	private function assertRefused(callable $write, string $sentence): void {
		try {
			$write();
			self::fail("not refused: $sentence");
		} catch (RefusedException $e) {
			self::assertStringContainsString($sentence, $e->getMessage());
		}
	}

	public function testAPlanillaSavedInTheFolderIsReadAndItsFiguresKeptApartFromDeis(): void {
		$marzo = $this->save('marzo.xlsm', ['01010101' => [1 => 7, 2 => 3, 3 => 4], '05225303' => [1 => 12]], 1790000000);

		$this->planillas()->scan();

		$status = $this->planillas()->status();
		self::assertSame(['/' . self::FOLDER, self::UID, null], [$status['folder'], $status['owner'], $status['error']]);
		self::assertSame([['marzo.xlsm', 'leido', 'A', 3]], $this->states());
		self::assertSame([
			'01010101' => ['7.000000', '3.000000', '4.000000'],
			'05225303' => ['12.000000', null, null],
		], $this->figures($marzo));
		self::assertSame(0, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_rem WHERE anio = ?', [self::YEAR])->fetchOne(), 'DEIS\'s rows are not where a planilla goes');
	}

	public function testTheNewestPlanillaOfASerieAndMonthWinsAndARemovedOneIsForgotten(): void {
		$older = $this->save('marzo.xlsm', ['01010101' => [1 => 5]], 1790000000);
		$newer = $this->save('marzo corregida.xlsm', ['01010101' => [1 => 9]], 1790000060);

		$this->planillas()->scan();

		self::assertSame([['marzo corregida.xlsm', 'leido', 'A', 3], ['marzo.xlsm', 'reemplazado', 'A', 3]], $this->states());

		$newerId = $newer->getId();
		$newer->delete();
		$this->planillas()->scan();

		self::assertSame([['marzo.xlsm', 'leido', 'A', 3]], $this->states());
		self::assertSame(['01010101' => ['5.000000', null, null]], $this->figures($older));
		self::assertSame(0, (int)$this->db()->executeQuery('SELECT count(*) FROM *PREFIX*estadistica_planilla_rem WHERE file_id = ?', [$newerId])->fetchOne());
	}

	public function testAChangedPlanillaIsReadAgain(): void {
		$this->save('marzo.xlsm', ['01010101' => [1 => 5]], 1790000000);
		$this->planillas()->scan();

		$marzo = $this->save('marzo.xlsm', ['01010101' => [1 => 6]], 1790000060);
		$this->planillas()->scan();

		self::assertSame(['01010101' => ['6.000000', null, null]], $this->figures($marzo));
	}

	public function testARefusedPlanillaIsListedWithItsReasonAndNothingIsKept(): void {
		$ajena = $this->save('otro cesfam.xlsm', ['01010101' => [1 => 5]], 1790000000, ['H3' => 2]);

		$this->planillas()->scan();

		$file = $this->planillas()->status()['files'][0];
		self::assertSame(['otro cesfam.xlsm', 'rechazado'], [$file['name'], $file['state']]);
		self::assertStringContainsString('es del establecimiento 900002', (string)$file['error']);
		self::assertSame([], $this->figures($ajena));
	}

	public function testAPlanillaWhosePartInflatesPastItsDeclaredSizeIsRefusedAndNothingIsKept(): void {
		$form = XlsxFixture::form2026('A', ['01010101' => [1 => 5]], ['B7' => self::YEAR]);
		$planilla = $this->put('marzo.xlsm', XlsxFixture::declaring($form, 'xl/worksheets/sheet2.xml', 0.5), 1790000000);

		$this->planillas()->scan();

		$file = $this->planillas()->status()['files'][0];
		self::assertSame(['rechazado', 'El archivo no es una planilla Excel (.xlsx).'], [$file['state'], $file['error']]);
		self::assertSame([], $this->figures($planilla));
	}

	/**
	 * A file Nextcloud cannot open (its storage is unavailable, its encryption
	 * fails) is ours to retry, and the files listed after it are still read.
	 */
	public function testAFileNextcloudCannotOpenIsRetriedAndTheFilesAfterItAreStillRead(): void {
		$marzo = $this->save('marzo.xlsm', ['01010101' => [1 => 7]], 1790000000);
		$unreadable = $this->createMock(File::class);
		$unreadable->method('getId')->willReturn(PHP_INT_MAX);
		$unreadable->method('getName')->willReturn('sin acceso.xlsm');
		$unreadable->method('getMTime')->willReturn(1790000000);
		$unreadable->method('fopen')->willThrowException(new \RuntimeException('storage unavailable'));
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn([$unreadable, $marzo]);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getFirstNodeById')->willReturn($folder);
		$userFolder->method('getById')->willReturn([]);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->planillasFor(self::UID, $rootFolder)->scan();

		self::assertSame([['marzo.xlsm', 'leido', 'A', 3], ['sin acceso.xlsm', 'rechazado', null, null]], $this->states());
		self::assertSame('No se pudo leer el archivo de Nextcloud; se vuelve a intentar en la próxima hora.', $this->planillas()->status()['files'][1]['error']);
		// The clock at the form's year, so that marzo has a place in the grid.
		$others = $this->planillasFor(self::UID, $rootFolder, $this->clock(self::YEAR . '-07-15'))->year()['otros'];
		self::assertSame(['en_llenado'], array_column($others, 'estado'), 'not handed over yet is not read yet');
	}

	/** Adds DEIS's 2027 pair of $name to the versions this install holds. */
	private function hold(string $name): void {
		Server::get(FormVersions::class)->add($name, self::official('form', $name), self::official('dictionary', $name));
	}

	/**
	 * A temporary copy of the blank form at $path as this establishment fills and
	 * saves it for $month: the typed cells, and the values the totals then show.
	 *
	 * @param array<string, array<string, int|float>> $cells hoja → cell («E12») → value
	 */
	private function filled(string $path, string $month, array $cells): string {
		$cells = ['NOMBRE' => ['C3' => 9, 'D3' => 0, 'E3' => 0, 'F3' => 0, 'G3' => 0, 'H3' => 1, 'B6' => $month]] + $cells;
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::RDONLY);
		$relations = [];
		foreach (simplexml_load_string((string)$zip->getFromName('xl/_rels/workbook.xml.rels'))->Relationship as $relation) {
			$relations[(string)$relation['Id']] = 'xl/' . preg_replace('~^/?xl/~', '', (string)$relation['Target']);
		}
		$parts = [];
		foreach (simplexml_load_string((string)$zip->getFromName('xl/workbook.xml'))->sheets->sheet as $sheet) {
			$id = (string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
			if (isset($cells[(string)$sheet['name']])) {
				$parts[$relations[$id]] = $cells[(string)$sheet['name']];
			}
		}
		$zip->close();
		self::assertCount(count($cells), $parts);

		return $this->copy($path, static function (string $part, string $xml) use ($parts): string {
			foreach ($parts[$part] ?? [] as $reference => $value) {
				$xml = (string)preg_replace_callback(
					'~<c r="' . $reference . '"([^>]*?)(?:/>|>(.*?)</c>)~s',
					static function (array $cell) use ($reference, $value): string {
						$attributes = preg_replace('~ t="[^"]*"~', '', $cell[1]);
						preg_match('~<f[^>]*/>|<f[^>]*>.*?</f>~s', $cell[2] ?? '', $formula);
						return is_string($value)
							? sprintf('<c r="%s"%s t="inlineStr"><is><t>%s</t></is></c>', $reference, $attributes, $value)
							: sprintf('<c r="%s"%s>%s<v>%s</v></c>', $reference, $attributes, $formula[0] ?? '', $value);
					},
					$xml,
					-1,
					$count,
				);
				self::assertSame(1, $count, $reference);
			}

			return $xml;
		});
	}

	/** @return array<string, array<int, float>> the figures stored of $file: código → column number → figure, sin informar ones left out */
	private function reported(File $file): array {
		$figures = [];
		$rows = $this->db()->executeQuery('SELECT * FROM *PREFIX*estadistica_planilla_rem WHERE file_id = ? ORDER BY codigo', [$file->getId()])->fetchAll();
		foreach ($rows as $row) {
			for ($column = 1; $column <= 50; $column++) {
				$value = $row[sprintf('col%02d', $column)];
				if ($value !== null) {
					$figures[$row['codigo']][$column] = (float)$value;
				}
			}
		}

		return $figures;
	}

	/** Marks every verdict, so a later judgement of a file shows. */
	private function markJudged(): void {
		$this->db()->executeStatement('UPDATE *PREFIX*estadistica_planilla SET checked_at = 1');
	}

	/** @return list<int> one per file: 1 while its verdict is the marked one */
	private function judgedAt(): array {
		return array_map('intval', $this->db()->executeQuery('SELECT checked_at FROM *PREFIX*estadistica_planilla ORDER BY name')->fetchAll(\PDO::FETCH_COLUMN));
	}

	/**
	 * #198: a 2027 planilla is counted while DEIS has published nothing of
	 * 2027, labelled by its versión de formulario's diccionario. Once DEIS
	 * publishes, its months stand beside the planilla's.
	 */
	public function testA2027PlanillaIsCountedWhileDeisHasPublishedNothingOf2027(): void {
		$years = 'anio IN (2026, 2027) AND serie = \'D\'';
		if ((int)$this->db()->executeQuery("SELECT (SELECT count(*) FROM *PREFIX*estadistica_ingest WHERE $years) + (SELECT count(*) FROM *PREFIX*estadistica_dictionary WHERE $years)")->fetchOne() > 0) {
			self::markTestSkipped('this instance already holds Serie D of 2026 or 2027; run the integration suite on a throwaway instance');
		}
		$series = fn (): array => $this->series('rem-d', '2027-01', '2027-03', ['15080014'], ['col01']);
		try {
			// DEIS's diccionario of Serie D as a 2026 zip brings it: nothing of 2027 is published.
			$range = new LocalRange(ZipFixture::zip(['Diccionarios/DICCIONARIO CODIGOS SD_26_V1.0.xlsm' => (string)file_get_contents(self::official('dictionary', 'SD_27_V1.0'))]));
			Server::get(Catalog::class)->load($range, ZipDirectory::read($range), 2026, 'D');
			$this->hold('SD_27_V1.0');
			$this->put('marzo D.xlsm', $this->filled(self::official('form', 'SD_27_V1.0'), 'MARZO', ['D15' => ['G13' => 2, 'C13' => 2]]), 1790000000);
			$this->planillas()->scan();

			self::assertSame(['2027-03' => 2.0], $series());
			$label = Server::get(Catalog::class)->labels(2027, 'D', ['15080014'])['15080014'];
			self::assertSame(['D15', 2027], [$label['hoja'], $label['de']]);

			Server::get(RemImporter::class)->import(new LocalRange(ZipFixture::zip([
				'SerieD2027.csv' => ZipFixture::member(2027, ['900001'], ['15080014'], 1),
			])), 2027, 'D', IngestState::ORIGIN_DEIS);

			self::assertSame(['2027-01' => 1.0, '2027-03' => 2.0], $series(), 'January is DEIS\'s, March the planilla\'s');
		} finally {
			foreach (['estadistica_rem', 'estadistica_ingest', 'estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE $years");
			}
		}
	}

	/** DEIS's diccionario at $path, as the yearly zip of $anio brings it, read the way a REM load reads it. */
	private function loadBsDictionary(int $anio, string $path, string $version = '1.0'): void {
		$name = sprintf('Diccionarios/DICCIONARIO CODIGOS SBS_%02d_V%s.xlsm', $anio % 100, $version);
		$range = new LocalRange(ZipFixture::zip([$name => (string)file_get_contents($path)]));
		Server::get(Catalog::class)->load($range, ZipDirectory::read($range), $anio, 'BS');
	}

	/**
	 * #198: a year with no diccionario from the yearly zip takes its labels from
	 * the newest versión de formulario held for it, so a código new that year is
	 * labelled and counted.
	 */
	public function testAYearWithNoZipDiccionarioIsReadWithItsVersionDeFormulariosOne(): void {
		$years = 'anio IN (2026, 2027) AND serie = \'BS\'';
		if ((int)$this->db()->executeQuery("SELECT (SELECT count(*) FROM *PREFIX*estadistica_ingest WHERE $years) + (SELECT count(*) FROM *PREFIX*estadistica_dictionary WHERE $years)")->fetchOne() > 0) {
			self::markTestSkipped('this instance already holds Serie BS of 2026 or 2027; run the integration suite on a throwaway instance');
		}
		$label = static fn (): array => Server::get(Catalog::class)->labels(2027, 'BS', ['01015253'])['01015253'];
		$dictionary = fn (): string => (string)$this->db()->executeQuery("SELECT name FROM *PREFIX*estadistica_dictionary WHERE $years AND anio = 2027")->fetchOne();
		$counted = function () use ($label): void {
			self::assertSame(
				['B', 'INTERVENCIONES QUIRURGICAS Y PROCEDIMIENTOS: CIRUGIA PLASTICA Y REPARADORA', 2027],
				[$label()['hoja'], $label()['seccion'], $label()['de']],
			);
			self::assertSame(['2027-03' => 3.0], $this->series('rem-bs', '2027-03', '2027-03', ['01015253'], ['col02']));
		};
		// 2026's diccionario does not have the código.
		$without = $this->copy(
			self::official('dictionary', 'SBS_27_V1.0'),
			static fn (string $part, string $xml): string => $part === 'xl/sharedStrings.xml' ? str_replace('>01015253<', '><', $xml) : $xml,
		);
		try {
			$this->loadBsDictionary(2026, $without);
			$this->hold('SBS_27_V1.0');
			$this->put('marzo BS.xlsm', $this->filled(self::official('form', 'SBS_27_V1.0'), 'MARZO', ['B' => ['D1671' => 3]]), 1790000000);
			$this->planillas()->scan();

			$counted();
			$this->db()->executeStatement("UPDATE *PREFIX*estadistica_dictionary SET checked_at = 1 WHERE $years AND anio = 2027");
			$counted();
			self::assertSame(1, (int)$this->db()->executeQuery("SELECT checked_at FROM *PREFIX*estadistica_dictionary WHERE $years AND anio = 2027")->fetchOne(), 'a stored version is not read again');
			foreach (['estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE anio = 2026 AND serie = 'BS'");
			}
			$counted();

			Server::get(FormVersions::class)->add('SBS_27_V1.1', $this->asVersion11(self::official('form', 'SBS_27_V1.0')), $this->asVersion11(self::official('dictionary', 'SBS_27_V1.0')));
			$counted();
			self::assertSame(FormVersions::dictionaryFile('SBS_27_V1.1'), $dictionary(), 'the newest version held');

			// A zip whose diccionario cannot be read: the version's stays in use, and the zip's is not asked for again.
			foreach (['estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE $years");
			}
			$broken = (string)tempnam(sys_get_temp_dir(), 'broken');
			file_put_contents($broken, 'not a workbook');
			$this->loadBsDictionary(2027, $broken, '1.1');
			unlink($broken);
			$counted();
			$range = new LocalRange(ZipFixture::zip(['Diccionarios/DICCIONARIO CODIGOS SBS_27_V1.1.xlsm' => 'not a workbook']));
			self::assertTrue(Server::get(Catalog::class)->judged(2027, 'BS', DictionaryParser::member(ZipDirectory::read($range), 'BS')));

			$this->loadBsDictionary(2027, $without);
			self::assertNull($label()['de'], 'the zip\'s diccionario wins, and it lacks the código');
			self::assertSame('DICCIONARIO CODIGOS SBS_27_V1.0.xlsm', $dictionary());
		} finally {
			foreach (['estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE $years");
			}
		}
	}

	/**
	 * Every cell below was read off DEIS's diccionario, one column to the left
	 * of its «COLnn» marker. B!A150 prints 01010044, but the diccionario's
	 * código for that row is 01014707.
	 */
	public function testAFilledCopyOfEach2027FormPutsEachFigureOnItsCodigoAndColumn(): void {
		$forms = [
			'SA_27_V1.0' => [
				'MARZO',
				['A01' => ['C11' => 7, 'F11' => 7, 'O12' => 2]],
				// C12 is SUM(F12:N12), all empty: sin informar.
				['01010101' => [1 => 7.0, 4 => 7.0], '01010103' => [13 => 2.0]],
			],
			'SBM_27_V1.0' => ['MARZO', ['BM18A' => ['C13' => 5, 'D13' => 5]], ['80301036' => [1 => 5.0, 2 => 5.0]]],
			'SBS_27_V1.0' => [
				'MARZO',
				[
					'B' => ['C60' => 4, 'D60' => 4, 'F60' => 4, 'C150' => 3, 'D150' => 3, 'E150' => 3, 'AN1460' => 0],
					'B17' => ['C11' => 4, 'C138' => 2],
				],
				[
					'01010014' => [1 => 4.0, 2 => 4.0, 4 => 4.0],
					'01014707' => [1 => 3.0, 2 => 3.0, 3 => 3.0],
					// Its total adds B!AN1459:'B'!AN1460, where a 0 was typed.
					'17050300' => [1 => 2.0, 17 => 0.0],
					// B17's «Beneficiarios MAI» is B!E60, which nobody typed: sin informar.
					'99100120' => [1 => 4.0],
				],
			],
			'SD_27_V1.0' => ['MARZO', ['D15' => ['C13' => 2.5, 'G13' => 2.5]], ['15080014' => [1 => 2.5, 5 => 2.5]]],
			'SP_27_V1.0' => [
				'JUNIO',
				['P2' => ['C12' => 9, 'E12' => 9, 'F12' => 0, 'G12' => 9, 'C13' => 3, 'E13' => 3, 'G13' => 3]],
				[
					// A total of a typed 0 is 0 (col02); one whose cells are all empty is sin informar (col02 below).
					'P2060000' => [1 => 9.0, 2 => 0.0, 3 => 9.0, 4 => 0.0, 5 => 9.0],
					'P2400100' => [1 => 3.0, 3 => 3.0, 5 => 3.0],
				],
			],
		];
		$files = [];
		foreach ($forms as $name => [$month, $cells]) {
			$this->hold($name);
			$files[$name] = $this->put($name . '.xlsm', $this->filled(self::official('form', $name), $month, $cells), 1790000000);
		}

		$this->planillas()->scan();

		self::assertSame([null, null, null, null, null], array_column($this->planillas()->status()['files'], 'error'));
		foreach ($forms as $name => [, , $expected]) {
			self::assertSame($expected, $this->reported($files[$name]), $name);
		}
	}

	/** The form's own total rows, which hold no código, against the values the planilla itself shows for them (docs/adr/0010). */
	public function testATotalOfTheFormIsTheOneThePlanillaShows(): void {
		$years = "anio = 2027 AND serie = 'P'";
		if ((int)$this->db()->executeQuery("SELECT count(*) FROM *PREFIX*estadistica_dictionary WHERE $years")->fetchOne() > 0) {
			self::markTestSkipped('this instance already holds Serie P of 2027; run the integration suite on a throwaway instance');
		}
		$planilla = $this->filled(self::official('form', 'SP_27_V1.0'), 'JUNIO', [
			'P5' => [
				'C12' => 7, 'D12' => 3, 'E12' => 4, 'F12' => 3, 'G12' => 4,
				'C15' => 7, 'D15' => 3, 'E15' => 4, 'F15' => 3, 'G15' => 4,
				'C17' => 7, 'D17' => 5, 'E17' => 2, 'G17' => 2, 'H17' => 5,
				'C20' => 7, 'D20' => 5, 'E20' => 2, 'G20' => 2, 'H20' => 5,
				'C21' => 14, 'D21' => 8, 'E21' => 6, 'F21' => 3, 'G21' => 6, 'H21' => 5,
			],
			'P1' => ['B44' => 5, 'B46' => 7, 'C46' => 2, 'B53' => 12, 'C53' => 2],
		]);
		try {
			$this->hold('SP_27_V1.0');
			$this->put('junio P.xlsm', $planilla, 1790000000);
			$this->planillas()->scan();

			foreach (['P5' => ['A', [15, 20, 21]], 'P1' => ['B', [53]]] as $hoja => [$seccion, $totals]) {
				$shown = iterator_to_array(XlsxReader::open($planilla)->rows($hoja));
				$answer = Server::get(RemController::class)->seccion(2027, 'P', $hoja, $seccion)->getData();
				self::assertSame([['mes' => '2027-06', 'origen' => 'planilla del establecimiento', 'fecha_corte' => '2026-09-21', 'enlace' => null]], $answer['fechas']);
				$filas = array_column($answer['tablas'][0]['filas'], null, 'fila');
				foreach ($totals as $row) {
					self::assertNotSame([], $filas[$row]['celdas']);
					// The form shows 0 where every cell it adds is empty: sin informar. Its columns are one to the left of the diccionario's.
					self::assertSame(
						array_map(static fn (int $column): ?float => (float)$shown[$row][$column - 1] ?: null, $filas[$row]['celdas']),
						$filas[$row]['cifras'][0],
						"$hoja row $row",
					);
				}
			}
		} finally {
			foreach (['estadistica_code', 'estadistica_hoja', 'estadistica_dictionary'] as $table) {
				$this->db()->executeStatement("DELETE FROM *PREFIX*$table WHERE $years");
			}
		}
	}

	public function testASecondVersionLeavesEveryReadMonthAsItWas(): void {
		$this->hold('SD_27_V1.0');
		$form = $this->put('marzo D.xlsm', $this->filled(self::official('form', 'SD_27_V1.0'), 'MARZO', ['D15' => ['G13' => 2, 'C13' => 2]]), 1790000000);
		$zip = $this->save('marzo A.xlsm', ['01010101' => [1 => 5]], 1790000000);
		$this->planillas()->scan();
		$this->markJudged();

		Server::get(FormVersions::class)->add('SD_27_V1.1', $this->asVersion11(self::official('form', 'SD_27_V1.0')), $this->asVersion11(self::official('dictionary', 'SD_27_V1.0')));
		$this->loadZipDictionary('1.3');
		$this->planillas()->scan();

		self::assertSame([1, 1], $this->judgedAt());
		self::assertSame(['15080014' => [1 => 2.0, 5 => 2.0]], $this->reported($form));
		self::assertSame(['01010101' => [1 => 5.0]], $this->reported($zip));
	}

	public function testAFileRefusedForItsVersionIsReadByItselfOnceThatVersionArrives(): void {
		$this->hold('SD_27_V1.0');
		$later = $this->filled($this->asVersion11(self::official('form', 'SD_27_V1.0')), 'MARZO', ['D15' => ['G13' => 2, 'C13' => 2]]);
		$form = $this->put('marzo D.xlsm', $later, 1790000000);
		$zip = $this->save('marzo A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['A9' => 'Versión 1.3: Marzo 2026']);
		$this->planillas()->scan();

		$errors = array_column($this->planillas()->status()['files'], 'error', 'name');
		self::assertStringContainsString('la versión 1.3 del formulario de 2096 de la Serie A', (string)$errors['marzo A.xlsm']);
		self::assertStringContainsString('la versión 1.1 del formulario de 2027 de la Serie D', (string)$errors['marzo D.xlsm']);
		$this->markJudged();
		$this->planillas()->scan();
		self::assertSame([1, 1], $this->judgedAt(), 'nothing arrived, so nothing is read again');

		Server::get(FormVersions::class)->add('SD_27_V1.1', $this->asVersion11(self::official('form', 'SD_27_V1.0')), $this->asVersion11(self::official('dictionary', 'SD_27_V1.0')));
		$this->loadZipDictionary('1.3');
		$this->planillas()->scan();

		self::assertSame(['15080014' => [1 => 2.0, 5 => 2.0]], $this->reported($form));
		self::assertSame(['01010101' => [1 => 5.0]], $this->reported($zip));
	}

	/** The shapes of formula DEIS's forms do not put on a cell of their own: each cell is [formula, value shown]. */
	public function testATotalShowingZeroReadsAsZeroOnlyWhenSomebodyWroteInItsCells(): void {
		$file = $this->save('marzo.xlsm', [
			// Two totals of each other, one over a range far past the sheet's last row, with nothing typed: the
			// reading ends, and both are sin informar.
			'01010101' => [1 => 5, 2 => ['SUM(E11,G11:G999999999)', 0], 3 => ['+D11', 0]],
			// A fixed reference to a typed cell, and a formula of no cell at all.
			'01010201' => [1 => 4, 2 => ['$C$12*0', 0], 3 => ['0', 0]],
		], 1790000000);

		$this->planillas()->scan();

		self::assertSame(['01010101' => [1 => 5.0], '01010201' => [1 => 4.0, 2 => 0.0, 3 => 0.0]], $this->reported($file));

		// Two totals of each other and a typed 0 (C12): both hold it, whichever is asked first.
		$circular = $this->save('abril.xlsm', ['01010101' => [1 => 5, 2 => ['E11+C12', 0], 3 => ['+D11', 0]], '01010201' => [1 => 0]], 1790000060);
		// A quoted sheet name: A05!B10 holds a typed 0.
		$quoted = $this->save('mayo.xlsm', ['01010101' => [1 => 5, 2 => ["'A05'!B10", 0]], '05225303' => [1 => 0]], 1790000120);

		$this->planillas()->scan();

		self::assertSame(['01010101' => [1 => 5.0, 2 => 0.0, 3 => 0.0]], $this->reported($circular));
		self::assertSame(['01010101' => [1 => 5.0, 2 => 0.0]], $this->reported($quoted));
	}

	/** A file refused for want of its version waits in `context`, which holds 64 characters. */
	public function testAStatedVersionTooLongForTheContextIsNotAForm(): void {
		$longest = '1.' . str_repeat('1', 18);
		$this->save('a.xlsm', ['01010101' => [1 => 5]], 1790000000, ['A9' => "Versión $longest: Marzo 2026"]);
		$this->save('b.xlsm', ['01010101' => [1 => 5]], 1790000000, ['A9' => "Versión {$longest}1: Marzo 2026"]);
		$this->save('c.xlsm', ['01010101' => [1 => 5]], 1790000000);

		$this->planillas()->scan();

		$files = array_column($this->planillas()->status()['files'], null, 'name');
		self::assertSame(['rechazado', 'rechazado', 'leido'], [$files['a.xlsm']['state'], $files['b.xlsm']['state'], $files['c.xlsm']['state']]);
		self::assertStringContainsString("la versión $longest del formulario de 2096", (string)$files['a.xlsm']['error']);
		self::assertStringContainsString('El archivo no es un formulario REM del DEIS', (string)$files['b.xlsm']['error']);
	}

	public function testAChangedEstablishmentReadsEveryFileAgain(): void {
		$this->save('marzo.xlsm', ['01010101' => [1 => 5]], 1790000000);
		$this->planillas()->scan();

		$this->provision(EstablishmentConfig::KEY_DEIS, '900002');
		$this->planillas()->scan();

		self::assertSame([['marzo.xlsm', 'rechazado', 'A', 3]], $this->states());
	}

	/** A clock at noon of $date (UTC), for the months that have begun. */
	private function clock(string $date): ITimeFactory {
		return $this->clockAt((int)strtotime($date . ' 12:00 UTC'));
	}

	/**
	 * The year as $uid is shown it, on $date: serie → month → [estado, motivo, cifras].
	 *
	 * @return array<string, array<int, array{?string, ?string, ?string}>>
	 */
	private static function grid(array $year): array {
		$grid = [];
		foreach ($year['series'] as $serie) {
			foreach ($serie['meses'] as $cell) {
				$grid[$serie['serie']][$cell['mes']] = [$cell['estado'], $cell['motivo'], $cell['cifras']];
			}
		}

		return $grid;
	}

	/** The cell of $serie and $mes, and its file. */
	private static function cell(array $year, string $serie, int $mes): array {
		$series = array_column($year['series'], 'meses', 'serie');

		return array_column($series[$serie], null, 'mes')[$mes];
	}

	public function testTheYearSaysEachMonthsStateByWhatIsSavedAndWhatDeisPublished(): void {
		$this->save('2096-01 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'ENERO']);
		$this->save('febrero.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'FEBRERO', 'C3' => 9, 'D3' => 0, 'E3' => 0, 'F3' => 0, 'G3' => 0, 'H3' => 2]);
		$this->planillas()->scan();
		// Saved after the last reading: not read yet.
		$this->save('2096-03 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'MARZO']);
		// DEIS holds January and February of BM, and January of A, of this establishment.
		$this->db()->executeStatement(
			"INSERT INTO *PREFIX*estadistica_rem (serie, anio, mes, estab, codigo, col01) VALUES ('BM', ?, 1, 900001, '01010101', 1), ('BM', ?, 2, 900001, '01010101', 0), ('A', ?, 1, 900001, '01010101', 1), ('D', ?, 1, 900002, '01010101', 1)",
			[self::YEAR, self::YEAR, self::YEAR, self::YEAR],
		);

		$year = $this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'))->year(self::YEAR);

		$grid = self::grid($year);
		self::assertSame(['leida', null, 'planilla'], $grid['A'][1]);
		self::assertSame(['rechazada', 'La planilla es del establecimiento 900002, no del configurado en esta instalación (900001).', null], $grid['A'][2]);
		self::assertSame(['en_llenado', null, null], $grid['A'][3]);
		self::assertSame(['falta', null, null], $grid['A'][4]);
		self::assertSame(['falta', null, null], $grid['A'][7]);
		self::assertSame([null, null, null], $grid['A'][8]);
		self::assertSame(['deis', null, 'deis'], $grid['BM'][1]);
		self::assertSame(['deis', null, 'deis'], $grid['BM'][2]);
		self::assertSame(['falta', null, null], $grid['D'][1], 'another establishment\'s figures are not ours');
		self::assertSame(['A', 'P', 'BM', 'BS', 'D'], array_column($year['series'], 'serie'));
		self::assertSame(range(1, 12), array_keys($grid['BS']));
		self::assertSame([6 => ['falta', null, null], 12 => [null, null, null]], $grid['P']);
		self::assertSame(1, $year['rechazadas']);
		self::assertSame(7, $year['mes']);
		self::assertSame([self::YEAR - 1, self::YEAR], $year['anios']);
		self::assertSame([], $year['otros']);
		$file = self::cell($year, 'A', 1)['archivo'];
		self::assertSame(['2096-01 Serie A.xlsm', self::FOLDER, '1.2'], [$file['nombre'], $file['carpeta'], $file['version']]);

		$july = $this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'));
		self::assertSame(['falta', null, null], self::grid($july->year(self::YEAR - 1))['BS'][12], 'a past year has begun whole');
		self::assertSame([null, null, null], self::grid($july->year(self::YEAR + 1))['BS'][1], 'and a coming one not at all');
		// Saved again since it was read: its figures stand until the next reading.
		$this->save('2096-01 Serie A.xlsm', ['01010101' => [1 => 9]], 1790000001, ['B6' => 'ENERO']);
		self::assertSame(['en_llenado', null, 'planilla'], self::grid($july->year(self::YEAR))['A'][1]);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('El año de las planillas debe estar entre 2009 y 2097.');
		$this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'))->year(2008);
	}

	public function testABlankFormNobodyHasFilledIsEnLlenadoWhateverItsName(): void {
		$this->hold('SA_27_V1.0');
		$this->put('2027-01 Serie A.xlsm', self::official('form', 'SA_27_V1.0'), 1790000000);
		$this->put('cualquiera.xlsm', self::official('form', 'SA_27_V1.0'), 1790000000);
		// A figure typed with neither the code nor the month is not a blank form.
		$this->put('2027-02 Serie A.xlsm', $this->figureAlone(), 1790000000);
		$this->planillas()->scan();

		$year = $this->planillasFor(self::UID, time: $this->clock('2027-03-15'))->year(2027);

		self::assertSame(['en_llenado', null, null], self::grid($year)['A'][1]);
		self::assertSame('rechazada', self::grid($year)['A'][2][0]);
		self::assertStringContainsString('no trae el código del establecimiento', (string)self::grid($year)['A'][2][1]);
		self::assertSame([['en_llenado', 'cualquiera.xlsm']], array_map(static fn (array $other): array => [$other['estado'], $other['archivo']['nombre']], $year['otros']));
		self::assertSame(1, $year['rechazadas']);
		$states = array_column($this->planillas()->status()['files'], 'state', 'name');
		self::assertSame(['en_llenado', 'en_llenado', 'rechazado'], [$states['2027-01 Serie A.xlsm'], $states['cualquiera.xlsm'], $states['2027-02 Serie A.xlsm']]);
	}

	public function testAFormWaitingForItsVersionIsJudgedAgainOnceItArrivesBlankOrNot(): void {
		$this->put('cualquiera.xlsm', self::official('form', 'SA_27_V1.0'), 1790000000);
		$this->put('2027-02 Serie A.xlsm', $this->figureAlone(), 1790000000);
		$this->planillas()->scan();
		$states = fn (): array => array_column($this->planillas()->status()['files'], 'state', 'name');
		self::assertEquals(['cualquiera.xlsm' => 'en_llenado', '2027-02 Serie A.xlsm' => 'en_llenado'], $states());

		$this->hold('SA_27_V1.0');
		$this->planillas()->scan();

		self::assertEquals(['cualquiera.xlsm' => 'en_llenado', '2027-02 Serie A.xlsm' => 'rechazado'], $states());
		self::assertStringContainsString('no trae el código del establecimiento', (string)array_column($this->planillas()->status()['files'], 'error', 'name')['2027-02 Serie A.xlsm']);
	}

	/** DEIS's 2027 Serie A form with a figure typed and neither the code nor the month. */
	private function figureAlone(): string {
		return $this->copy($this->filled(self::official('form', 'SA_27_V1.0'), 'FEBRERO', ['A03' => ['D20' => 3]]), static function (string $part, string $xml): string {
			return (string)preg_replace('~<c r="(?:[C-H]3|B6)"([^>]*?)(?:/>|>.*?</c>)~s', '', $xml);
		});
	}

	public function testAFileOfAYearNoScreenOffersIsListedApartAndGetsNoButton(): void {
		foreach (['2008-01 Serie A.xlsm', '2098-01 Serie A.xlsm'] as $name) {
			$this->folder->newFile($name, 'no es un formulario');
		}
		$this->planillas()->scan();
		$planillas = $this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'));

		$year = $planillas->year();

		self::assertSame([self::YEAR - 1, self::YEAR], $year['anios']);
		self::assertEqualsCanonicalizing(['2008-01 Serie A.xlsm', '2098-01 Serie A.xlsm'], array_column(array_column($year['otros'], 'archivo'), 'nombre'));
		self::assertSame(['rechazada', 'rechazada'], array_column($year['otros'], 'estado'));
		foreach ($year['otros'] as $other) {
			self::assertStringContainsString('no es una planilla Excel', (string)$other['motivo']);
		}
		self::assertSame(2, $year['rechazadas']);

		foreach ([2009, 2097] as $inside) {
			self::assertSame($inside, $planillas->year($inside)['anio']);
		}
		foreach ([2008, 2098] as $outside) {
			try {
				$planillas->year($outside);
				self::fail("the year $outside was answered");
			} catch (RefusedException $e) {
				self::assertSame('El año de las planillas debe estar entre 2009 y 2097.', $e->getMessage());
			}
		}
	}

	public function testTheLinkToAFileFollowsWhatThePersonMayDoWithIt(): void {
		$team = $this->teamFolder();
		$this->occ('group:add', 'estadistica-lectores');
		$users = Server::get(IUserManager::class);
		$made = [];
		try {
			foreach (['estadistica-lector', 'estadistica-ajeno'] as $uid) {
				$made[$uid] = self::newUser($uid);
			}
			$this->occ('group:adduser', 'estadistica-lectores', 'estadistica-lector');
			$this->occ('groupfolders:group', (string)$this->teamFolder, 'estadistica-lectores', 'read');
			Server::get(IEventDispatcher::class)->dispatchTyped(new InvalidateMountCacheEvent(null));
			$saved = $this->save('2096-01 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'ENERO'], $this->planillas()->serieFolder($team, self::YEAR, 'A'));
			$this->save('2096-02 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'FEBRERO']);
			// A second planilla of January, older and only in the chosen folder.
			$this->save('enero.xlsm', ['01010101' => [1 => 5]], 1789000000, ['B6' => 'ENERO']);
			$this->planillas()->scan();

			$both = fn (string $uid): array => array_column(
				self::cell($this->planillasFor($uid, time: $this->clock(self::YEAR . '-07-15'))->year(self::YEAR), 'A', 1)['repetidas'],
				'enlace',
				'nombre',
			);
			self::assertSame(['2096-01 Serie A.xlsm' => '/f/' . $saved->getId() . '?openfile=true', 'enero.xlsm' => null], $both('estadistica-lector'), 'both are named, the chosen one without a link');
			self::assertSame(['2096-01 Serie A.xlsm' => null, 'enero.xlsm' => null], $both('estadistica-ajeno'), 'both are named to every account');

			$seen = function (string $uid): array {
				$year = $this->planillasFor($uid, time: $this->clock(self::YEAR . '-07-15'))->year(self::YEAR);

				return array_map(static fn (int $mes): array => [
					self::cell($year, 'A', $mes)['estado'],
					self::cell($year, 'A', $mes)['archivo']['enlace'],
					self::cell($year, 'A', $mes)['archivo']['puede_editar'],
				], [1, 2]);
			};

			$link = '/f/' . $saved->getId() . '?openfile=true';
			self::assertSame([['leida', $link, false], ['leida', null, false]], $seen('estadistica-lector'), 'the team folder to read, the chosen one not shared');
			self::assertSame([['leida', null, false], ['leida', null, false]], $seen('estadistica-ajeno'));
			self::assertSame([$link, true], array_slice($seen(self::UID)[0], 1));
			self::assertSame(true, $seen(self::UID)[1][2], 'the chooser edits in their own folder');
			// «Consultar el REM» opens the same file, the one whose figures it shows, and names it to nobody.
			foreach (['estadistica-lector' => [$link, null], 'estadistica-ajeno' => [null, null]] as $uid => $links) {
				$this->actingAs($uid);
				$seccion = Server::get(RemController::class)->seccion(self::YEAR, 'A', 'A01', 'A')->getData();
				self::assertSame(['planilla del establecimiento', 'planilla del establecimiento'], array_column($seccion['fechas'], 'origen'), $uid);
				self::assertSame($links, array_column($seccion['fechas'], 'enlace'), $uid);
				$answer = (string)json_encode($seccion, JSON_UNESCAPED_SLASHES);
				foreach (['.xlsm', 'Serie A', self::FOLDER] as $name) {
					self::assertStringNotContainsString($name, $answer, $uid);
				}
			}
			self::assertSame('REM / ' . self::YEAR . ' / Serie A', self::cell($this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'))->year(self::YEAR), 'A', 1)['archivo']['carpeta']);
		} finally {
			Server::get(IUserSession::class)->setUser(null);
			foreach ($made as $user) {
				$user->delete();
			}
			$this->occ('group:delete', 'estadistica-lectores');
		}
	}

	/** From here on the saves are $uid's, named the way Euro-Office's callback names who saved. */
	private function actingAs(string $uid): void {
		\OC_User::setUserId($uid);
	}

	/** @return list<array{string, string, string}> subject, message and link of each notification $uid holds of this app */
	private function told(string $uid = self::UID): array {
		$manager = Server::get(INotificationManager::class);

		return array_values(array_map(static function ($notification) use ($manager): array {
			$shown = $manager->prepare($notification, 'es');

			return [$shown->getParsedSubject(), $shown->getParsedMessage(), $shown->getLink()];
		}, $this->held($uid)));
	}

	/** @return list<INotification> the notifications of this app $uid holds, not yet prepared */
	private function held(string $uid = self::UID): array {
		$mine = Server::get(INotificationManager::class)->createNotification()->setApp(Application::APP_ID)->setUser($uid);

		return array_values(Server::get(Handler::class)->get($mine));
	}

	/** A form of another establishment, which this one refuses. */
	private function saveRefused(int $mtime, string $name = 'otro cesfam.xlsm'): File {
		return $this->save($name, ['01010101' => [1 => 5]], $mtime, ['H3' => 2]);
	}

	public function testWhoeverSavesARefusedPlanillaIsToldOnceForEachSavedVersion(): void {
		$this->actingAs(self::UID);
		$this->saveRefused(1790000000);
		$file = $this->saveRefused(1790000060);

		self::assertSame(1, self::runJobs(PlanillaJob::class), 'several saves in a row share one reading');

		$told = $this->told();
		self::assertCount(1, $told);
		[$subject, $message, $link] = $told[0];
		self::assertSame('La planilla «otro cesfam.xlsm» fue rechazada', $subject);
		self::assertSame($this->planillas()->status()['files'][0]['error'], $message);
		self::assertStringContainsString('es del establecimiento 900002', $message);
		self::assertStringContainsString('/f/' . $file->getId() . '?openfile=true', $link);

		$manager = Server::get(INotificationManager::class);
		$manager->markProcessed($manager->createNotification()->setApp(Application::APP_ID)->setUser(self::UID));
		$this->planillas()->scan();
		self::assertSame([], $this->told(), 'the same version is not told twice');

		$this->saveRefused(1790000120);
		self::runJobs(PlanillaJob::class);
		$this->saveRefused(1790000180);
		self::runJobs(PlanillaJob::class);
		self::assertCount(1, $this->told(), 'the newer version\'s notification takes the older one\'s place');

		$this->save('otro cesfam.xlsm', ['01010101' => [1 => 5]], 1790000240);
		self::runJobs(PlanillaJob::class);
		self::assertSame([], $this->told(), 'read, so the notification goes away');
	}

	public function testTheHourlyReadingTellsTheSaverWhenItComesFirstAndADeletedFileTakesItAway(): void {
		$this->actingAs(self::UID);
		$file = $this->saveRefused(1790000000);

		$this->planillas()->scan();
		self::assertCount(1, $this->told());

		self::runJobs(PlanillaJob::class);
		self::assertCount(1, $this->told());

		$file->delete();
		$this->planillas()->scan();
		self::assertSame([], $this->told());
	}

	public function testAReadingNobodySavedForSendsNothing(): void {
		// A job or occ saves with no session, and an upgrade or another establishment reads every file again.
		$this->saveRefused(1790000000);
		$this->planillas()->scan();
		$this->provision(EstablishmentConfig::KEY_DEIS, '900003');
		$this->planillas()->scan();

		self::assertSame([], $this->told());

		$this->actingAs(self::UID);
		$this->saveRefused(1790000060);
		Server::get(IUserSession::class)->setUser(null);
		$this->saveRefused(1790000120);
		self::runJobs(PlanillaJob::class);

		self::assertSame([], $this->told(), 'the newer version was saved by nobody known');
	}

	public function testTheBlankFormAndAFileThatIsNoPlanillaSendNothing(): void {
		$this->hold('SA_27_V1.0');
		$this->actingAs(self::UID);
		$this->put('2027-01 Serie A.xlsm', self::official('form', 'SA_27_V1.0'), 1790000000);

		self::assertSame(1, self::runJobs(PlanillaJob::class));

		$this->folder->newFile('notas.txt', 'no es una planilla');
		$outside = Server::get(IRootFolder::class)->getUserFolder(self::UID)->newFile('estadistica-fuera.xlsx', 'no es una planilla');
		try {
			self::assertSame(0, self::runJobs(PlanillaJob::class), 'only a spreadsheet inside the planilla folders is read on save');
			self::assertSame([], $this->told());
		} finally {
			$outside->delete();
		}
	}

	public function testASaveInTheTeamFolderIsReadAndItsSaverTold(): void {
		$team = $this->teamFolder();
		$this->actingAs(self::UID);
		$this->put('rota.xlsx', (string)__FILE__, 1790000000, $this->planillas()->serieFolder($team, self::YEAR, 'A'));

		self::assertSame(1, self::runJobs(PlanillaJob::class));

		self::assertSame(['La planilla «rota.xlsx» fue rechazada'], array_column($this->told(), 0));
	}

	public function testAPlanillaDeletedBeforeAnyReadingForgetsWhoSavedIt(): void {
		$this->actingAs(self::UID);
		$file = $this->saveRefused(1790000000);
		$id = $file->getId();
		$file->delete();

		self::runJobs(PlanillaJob::class);
		$this->planillas()->scan();

		self::assertSame(0, (int)$this->db()->executeQuery('SELECT COUNT(*) FROM *PREFIX*estadistica_planilla_save WHERE file_id = ?', [$id])->fetchOne());
		self::assertSame([], $this->told());
	}

	public function testASaveThatLandsWhileTheFoldersAreListedStillTellsItsSaver(): void {
		// Saved by nobody first: the scan starts with no save row.
		$file = $this->saveRefused(1790000000);
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturnCallback(function () use ($file): array {
			$this->actingAs(self::UID);
			Server::get(Planillas::class)->saved($file);

			return [];
		});
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getFirstNodeById')->willReturn($folder);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->planillasFor(self::UID, $rootFolder)->scan();
		self::runJobs(PlanillaJob::class);

		self::assertCount(1, $this->told());
	}

	#[DataProvider('excelFormats')]
	public function testARefusedSaveInEveryExcelFormatTellsItsSaver(string $extension): void {
		$this->actingAs(self::UID);
		$this->put("marzo.$extension", (string)__FILE__, 1790000000);

		self::assertSame(1, self::runJobs(PlanillaJob::class));

		self::assertSame(["La planilla «marzo.{$extension}» fue rechazada"], array_column($this->told(), 0));
	}

	/** @return array<string, array{string}> */
	public static function excelFormats(): array {
		return ['xlsb' => ['xlsb'], 'xltm' => ['xltm'], 'xltx' => ['xltx']];
	}

	/**
	 * A reading Nextcloud does not hand the file to is no verdict, so the save waits for one; a save
	 * that lands during a reading waits for its own. The link is what its reader can open.
	 */
	public function testASaveWaitsForAVerdictOnItsOwnVersion(): void {
		$other = self::newUser('estadistica-planillas-otro');
		try {
			$this->actingAs(self::UID);
			$file = $this->saveRefused(1790000000);
			$content = $file->getContent();
			$open = null;
			$listed = $this->createMock(File::class);
			$listed->method('getId')->willReturn($file->getId());
			$listed->method('getName')->willReturn($file->getName());
			$listed->method('getMTime')->willReturn(1790000060);
			$listed->method('fopen')->willReturnCallback(static function () use (&$open) {
				return $open();
			});
			$folder = $this->createMock(Folder::class);
			$folder->method('getDirectoryListing')->willReturn([$listed]);
			$userFolder = $this->createMock(Folder::class);
			$userFolder->method('getFirstNodeById')->willReturn($folder);
			$rootFolder = $this->createMock(IRootFolder::class);
			$rootFolder->method('getUserFolder')->willReturn($userFolder);

			$open = static fn () => throw new \RuntimeException('storage unavailable');
			$this->planillasFor(self::UID, $rootFolder)->scan();
			self::assertSame([], $this->told());

			$open = function () use ($content, $file) {
				// Another person saves while this version is being read.
				$this->actingAs('estadistica-planillas-otro');
				Server::get(Planillas::class)->saved($file);
				$stream = fopen('php://temp', 'w+b');
				fwrite($stream, $content);
				rewind($stream);

				return $stream;
			};
			$this->planillasFor(self::UID, $rootFolder)->scan();
			self::assertSame([], $this->told(), 'that version is no longer the saved one');
			self::assertSame([], $this->told('estadistica-planillas-otro'));

			self::runJobs(PlanillaJob::class);

			self::assertSame([], $this->told());
			self::assertSame([''], array_column($this->told('estadistica-planillas-otro'), 2), 'no link to a file they cannot open');
		} finally {
			Server::get(IUserSession::class)->setUser(null);
			$other->delete();
		}
	}

	/** «Crear» as $uid presses it on $date. */
	private function crear(string $uid, string $date, int $anio, string $serie, int $mes): string {
		return $this->planillasFor($uid, time: $this->clock($date))->create($anio, $serie, $mes)['enlace'];
	}

	/** The one file at $path of $folder. */
	private static function fileAt(Folder $folder, string $path): File {
		$file = $folder->get($path);
		self::assertInstanceOf(File::class, $file);

		return $file;
	}

	public function testAnUnmarkedSerieIsNeverPendingAndHasNoCrearAndItsFilesAreStillRead(): void {
		$this->hold('SBS_27_V1.0');
		$this->save('2096-01 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'ENERO']);
		$this->save('2096-02 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'FEBRERO', 'C3' => 9, 'D3' => 0, 'E3' => 0, 'F3' => 0, 'G3' => 0, 'H3' => 2]);
		// No REM form and no serie in its name: refused, and listed apart.
		$this->folder->newFile('notas.xlsm', 'no es un formulario')->touch(1790000000);
		$this->planillas()->scan();
		$july = $this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'));
		$march = $this->planillasFor(self::UID, time: $this->clock('2027-03-15'));
		self::assertSame(array_fill(0, 5, true), array_column($this->planillas()->settings()['series'], 'informa'), 'nothing saved reports the five');
		$marked = $july->year(self::YEAR);

		// «Serie A» and «Serie BS» unticked.
		$this->planillas()->report(['P', 'BM', 'D']);

		self::assertSame(
			[['serie' => 'A', 'informa' => false], ['serie' => 'P', 'informa' => true], ['serie' => 'BM', 'informa' => true], ['serie' => 'BS', 'informa' => false], ['serie' => 'D', 'informa' => true]],
			$this->planillas()->settings()['series'],
		);
		$year = $july->year(self::YEAR);
		self::assertSame([false, true, true, false, true], array_column($year['series'], 'informa'));
		$months = array_column($year['series'], 'meses', 'serie');
		self::assertSame([[], [], 12], [$months['A'], $months['BS'], count($months['D'])]);
		self::assertSame([2, 1], [$marked['rechazadas'], $year['rechazadas']], 'the refused February of Serie A is not counted, the file of no serie is');
		try {
			$march->create(2027, 'BS', 1);
			self::fail('it was not refused');
		} catch (RefusedException $e) {
			self::assertSame('Este centro no informa la Serie BS: márcala en «Planillas y permisos» para crear sus planillas.', $e->getMessage());
		}
		self::assertFalse($this->folder->nodeExists('2027'), 'the refused «Crear» writes nothing');

		$this->planillas()->report(['A', 'P', 'BM', 'BS', 'D']);

		self::assertSame($marked, $july->year(self::YEAR), 'marked again, its months are back as they were');
		$march->create(2027, 'BS', 1);
		self::assertTrue($this->folder->nodeExists('2027/Serie BS/2027-01 Serie BS.xlsm'));

		// A file saved while its serie is unticked is read like any other.
		$this->planillas()->report(['P', 'BM', 'BS', 'D']);
		$file = $this->save('2096-03 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'MARZO']);
		$this->planillas()->scan();

		self::assertContains(['2096-03 Serie A.xlsm', 'leido', 'A', 3], $this->states());
		self::assertSame(['01010101' => ['5.000000', null, null]], $this->figures($file));
	}

	public function testCrearPutsDeisBlankFormInTheTeamFolderByteForByteAndTellsNobody(): void {
		$this->hold('SA_27_V1.0');
		$team = $this->teamFolder();
		$this->actingAs(self::UID);
		$year = fn (): array => self::cell($this->planillasFor(self::UID, time: $this->clock('2027-03-15'))->year(2027), 'A', 3);
		self::assertSame(['falta', true], [$year()['estado'], $year()['crear']]);

		$enlace = $this->crear(self::UID, '2027-03-15', 2027, 'A', 3);

		$file = self::fileAt($team, '2027/Serie A/2027-03 Serie A.xlsm');
		self::assertSame('/f/' . $file->getId() . '?openfile=true', $enlace);
		self::assertSame(hash_file('sha256', self::official('form', 'SA_27_V1.0')), hash('sha256', $file->getContent()));
		self::assertFalse($this->folder->nodeExists('2027'), 'the team folder, not the chosen one');
		self::assertSame(1, self::runJobs(PlanillaJob::class), 'the written form is a save');
		self::assertSame([], $this->told());
		self::assertSame([['2027-03 Serie A.xlsm', 'en_llenado', 'A', null]], $this->states());
		self::assertSame(['en_llenado', false], [$year()['estado'], $year()['crear']]);
	}

	public function testAPlanillaOpensInEuroOfficesEditorWhenThatAppIsOn(): void {
		$forThePerson = true;
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => $app === 'eurooffice');
		$apps->method('isEnabledForUser')->willReturnCallback(static function (string $app) use (&$forThePerson): bool {
			return $forThePerson && $app === 'eurooffice';
		});
		$this->hold('SA_27_V1.0');
		$planillas = $this->planillasFor(self::UID, time: $this->clock('2027-03-15'), apps: $apps);

		$enlace = $planillas->create(2027, 'A', 3)['enlace'];

		$id = self::fileAt($this->folder, '2027/Serie A/2027-03 Serie A.xlsm')->getId();
		self::assertSame('/apps/eurooffice/' . $id, $enlace);
		self::assertSame($enlace, self::cell($planillas->year(2027), 'A', 3)['archivo']['enlace'], 'the panel opens it the same way');

		// On for others, off for this person.
		$forThePerson = false;
		self::assertSame("/f/$id?openfile=true", $planillas->create(2027, 'A', 3)['enlace']);
		self::assertSame("/f/$id?openfile=true", self::cell($planillas->year(2027), 'A', 3)['archivo']['enlace']);
	}

	public function testCrearOpensAFileThatIsThereAndWritesNothing(): void {
		// No versión de formulario is held: nothing is needed to open what is there.
		$there = $this->put('2027-03 Serie A.xlsm', (string)__FILE__, 1790000000, $this->planillas()->serieFolder($this->folder, 2027, 'A'));

		$enlace = $this->crear(self::UID, '2027-03-15', 2027, 'A', 3);

		self::assertSame('/f/' . $there->getId() . '?openfile=true', $enlace);
		$file = self::fileAt($this->folder, '2027/Serie A/2027-03 Serie A.xlsm');
		self::assertSame([file_get_contents((string)__FILE__), 1790000000], [$file->getContent(), $file->getMTime()]);
	}

	public function testWithoutATeamFolderCrearUsesTheChosenFolder(): void {
		$this->hold('SP_27_V1.0');

		$this->crear(self::UID, '2027-06-01', 2027, 'P', 6);

		self::assertSame(
			hash_file('sha256', self::official('form', 'SP_27_V1.0')),
			hash('sha256', self::fileAt($this->folder, '2027/Serie P/2027-06 Serie P.xlsm')->getContent()),
		);
	}

	/** @return array<string, array{string, int, string, int, string}> the date, then the planilla asked and a word of the refusal */
	public static function notToBeCreated(): array {
		return [
			'next month' => ['2027-03-31', 2027, 'A', 4, 'no empieza'],
			'next year' => ['2026-12-31', 2027, 'A', 1, 'no empieza'],
			'Serie P outside June and December' => ['2027-12-15', 2027, 'P', 3, 'junio y diciembre'],
			'no such serie' => ['2027-03-15', 2027, 'C', 1, 'junio y diciembre'],
			'no such month' => ['2028-03-15', 2027, 'A', 13, 'junio y diciembre'],
			'a year no screen offers' => ['2027-03-15', 2029, 'A', 1, 'El año'],
			'no form of that year' => ['2027-03-15', 2026, 'A', 3, 'formulario oficial'],
		];
	}

	#[DataProvider('notToBeCreated')]
	public function testCrearRefusesAPlanillaThatCannotBeAndWritesNothing(string $date, int $anio, string $serie, int $mes, string $why): void {
		$this->hold('SA_27_V1.0');

		try {
			$this->crear(self::UID, $date, $anio, $serie, $mes);
			self::fail('it was not refused');
		} catch (RefusedException $e) {
			self::assertStringContainsString($why, $e->getMessage());
		}
		self::assertSame([], $this->folder->getDirectoryListing());
	}

	public function testCrearIsForWhoeverMayWriteInTheFolder(): void {
		$this->hold('SA_27_V1.0');
		$team = $this->teamFolder();
		$this->occ('group:add', 'estadistica-lectores');
		$made = [];
		try {
			foreach (['estadistica-lector', 'estadistica-ajeno'] as $uid) {
				$made[$uid] = self::newUser($uid);
			}
			$this->occ('group:adduser', 'estadistica-lectores', 'estadistica-lector');
			$this->occ('groupfolders:group', (string)$this->teamFolder, 'estadistica-lectores', 'read');
			Server::get(IEventDispatcher::class)->dispatchTyped(new InvalidateMountCacheEvent(null));

			foreach (array_keys($made) as $uid) {
				$year = $this->planillasFor($uid, time: $this->clock('2027-03-15'))->year(2027);
				self::assertFalse(self::cell($year, 'A', 1)['crear'], "$uid is offered «Crear»");
				try {
					$this->crear($uid, '2027-03-15', 2027, 'A', 1);
					self::fail("$uid created a planilla");
				} catch (ForbiddenException $e) {
					self::assertStringContainsString('permiso', $e->getMessage());
				}
			}
			self::assertSame([], $team->getDirectoryListing());
			$year = $this->planillasFor(self::UID, time: $this->clock('2027-03-15'))->year(2027);
			self::assertSame(
				[true, true, false, false],
				[self::cell($year, 'A', 1)['crear'], self::cell($year, 'A', 3)['crear'], self::cell($year, 'A', 4)['crear'], self::cell($year, 'P', 6)['crear']],
				'begun months of a serie whose form is held',
			);
		} finally {
			foreach ($made as $user) {
				$user->delete();
			}
			$this->occ('group:delete', 'estadistica-lectores');
		}
	}

	/** A second create() would prove nothing: a session's advisory lock is re-entrant. */
	private function assertNoAdvisoryLockHeld(): void {
		self::assertSame(0, (int)$this->db()->executeQuery("SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid()")->fetchOne());
	}

	public function testCrearRefusesAFolderWhereThePlanillaGoes(): void {
		$this->hold('SA_27_V1.0');
		$this->planillas()->serieFolder($this->folder, 2027, 'A')->newFolder('2027-03 Serie A.xlsm');

		try {
			$this->crear(self::UID, '2027-03-15', 2027, 'A', 3);
			self::fail('it was not refused');
		} catch (RefusedException $e) {
			self::assertStringContainsString('hay una carpeta llamada «2027-03 Serie A.xlsm»', $e->getMessage());
		}
		$there = $this->folder->get('2027/Serie A/2027-03 Serie A.xlsm');
		self::assertInstanceOf(Folder::class, $there);
		self::assertSame([], $there->getDirectoryListing());
		$this->assertNoAdvisoryLockHeld();
	}

	public function testCrearIsRefusedByASubfolderThePersonMayNotCreateIn(): void {
		$this->hold('SA_27_V1.0');
		$this->planillas()->serieFolder($this->teamFolder(), 2027, 'A');
		$this->occ('groupfolders:permissions', (string)$this->teamFolder, '--enable');
		$this->occ('groupfolders:permissions', (string)$this->teamFolder, '--user', self::UID, '--', '2027/Serie A', '-create', '-write');
		$team = $this->rereadTeamFolder();
		$serie = $team->get('2027/Serie A');
		self::assertInstanceOf(Folder::class, $serie);
		self::assertSame([true, true, false], [$team->isCreatable(), $team->isUpdateable(), $serie->isCreatable()]);

		try {
			$this->crear(self::UID, '2027-03-15', 2027, 'A', 3);
			self::fail('it was not refused');
		} catch (ForbiddenException $e) {
			self::assertStringContainsString('permiso', $e->getMessage());
		}
		self::assertSame([], $serie->getDirectoryListing());
		$this->assertNoAdvisoryLockHeld();
	}

	/** Each press is a process of its own; both are held at the lock until both wait for it. */
	public function testTwoPeoplePressingAtOnceMakeOneFileAndBothGetIt(): void {
		$this->hold('SA_27_V1.0');
		$team = $this->teamFolder();
		$other = self::newUser('estadistica-crear');
		$processes = [];
		try {
			$this->occ('group:adduser', 'admin', 'estadistica-crear');
			$this->db()->executeQuery('SELECT pg_advisory_lock(hashtext(?))', [Planillas::CREATE_LOCK])->closeCursor();
			try {
				foreach ([self::UID, 'estadistica-crear'] as $uid) {
					$command = [PHP_BINARY, __DIR__ . '/crear-planilla.php', $uid, (string)strtotime('2027-03-15 12:00 UTC'), '2027', 'A', '3'];
					$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
					self::assertIsResource($process);
					$processes[] = [$process, $pipes[1]];
				}
				$deadline = microtime(true) + 60;
				do {
					$waiting = (int)$this->db()->executeQuery("SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND NOT granted")->fetchOne();
					$alive = array_filter($processes, static fn (array $press): bool => proc_get_status($press[0])['running']);
				} while ($waiting < 2 && count($alive) === 2 && microtime(true) < $deadline);
				self::assertSame(2, $waiting, 'both presses wait for one another');
				self::assertFalse($team->nodeExists('2027'), 'nothing is written while they wait');
			} finally {
				$this->db()->executeQuery('SELECT pg_advisory_unlock(hashtext(?))', [Planillas::CREATE_LOCK])->closeCursor();
			}

			$said = [];
			foreach ($processes as [$process, $output]) {
				$said[] = (string)stream_get_contents($output);
				proc_close($process);
			}
			$processes = [];
			$file = self::fileAt($team, '2027/Serie A/2027-03 Serie A.xlsm');
			sort($said);
			$enlace = '/f/' . $file->getId() . '?openfile=true';
			self::assertSame(["0 $enlace"], [$said[0]], implode("\n", $said));
			self::assertMatchesRegularExpression('~^[1-9]\d* ' . preg_quote($enlace, '~') . '$~', $said[1]);
			self::assertCount(1, self::fileAt($team, '2027/Serie A/2027-03 Serie A.xlsm')->getParent()->getDirectoryListing());
		} finally {
			foreach ($processes as [$process]) {
				proc_terminate($process);
				proc_close($process);
			}
			$other->delete();
		}
	}

	public function testTwoReadPlanillasOfOneMonthAreNamedInItsCellUntilOneLeavesOrChangesItsMonth(): void {
		$old = $this->save('enero.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'ENERO']);
		$this->save('enero corregido.xlsm', ['01010101' => [1 => 7]], 1790000060, ['B6' => 'ENERO']);
		// A refused file does not say the month as a read one does.
		$this->save('otro cesfam.xlsm', ['01010101' => [1 => 5]], 1790000120, ['B6' => 'ENERO', 'H3' => 2]);
		$this->planillas()->scan();

		$repeated = fn (int $mes): array => array_column(
			self::cell($this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'))->year(self::YEAR), 'A', $mes)['repetidas'],
			'nombre',
		);
		self::assertSame(['enero corregido.xlsm', 'enero.xlsm'], $repeated(1), 'the newest, which counts, comes first');
		self::assertSame([], $repeated(2));

		$this->save('enero.xlsm', ['01010101' => [1 => 5]], 1790000180, ['B6' => 'FEBRERO']);
		$this->planillas()->scan();
		self::assertSame([], $repeated(1), 'one changed its month');
		self::assertSame([], $repeated(2), 'and is the only one of its new month');

		$this->save('enero.xlsm', ['01010101' => [1 => 5]], 1790000240, ['B6' => 'ENERO']);
		$this->planillas()->scan();
		self::assertSame(['enero.xlsm', 'enero corregido.xlsm'], $repeated(1));

		$old->delete();
		self::assertSame([], $repeated(1), 'one left the folder, before any reading');
	}

	public function testAFileNamedForAnotherMonthThanItsNombreSheetSaysIsRefused(): void {
		$this->actingAs(self::UID);
		$file = $this->save('2096-01 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'FEBRERO']);
		self::runJobs(PlanillaJob::class);

		$why = 'La planilla dice febrero, pero está guardada como enero.';
		self::assertSame([['2096-01 Serie A.xlsm', 'rechazado', 'A', 2]], $this->states());
		self::assertSame($why, $this->planillas()->status()['files'][0]['error']);
		self::assertSame([], $this->figures($file));
		self::assertSame(['La planilla «2096-01 Serie A.xlsm» fue rechazada', $why], array_slice($this->told()[0], 0, 2));

		// Renaming it saves nothing, and the next reading judges it by its new name.
		$file->move($this->folder->getPath() . '/2096-02 Serie A.xlsm');
		$this->planillas()->scan();
		self::assertSame([['2096-02 Serie A.xlsm', 'leido', 'A', 2]], $this->states());
	}

	/** The refused file's name, sorting before or after the read one's, saved before or after it. */
	public static function refusedBesideARead(): array {
		return [
			'an earlier name, saved later' => ['2096-01 Serie A.xlsm', 'enero', 1790000060],
			'a later name, saved later' => ['2096-05 Serie A.xlsm', 'mayo', 1790000060],
			'an earlier name, saved first' => ['2096-01 Serie A.xlsm', 'enero', 1789999940],
			'a later name, saved first' => ['2096-05 Serie A.xlsm', 'mayo', 1789999940],
		];
	}

	#[DataProvider('refusedBesideARead')]
	public function testARefusedFileIsListedApartWhenItsMonthHasAReadPlanilla(string $name, string $savedAs, int $mtime): void {
		$read = $this->save('2096-03 Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'MARZO']);
		$this->save($name, ['01010101' => [1 => 7]], $mtime, ['B6' => 'MARZO']);
		$this->planillas()->scan();
		$july = $this->planillasFor(self::UID, time: $this->clock(self::YEAR . '-07-15'));
		$why = "La planilla dice marzo, pero está guardada como $savedAs.";
		$others = static fn (array $year): array => array_map(
			static fn (array $other): array => [$other['estado'], $other['motivo'], $other['archivo']['nombre']],
			$year['otros'],
		);

		$year = $july->year(self::YEAR);

		self::assertSame(['leida', null, 'planilla'], self::grid($year)['A'][3]);
		$file = self::cell($year, 'A', 3)['archivo'];
		self::assertSame(['2096-03 Serie A.xlsm', $this->planillas()->link($read->getId(), Server::get(IUserManager::class)->get(self::UID))], [$file['nombre'], $file['enlace']]);
		self::assertSame([['rechazada', $why, $name]], $others($year));
		self::assertSame(1, $year['rechazadas']);

		$before = $july->year(self::YEAR - 1);
		self::assertSame([[], 1], [$before['otros'], $before['rechazadas']], 'another year counts it and does not list it');

		// Saved again and not read yet, the read one keeps its figures and its month.
		$this->save('2096-03 Serie A.xlsm', ['01010101' => [1 => 9]], 1790000030, ['B6' => 'MARZO']);
		$year = $july->year(self::YEAR);
		self::assertSame(['en_llenado', null, 'planilla'], self::grid($year)['A'][3]);
		self::assertSame([['rechazada', $why, $name]], $others($year));

		$this->planillas()->report(['P', 'BM', 'BS', 'D']);
		$year = $july->year(self::YEAR);
		self::assertSame([[], 0], [$year['otros'], $year['rechazadas']], 'a serie the centre does not report has neither');
		$this->planillas()->report(['A', 'P', 'BM', 'BS', 'D']);

		$read->delete();
		$year = $july->year(self::YEAR);
		self::assertSame(['rechazada', $why, null], self::grid($year)['A'][3], 'alone, it is its month\'s');
		self::assertSame([[], 1], [$year['otros'], $year['rechazadas']]);
	}

	public function testAnUnderscoreAfterTheMonthStillNamesIt(): void {
		$this->save('2096-01_Serie A.xlsm', ['01010101' => [1 => 5]], 1790000000, ['B6' => 'FEBRERO']);
		$this->planillas()->scan();

		self::assertSame([['2096-01_Serie A.xlsm', 'rechazado', 'A', 2]], $this->states());
		self::assertSame('La planilla dice febrero, pero está guardada como enero.', $this->planillas()->status()['files'][0]['error']);
	}

	public function testAFileWithAnyOtherNameIsJudgedByItsNombreSheetAlone(): void {
		// No month at its start, and a start that says the month with another year: the month alone is compared.
		$names = ['enero.xlsm' => 'ENERO', 'Serie A 2096-01.xlsm' => 'FEBRERO', '2096-011.xlsm' => 'MARZO', '2095-04 Serie A.xlsm' => 'ABRIL'];
		foreach ($names as $name => $month) {
			$this->save($name, ['01010101' => [1 => 5]], 1790000000, ['B6' => $month]);
		}
		$this->planillas()->scan();

		self::assertSame(array_fill(0, count($names), 'leido'), array_column($this->states(), 1));
	}

	public function testTheNotificationsLinkOpensInEuroOfficeForAPersonWhoHasIt(): void {
		$this->actingAs(self::UID);
		$file = $this->saveRefused(1790000000);
		self::runJobs(PlanillaJob::class);
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturnCallback(static fn (string $app): bool => $app === 'eurooffice');

		$notifier = new Notifier(Server::get(IURLGenerator::class), $this->planillasFor(self::UID, apps: $apps), Server::get(IUserManager::class));

		self::assertStringEndsWith('/index.php/apps/eurooffice/' . $file->getId(), $notifier->prepare($this->held()[0], 'es')->getLink());
	}

	public function testAFileIsNotAFolder(): void {
		$this->save('marzo.xlsm', [], 1790000000);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('Eso es un archivo, no una carpeta');

		$this->planillas()->choose('/' . self::FOLDER . '/marzo.xlsm');
	}
}
