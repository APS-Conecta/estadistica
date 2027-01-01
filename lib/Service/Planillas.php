<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\BackgroundJob\PlanillaJob;
use OCA\Estadistica\BackgroundJob\ResumenJob;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Exception\ForbiddenException;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Form\FormVersions;
use OCA\Estadistica\Query\QueryCompiler;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Rem\PlanillaReader;
use OCA\Estadistica\Rem\RemReader;
use OCA\Estadistica\Xlsx\XlsxReader;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\ITempManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Lock\LockedException;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The folders where the establishment saves its planillas (docs/adr/0010,
 * docs/adr/0013), and what reading each file there found.
 *
 * - **Choosing it** is a delegated admin write (docs/adr/0003): a folder in
 *   the chooser's OWN Files, the same access rule as DroppedFiles. Its owner
 *   and file id are kept, so renaming or moving it keeps it chosen.
 * - **Reading** is the job's (RemJob): the team folder «REM» as no person
 *   (TeamFolder), and the chosen folder as the person who chose it, so of that
 *   one the job reads only what they can. Every file in either, at any depth,
 *   is listed. A new or changed one is read (PlanillaReader), as is one
 *   renamed to start with another month, every one when
 *   the configured establishment changes, and one refused for want of its
 *   version's diccionario when that arrives. A file no longer there is forgotten, rows
 *   and all. The folders are the single truth.
 * - **States.** «leido», with its serie and month; «rechazado», with the
 *   Spanish reason; «reemplazado», a leído planilla that is not the one that
 *   counts for its serie and month (QueryCompiler::PLANILLAS); «en_llenado»,
 *   DEIS's blank form, kept with no establishment. Only «rechazado» is stored
 *   as such: the others are read from the row and the ones beside it. A
 *   verdict keeps the serie, year and month its NOMBRE sheet says, refused
 *   ones too, and in `context` the versión de formulario with the
 *   establishment it was judged under (judged()).
 * - **The year** (year()) is what every account is shown: serie by month, over
 *   the files as they are now, so a file saved and not read yet is «en
 *   llenado». It gives no figure, and a file's link only to whom can open it.
 * - **The series the centre reports** (report()) are a setting of the app, all
 *   five until one is unticked. An unticked one has no month in the year, so
 *   nothing of it is pending or counted and it has no «Crear». Its files are
 *   read and counted in the figures as any other.
 * - **«Crear»** (create()) puts DEIS's blank form, byte for byte, at
 *   «<año>/Serie <serie>/<año>-<mes> Serie <serie>.xlsm» of the team folder
 *   «REM», else of the chosen one, as the person who presses reaches it. A file
 *   already there is opened and nothing is written.
 * - **A save** (saved(), PlanillaListener) queues the file's reading and keeps
 *   who saved it, when somebody is known to. A verdict that refuses that version
 *   notifies them once; one that reads the file, and the file's removal, take
 *   the notification away. The file's removal takes the kept saver away too.
 *
 * A leído planilla's figures are kept in estadistica_planilla_rem, apart from
 * DEIS's, with their file, and the newest one of each serie and month is its
 * establishment's local series (QueryCompiler::local). So reading or
 * forgetting a leído planilla queues one rebuild of the stored Resumen in the
 * same transaction (ResumenJob, docs/adr/0009); a refused one changes no
 * figure and queues none.
 *
 * @psalm-type Status = array{folder: ?string, owner: ?string, error: ?string, files: list<array{name: string, mtime: int, state: string, serie: ?string, anio: ?int, mes: ?int, error: ?string}>}
 * @psalm-type PlanillaFile = array{nombre: string, carpeta: string, version: ?string, enlace: ?string, puede_editar: bool}
 * @psalm-type Celda = array{mes: int, estado: ?string, motivo: ?string, cifras: ?string, archivo: ?PlanillaFile, repetidas: list<PlanillaFile>, crear: bool}
 * @psalm-type Year = array{anio: int, mes: int, anios: list<int>, rechazadas: int, series: list<array{serie: string, informa: bool, meses: list<Celda>}>, otros: list<array{estado: string, motivo: ?string, archivo: PlanillaFile}>}
 */
class Planillas {
	use TTransactional;

	public const KEY_OWNER = 'planilla_owner';
	public const KEY_FOLDER = 'planilla_folder';

	/** The series unticked in «Planillas y permisos»; nothing saved is all five reported. */
	public const KEY_UNREPORTED = 'planilla_unreported';

	/** The advisory lock under which «Crear» looks for a planilla's file and makes it. */
	public const CREATE_LOCK = 'estadistica planilla crear';

	/** The series in the order «Planillas REM» lists them. */
	private const SERIES = ['A', 'P', 'BM', 'BS', 'D'];

	/** A REM form weighs under 2 MB (2026 SA: 1.6 MB). Past this, a file is not copied to be read. */
	private const MAX_BYTES = 64 * 1024 * 1024;

	private const NOT_WRITABLE = 'No puedes crear planillas: no tienes permiso para escribir en la carpeta de planillas.';

	/** @var array<string, array{name: string, entries: list<array{codigo: string, hoja: string, fila: int, celdas: array<int, int>}>}> */
	private array $layouts = [];

	public function __construct(
		private IDBConnection $db,
		private IAppConfig $appConfig,
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
		private EstablishmentConfig $establishment,
		private Catalog $catalog,
		private FormVersions $versions,
		private ITempManager $tempManager,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private IJobList $jobs,
		private TeamFolder $teamFolder,
		private INotificationManager $notifications,
		private IAppManager $apps,
	) {
	}

	/**
	 * The folder at $path in the caller's own Files becomes the planilla
	 * folder. The job reads it at its next run.
	 *
	 * @return Status
	 * @throws RefusedException
	 */
	public function choose(string $path): array {
		$uid = (string)$this->userSession->getUser()?->getUID();
		try {
			$node = $this->rootFolder->getUserFolder($uid)->get($path);
		} catch (NotFoundException|NotPermittedException) {
			throw new RefusedException('No se encontró esa carpeta en tus archivos de Nextcloud.');
		}
		if (!$node instanceof Folder) {
			throw new RefusedException('Eso es un archivo, no una carpeta: elige la carpeta donde se guardan las planillas.');
		}

		$this->appConfig->setValueString(Application::APP_ID, self::KEY_OWNER, $uid);
		$this->appConfig->setValueInt(Application::APP_ID, self::KEY_FOLDER, $node->getId());

		return $this->status();
	}

	/**
	 * The series the centre reports, from now on $series: one the app does not read is dropped.
	 *
	 * @param list<string> $series
	 */
	public function report(array $series): void {
		$this->appConfig->setValueArray(Application::APP_ID, self::KEY_UNREPORTED, array_values(array_diff(self::SERIES, $series)));
	}

	/** @return list<string> the series the centre reports, in SERIES' order */
	private function reported(): array {
		return array_values(array_diff(self::SERIES, $this->appConfig->getValueArray(Application::APP_ID, self::KEY_UNREPORTED)));
	}

	/**
	 * «Configuración» → «Planillas y permisos»: status(), with series (each one and whether the centre reports it), groups (TeamFolder::choices(), null without the team
	 * folder «REM») and link, the folder in Files for a person who reaches it.
	 *
	 * @return array<string, mixed>
	 */
	public function settings(): array {
		$groups = $this->teamFolder->choices();
		$id = ($groups === null ? $this->folder() : $this->teamFolder->find())?->getId();
		$reached = $id !== null && $this->reach((string)$this->userSession->getUser()?->getUID(), $id) !== [];

		$reported = $this->reported();
		$series = array_map(static fn (string $serie): array => ['serie' => $serie, 'informa' => in_array($serie, $reported, true)], self::SERIES);

		return $this->status() + ['series' => $series, 'groups' => $groups, 'link' => $reached ? "/f/$id" : null];
	}

	/** «<año>/Serie <serie>» inside $root, a planillas folder, made when it is not there yet. */
	public function serieFolder(Folder $root, int $anio, string $serie): Folder {
		foreach ([(string)$anio, "Serie $serie"] as $name) {
			$root = $root->nodeExists($name) ? $root->get($name) : $root->newFolder($name);
			if (!$root instanceof Folder) {
				throw new RefusedException("En la carpeta de planillas hay un archivo llamado «{$name}»: cámbiale el nombre.");
			}
		}

		return $root;
	}

	/**
	 * «Crear»: the planilla of $serie for the month $mes of $anio, as the person asking reaches it, made from the
	 * blank form of the newest versión of that serie and year when its file is not there yet. The form is copied as
	 * DEIS published it. One at a time (a PostgreSQL advisory lock), so two people pressing at once make one file.
	 *
	 * @return array{enlace: string}
	 * @throws ForbiddenException
	 * @throws RefusedException
	 */
	public function create(int $anio, string $serie, int $mes): array {
		$begun = $this->begun($anio);
		if (!in_array($serie, self::SERIES, true) || !in_array($mes, self::months($serie), true)) {
			throw new RefusedException('No hay una planilla de esa serie en ese mes: la Serie P se informa en junio y diciembre.');
		}
		if (!in_array($serie, $this->reported(), true)) {
			throw new RefusedException("Este centro no informa la Serie $serie: márcala en «Planillas y permisos» para crear sus planillas.");
		}
		if ($mes > $begun) {
			throw new RefusedException('Ese mes todavía no empieza.');
		}
		$root = $this->destination() ?? throw new ForbiddenException(self::NOT_WRITABLE);
		$path = sprintf('%d/Serie %s/%d-%02d Serie %s.xlsm', $anio, $serie, $anio, $mes, $serie);

		$this->db->executeQuery('SELECT pg_advisory_lock(hashtext(?))', [self::CREATE_LOCK])->closeCursor();
		try {
			if ($root->nodeExists($path)) {
				$file = $root->get($path);
				if (!$file instanceof File) {
					throw new RefusedException("En la carpeta de planillas hay una carpeta llamada «{$file->getName()}»: cámbiale el nombre.");
				}
			} else {
				$version = $this->versions->newest($serie, $anio) ?? throw new RefusedException(
					sprintf('Todavía no hay un formulario oficial de la Serie %s de %d en esta instalación.', $serie, $anio),
				);
				$file = $this->serieFolder($root, $anio, $serie)->newFile(basename($path), $this->versions->form($version));
			}
		} catch (NotPermittedException) {
			throw new ForbiddenException(self::NOT_WRITABLE);
		} finally {
			$this->db->executeQuery('SELECT pg_advisory_unlock(hashtext(?))', [self::CREATE_LOCK])->closeCursor();
		}

		return ['enlace' => $this->link($file->getId(), $this->userSession->getUser())];
	}

	/** @return list<int> the months $serie is reported in: P's June and December, every other serie's twelve */
	private static function months(string $serie): array {
		return $serie === 'P' ? [6, 12] : range(1, 12);
	}

	/**
	 * Where «Crear» makes a planilla, as the person asking holds it: the team folder «REM», without one the chosen
	 * folder. Null when there is neither, or they may not write there.
	 */
	private function destination(): ?Folder {
		$id = ($this->teamFolder->find() ?? $this->folder())?->getId();
		foreach ($id === null ? [] : $this->reach((string)$this->userSession->getUser()?->getUID(), $id) as $node) {
			if ($node instanceof Folder && $node->isCreatable() && $node->isUpdateable()) {
				return $node;
			}
		}

		return null;
	}

	/**
	 * The path of this Nextcloud that opens the file $id: Euro-Office's editor page, as Files opens no .xlsm in it by
	 * default; with Euro-Office off for $user, the file in Files.
	 */
	public function link(int $id, ?IUser $user): string {
		return $this->apps->isEnabledForUser('eurooffice', $user) ? "/apps/eurooffice/$id" : "/f/$id?openfile=true";
	}

	/** link() of the file $id for the person asking; null when their own Files do not hold it (reach()). */
	public function linkForMe(int $id): ?string {
		$user = $this->userSession->getUser();

		return $user === null || $this->reach($user->getUID(), $id) === [] ? null : $this->link($id, $user);
	}

	/**
	 * The last month of $anio that has begun, 0 for none.
	 *
	 * @throws RefusedException for a year no screen offers
	 */
	private function begun(int $anio): int {
		$now = $this->time->getTime();
		$current = (int)gmdate('Y', $now);
		if ($anio < YearWindow::EARLIEST || $anio > $current + 1) {
			throw new RefusedException(sprintf('El año de las planillas debe estar entre %d y %d.', YearWindow::EARLIEST, $current + 1));
		}

		return match (true) {
			$anio < $current => 12,
			$anio > $current => 0,
			default => (int)gmdate('n', $now),
		};
	}

	/**
	 * A file was saved. When it is a spreadsheet of a planilla folder, its
	 * reading is queued, and the person in session is who a refusal of this
	 * version tells; with nobody in session (a job, occ), no one is.
	 */
	public function saved(File $file): void {
		// Asked of every save in the instance, so the name is looked at before any folder is.
		if (preg_match('/\.(ods|xls|xlsb|xlsm|xlsx|xltm|xltx)$/i', $file->getName()) !== 1 || !$this->holds($file->getId())) {
			return;
		}

		$id = $file->getId();
		$uid = $this->userSession->getUser()?->getUID();
		$this->atomic(function () use ($id, $uid): void {
			$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_planilla_save WHERE file_id = ?', [$id]);
			if ($uid !== null) {
				$this->db->executeStatement('INSERT INTO *PREFIX*estadistica_planilla_save (file_id, uid) VALUES (?, ?)', [$id, $uid]);
			}
		}, $this->db);
		$this->jobs->add(PlanillaJob::class, $id);
	}

	/** Reads the saved file $id, changed or not; one the folders no longer hold is left to scan(). */
	public function reread(int $id): void {
		$file = $this->files()[$id][0] ?? null;
		if ($file !== null) {
			$this->read($file, $this->context());
		}
	}

	/**
	 * The file $id as $uid holds it in their own Files: the team folder «REM»
	 * as them, or the chosen folder shared with them. None: no link to it.
	 *
	 * @return list<Node>
	 */
	public function reach(string $uid, int $id): array {
		return $this->rootFolder->getUserFolder($uid)->getById($id);
	}

	/**
	 * Reads the new and changed files of the team folder «REM» and of the chosen
	 * one, and forgets the ones gone. Outcomes are recorded, not thrown.
	 */
	public function scan(): void {
		// Read before the folders are listed: a save that lands after the listing has a new row id, and stays.
		$result = $this->db->executeQuery('SELECT id, file_id FROM *PREFIX*estadistica_planilla_save');
		$saves = [];
		while (($row = $result->fetch()) !== false) {
			$saves[(int)$row['id']] = (int)$row['file_id'];
		}
		$result->closeCursor();

		$files = array_map(static fn (array $found): File => $found[0], $this->files());
		foreach (array_keys(array_diff($saves, array_keys($files))) as $save) {
			$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_planilla_save WHERE id = ?', [$save]);
		}

		$result = $this->db->executeQuery('SELECT file_id, name, mtime, context FROM *PREFIX*estadistica_planilla');
		$known = [];
		while (($row = $result->fetch()) !== false) {
			$known[(int)$row['file_id']] = [(int)$row['mtime'], (string)$row['context'], (string)$row['name']];
		}
		$result->closeCursor();

		foreach (array_diff_key($known, $files) as $id => $_) {
			$this->atomic(function () use ($id): void {
				if ($this->forget($id)) {
					$this->jobs->add(ResumenJob::class);
				}
			}, $this->db);
			$this->notifications->markProcessed($this->notification($id));
		}

		$context = $this->context();
		foreach ($files as $id => $file) {
			[$mtime, $judged, $name] = $known[$id] ?? [null, '', ''];
			// A rename saves nothing, and the month a name starts with is part of the verdict.
			if ($mtime !== $file->getMTime() || !$this->stands($judged, $context)
				|| PlanillaReader::namedMonth($name) !== PlanillaReader::namedMonth($file->getName())) {
				$this->read($file, $context);
			}
		}
	}

	/** @return Status */
	public function status(): array {
		$owner = $this->appConfig->getValueString(Application::APP_ID, self::KEY_OWNER);
		$folder = $this->folder();
		$path = $folder === null ? null : $this->rootFolder->getUserFolder($owner)->getRelativePath($folder->getPath());

		$result = $this->db->executeQuery(
			'SELECT p.name, p.mtime, p.serie, p.anio, p.mes, p.estab, p.error, n.file_id AS newest FROM *PREFIX*estadistica_planilla p '
			. 'LEFT JOIN (' . QueryCompiler::PLANILLAS . ') n USING (file_id) '
			. 'ORDER BY p.anio DESC NULLS LAST, p.mes DESC, p.serie, p.mtime DESC, p.file_id DESC',
		);
		$files = [];
		while (($row = $result->fetch()) !== false) {
			$files[] = [
				'name' => (string)$row['name'],
				'mtime' => (int)$row['mtime'],
				'state' => match (true) {
					$row['error'] !== null => 'rechazado',
					$row['estab'] === null => 'en_llenado',
					$row['newest'] !== null => 'leido',
					default => 'reemplazado',
				},
				'serie' => $row['serie'],
				'anio' => $row['anio'] === null ? null : (int)$row['anio'],
				'mes' => $row['mes'] === null ? null : (int)$row['mes'],
				'error' => $row['error'],
			];
		}
		$result->closeCursor();

		return [
			'folder' => $path,
			'owner' => $owner === '' ? null : $owner,
			'error' => $owner !== '' && $folder === null
				? 'No se encuentra la carpeta de planillas elegida: se borró, o quien la eligió ya no tiene acceso a ella. Elige otra.'
				: null,
			'files' => $files,
		];
	}

	/**
	 * «Planillas REM»: the year $anio, the current one when null, as the person
	 * asking sees it. Each serie's months (P's June and December) say estado:
	 * «leida», «rechazada» (with motivo), «en_llenado», «falta», «deis» (no
	 * planilla, and DEIS published the month's figures) or null (not begun).
	 * The newest saved file of a serie and month gives them, a refused one only
	 * when no planilla of that month has its figures counted; cifras says where
	 * the month's figures come from. repetidas: the read files that say that
	 * serie and month when there are two or more, newest, which counts, first. crear: the person asking may make the
	 * month's planilla (create()). A file with no serie, month or year the
	 * route answers to place it by is in otros, and so is a refused one of a month of $anio
	 * that shows a planilla whose figures count. mes is the last month of $anio that has begun.
	 * informa: the centre reports the serie (report()); without it the serie has no month, and rechazadas
	 * leaves its files out.
	 *
	 * @return Year
	 * @throws RefusedException
	 */
	public function year(?int $anio = null): array {
		$current = (int)gmdate('Y', $this->time->getTime());
		$anio ??= $current;
		$begun = $this->begun($anio);

		$result = $this->db->executeQuery('SELECT file_id, mtime, context, serie, anio, mes, estab, error FROM *PREFIX*estadistica_planilla');
		$known = [];
		while (($row = $result->fetch()) !== false) {
			$known[(int)$row['file_id']] = $row;
		}
		$result->closeCursor();

		// The newest file first, as QueryCompiler::PLANILLAS picks the one that counts.
		$files = $this->files();
		uksort($files, static fn (int $a, int $b): int => [$files[$b][0]->getMTime(), $b] <=> [$files[$a][0]->getMTime(), $a]);

		$months = $placed = $refusedBeside = $read = $readFiles = $loose = [];
		$anios = [$current - 1 => true, $current => true];
		foreach ($files as $id => [$file, $carpeta]) {
			$row = $known[$id] ?? null;
			// '' is the context of a file Nextcloud did not hand over: not read yet either.
			$judged = $row !== null && (int)$row['mtime'] === $file->getMTime() && $row['context'] !== '';
			$named = preg_match(PlanillaReader::NAMED, $file->getName(), $month) === 1;
			$serie = $row['serie'] ?? (preg_match('/\b' . PlanillaReader::SERIE . '/i', "$carpeta/{$file->getName()}", $match) === 1 ? strtoupper($match[1]) : null);
			$of = isset($row['anio']) ? (int)$row['anio'] : ($named ? (int)$month[1] : null);
			$mes = isset($row['mes']) ? (int)$row['mes'] : ($named ? (int)$month[2] : null);
			$state = match (true) {
				!$judged => 'en_llenado',
				$row['error'] !== null => 'rechazada',
				$row['estab'] === null => 'en_llenado',
				default => 'leida',
			};
			$entry = [
				'id' => $id,
				'serie' => $serie,
				'estado' => $state,
				'motivo' => $state === 'rechazada' ? (string)$row['error'] : null,
				'carpeta' => $carpeta,
				'nombre' => $file->getName(),
				'context' => (string)($row['context'] ?? ''),
			];

			// A year the route refuses has no screen of its own: the file is listed apart.
			$shown = $of !== null && $of >= YearWindow::EARLIEST && $of <= $current + 1;
			if ($serie === null || !$shown || $mes === null || !in_array($mes, self::months($serie), true)) {
				$loose[] = $entry;
				continue;
			}
			$months["$serie $of $mes"][] = $entry;
			if ($state === 'leida') {
				$readFiles["$serie $of $mes"][] = $entry;
			}
			// A planilla read before and saved since keeps its figures until it is read again.
			if ($row !== null && $row['error'] === null && $row['estab'] !== null) {
				$read["$serie $of $mes"] = true;
			}
			$anios[$of] = true;
		}
		ksort($anios);
		foreach ($months as $key => $entries) {
			// A refused file never takes the month of a planilla whose figures count: it is listed apart.
			$refusedBeside[$key] = isset($read[$key]) ? array_filter($entries, static fn (array $entry): bool => $entry['estado'] === 'rechazada') : [];
			$placed[$key] = array_values(array_diff_key($entries, $refusedBeside[$key]))[0];
		}

		$deis = $this->deisMonths($anio);
		$writes = $this->destination() !== null;
		$reported = $this->reported();
		$series = [];
		$apart = $loose;
		foreach (self::SERIES as $serie) {
			$meses = [];
			$informa = in_array($serie, $reported, true);
			$form = $writes && $this->versions->newest($serie, $anio) !== null;
			foreach ($informa ? self::months($serie) : [] as $mes) {
				$key = "$serie $anio $mes";
				$entry = $placed[$key] ?? null;
				$apart = [...$apart, ...$refusedBeside[$key] ?? []];
				$published = isset($deis["$serie $mes"]);
				$meses[] = [
					'mes' => $mes,
					'estado' => $entry['estado'] ?? match (true) {
						$published => 'deis',
						$mes <= $begun => 'falta',
						default => null,
					},
					'motivo' => $entry['motivo'] ?? null,
					'cifras' => isset($read[$key]) ? 'planilla' : ($published ? 'deis' : null),
					'archivo' => $entry === null ? null : $this->shown($entry),
					'repetidas' => count($readFiles[$key] ?? []) > 1 ? array_map($this->shown(...), $readFiles[$key]) : [],
					'crear' => $form && $entry === null && $mes <= $begun,
				];
			}
			$series[] = ['serie' => $serie, 'informa' => $informa, 'meses' => $meses];
		}

		// A file no serie can be told of is counted: it may be a reported one's.
		$refused = static fn (array $entry): bool => $entry['estado'] === 'rechazada'
			&& ($entry['serie'] === null || in_array($entry['serie'], $reported, true));

		return [
			'anio' => $anio,
			'mes' => $begun,
			'anios' => array_keys($anios),
			'rechazadas' => count(array_filter(array_merge($placed, $loose, ...array_values($refusedBeside)), $refused)),
			'series' => $series,
			'otros' => array_map(fn (array $entry): array => [
				'estado' => $entry['estado'],
				'motivo' => $entry['motivo'],
				'archivo' => $this->shown($entry),
			], $apart),
		];
	}

	/**
	 * A file as the year shows it. Its link, and whether it opens to edit, are
	 * what the person asking holds (reach()).
	 *
	 * @param array{id: int, serie: ?string, nombre: string, carpeta: string, context: string} $entry
	 * @return PlanillaFile
	 */
	private function shown(array $entry): array {
		$uid = (string)$this->userSession->getUser()?->getUID();
		$nodes = $this->reach($uid, $entry['id']);
		$version = strstr(ltrim($entry['context'], '?'), ' ', true);

		return [
			'nombre' => $entry['nombre'],
			'carpeta' => str_replace('/', ' / ', $entry['carpeta']),
			'version' => $version === false ? null : FormVersions::identity($version)['version'],
			'enlace' => $nodes === [] ? null : $this->link($entry['id'], $this->userSession->getUser()),
			'puede_editar' => array_filter($nodes, static fn (Node $node): bool => $node->isUpdateable()) !== [],
		];
	}

	/**
	 * The months of $anio DEIS published a figure of the establishment's for.
	 *
	 * @return array<string, true> keyed «serie mes»
	 */
	private function deisMonths(int $anio): array {
		$local = $this->establishment->get();
		if (!$local->isConfigured()) {
			return [];
		}

		$result = $this->db->executeQuery(
			'SELECT DISTINCT serie, mes FROM *PREFIX*estadistica_rem WHERE estab = ? AND anio = ? AND ' . QueryExecutor::written(),
			[(int)$local->deisCode, $anio],
		);
		$months = [];
		while (($row = $result->fetch()) !== false) {
			$months[$row['serie'] . ' ' . (int)$row['mes']] = true;
		}
		$result->closeCursor();

		return $months;
	}

	/**
	 * Every file of the team folder «REM» and of the chosen one, at any depth,
	 * with the folder it lies in: «REM/2027/Serie A», or the path in its
	 * chooser's Files. Keyed by file id: the chosen folder may be, or lie
	 * inside, the team folder.
	 *
	 * @return array<int, array{File, string}>
	 */
	private function files(): array {
		$files = [];
		$team = $this->teamFolder->find();
		if ($team !== null) {
			$files += $this->filesIn($team, TeamFolder::MOUNT_POINT);
		}
		$chosen = $this->folder();
		if ($chosen !== null) {
			$owner = $this->appConfig->getValueString(Application::APP_ID, self::KEY_OWNER);
			$files += $this->filesIn($chosen, trim((string)$this->rootFolder->getUserFolder($owner)->getRelativePath($chosen->getPath()), '/'));
		}

		return $files;
	}

	/** Whether the file $id lies, at any depth, in the team folder «REM» or in the chosen one. */
	private function holds(int $id): bool {
		// getById() asks the mounts of people and this one is nobody's: its cache, jailed to the folder, answers.
		$team = $this->teamFolder->find();
		if ($team !== null && $team->getStorage()->getCache()->get($id) !== false) {
			return true;
		}

		return ($this->folder()?->getById($id) ?? []) !== [];
	}

	/** The chosen folder as its owner sees it, or null: none chosen, or it cannot be reached. */
	private function folder(): ?Folder {
		$owner = $this->appConfig->getValueString(Application::APP_ID, self::KEY_OWNER);
		$id = $this->appConfig->getValueInt(Application::APP_ID, self::KEY_FOLDER);
		if ($owner === '' || $id === 0) {
			return null;
		}

		try {
			$node = $this->rootFolder->getUserFolder($owner)->getFirstNodeById($id);
		} catch (Throwable) {
			// The owner was deleted, or their storage cannot be set up.
			return null;
		}

		return $node instanceof Folder ? $node : null;
	}

	/** @return array<int, array{File, string}> every file under $folder, at any depth, by its id, with its folder's path from $path */
	private function filesIn(Folder $folder, string $path): array {
		$files = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof Folder) {
				$files += $this->filesIn($node, "$path/{$node->getName()}");
			} elseif ($node instanceof File) {
				$files[$node->getId()] = [$node, $path];
			}
		}

		return $files;
	}

	/**
	 * What every verdict depends on beyond the file itself: the configured
	 * establishment. The salt changes when what a verdict keeps does, so every
	 * file is read once again.
	 */
	private function context(): string {
		return hash('sha256', 'v2 ' . $this->establishment->get()->deisCode);
	}

	/**
	 * The context of a verdict on a form of the versión $name, led by «?» when
	 * it waits for that version: the name, and as much of $context as the
	 * column holds beside it.
	 */
	private static function judged(string $name, string $context): string {
		return $name . ' ' . substr($context, 0, 32);
	}

	/** Whether the verdict $judged holds under $context: judged under it, and not waiting for a version that has arrived. */
	private function stands(string $judged, string $context): bool {
		$name = strstr($judged, ' ', true);
		if ($name === false) {
			return $judged === $context;
		}

		return $judged === self::judged($name, $context) && ($name[0] !== '?' || $this->layout(substr($name, 1)) === null);
	}

	/**
	 * The diccionario of the version $name: the one held beside its form, else
	 * the yearly zip's when it is that same version.
	 *
	 * @return ?array{name: string, entries: list<array{codigo: string, hoja: string, fila: int, celdas: array<int, int>}>}
	 */
	private function layout(string $name): ?array {
		if (!isset($this->layouts[$name])) {
			$layout = $this->versions->layout($name);
			if ($layout === null) {
				['serie' => $serie, 'anio' => $anio, 'version' => $version] = FormVersions::identity($name);
				$zip = $this->catalog->layout($anio, $serie);
				if ($zip === null || preg_match('/_V(\d+(?:\.\d+)*)/i', $zip['name'], $match) !== 1 || $match[1] !== $version) {
					return null;
				}
				$layout = $zip;
			}
			$this->layouts[$name] = $layout;
		}

		return $this->layouts[$name];
	}

	private function read(File $file, string $context): void {
		// Taken before the content is: a save that lands during the reading replaces it, and waits for its own.
		$save = $this->db->executeQuery('SELECT id, uid FROM *PREFIX*estadistica_planilla_save WHERE file_id = ?', [$file->getId()])->fetch() ?: null;
		if ($file->getSize() > self::MAX_BYTES) {
			$this->record($file, $save, $context, null, null, 'El archivo pesa más de 64 MB: un formulario REM pesa menos de 2 MB.');
			return;
		}

		$local = $this->localCopy($file);
		if ($local === null) {
			// Ours, not the file's (a save in progress locks it, or its storage is down): judged again at the next run.
			$this->record($file, $save, '', null, null, 'No se pudo leer el archivo de Nextcloud; se vuelve a intentar en la próxima hora.');
			return;
		}

		$missing = null;
		$form = null;
		try {
			$xlsx = XlsxReader::open($local);
			$form = PlanillaReader::form($xlsx);
			$planilla = PlanillaReader::read(
				$xlsx,
				$this->establishment->get()->deisCode,
				function (int $anio, string $serie, string $version) use (&$missing): ?array {
					$name = FormVersions::nameOf($serie, $anio, $version);
					$layout = $this->layout($name);
					$missing = $layout === null ? $name : null;

					return $layout;
				},
				$file->getName(),
			);
			// A blank form keeps what it says, with no establishment: it counts for nothing.
			$this->record($file, $save, $this->contextOf($form, $context, $missing), $form, $planilla, null);
		} catch (RefusedException $e) {
			$this->record($file, $save, $this->contextOf($form, $context, $missing), $form, null, $e->getMessage());
		} catch (Throwable $e) {
			$this->logger->warning('Reading the planilla {name} failed', ['name' => $file->getName(), 'exception' => $e]);
			$this->record($file, $save, $context, null, null, 'La planilla no se pudo leer por un error interno; el detalle quedó en el registro del servidor.');
		} finally {
			unlink($local);
		}
	}

	/**
	 * @param ?array{serie: string, anio: int, version: string} $form what the file's NOMBRE sheet says, null for no REM form
	 * @param ?string $missing the version whose diccionario the reading asked for and this install lacks
	 */
	private function contextOf(?array $form, string $context, ?string $missing): string {
		if ($missing !== null) {
			return self::judged("?$missing", $context);
		}

		return $form === null ? $context : self::judged(FormVersions::nameOf($form['serie'], $form['anio'], $form['version']), $context);
	}

	/**
	 * A local copy of $file for XlsxReader, which reads a path; null when
	 * Nextcloud would not hand it over. A denied or locked file is expected;
	 * any other failure to open it (its storage is unavailable, its encryption
	 * fails) is logged.
	 */
	private function localCopy(File $file): ?string {
		$local = $this->tempManager->getTemporaryFile('.xlsx');
		try {
			$source = $file->fopen('r');
		} catch (NotPermittedException|LockedException) {
			$source = false;
		} catch (Throwable $e) {
			$this->logger->warning('Opening the planilla {name} failed', ['name' => $file->getName(), 'exception' => $e]);
			$source = false;
		}
		$target = $local === false ? false : fopen($local, 'wb');

		$copied = $source !== false && $target !== false && stream_copy_to_stream($source, $target) !== false;
		foreach ([$source, $target] as $stream) {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
		if (!$copied && is_string($local)) {
			unlink($local);
		}

		return $copied ? (string)$local : null;
	}

	/**
	 * A file's verdict and its figures, together, then what its saver is told.
	 *
	 * @param ?array<string, mixed> $save the row of who saved the version read, if anybody
	 * @param ?array{serie: string, anio: int, version: string, mes: ?int} $form what its NOMBRE sheet says
	 * @param ?array{serie: string, anio: int, mes: int, estab: int, rows: list<list<int|string|null>>} $planilla null for a refused file and a blank form
	 */
	private function record(File $file, ?array $save, string $context, ?array $form, ?array $planilla, ?string $error): void {
		$id = $file->getId();
		$this->atomic(function () use ($file, $id, $context, $form, $planilla, $error): void {
			$was = $this->forget($id);
			$this->db->executeStatement(
				'INSERT INTO *PREFIX*estadistica_planilla (file_id, name, mtime, context, serie, anio, mes, estab, error, checked_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
				[$id, mb_substr($file->getName(), 0, 255), $file->getMTime(), $context, $form['serie'] ?? null, $form['anio'] ?? null, $form['mes'] ?? null, $planilla['estab'] ?? null, $error, $this->time->getTime()],
			);
			if ($planilla !== null && $planilla['rows'] !== []) {
				$this->insert($id, $planilla);
			}
			if ($was || $planilla !== null) {
				$this->jobs->add(ResumenJob::class);
			}
		}, $this->db);
		// Nextcloud not handing the file over is no verdict ('' above): the save waits for one.
		if ($context !== '') {
			$this->tell($file, $save, $error);
		}
	}

	/**
	 * A verdict takes the save it judged, once, whoever reads first (the save's
	 * job or the hourly one). A refusal of it notifies the saver; a file read
	 * needs no notification any more. A refusal with no save, a file judged again
	 * by itself, leaves what they were told.
	 *
	 * @param ?array<string, mixed> $save
	 */
	private function tell(File $file, ?array $save, ?string $error): void {
		$taken = $save !== null
			&& $this->db->executeStatement('DELETE FROM *PREFIX*estadistica_planilla_save WHERE id = ?', [(int)$save['id']]) > 0;
		if ($error !== null && !$taken) {
			return;
		}

		$notification = $this->notification($file->getId());
		$this->notifications->markProcessed($notification);
		if ($error !== null) {
			$this->notifications->notify($notification
				->setUser((string)$save['uid'])
				->setDateTime($this->time->getDateTime())
				->setSubject('planilla_refused', ['name' => $file->getName(), 'reason' => $error]));
		}
	}

	/** The notification about the file $id, to find it or to fill. */
	private function notification(int $id): INotification {
		return $this->notifications->createNotification()->setApp(Application::APP_ID)->setObject('planilla', (string)$id);
	}

	/**
	 * The figures go in as one JSON document through jsonb_to_recordset, as
	 * Catalog's labels do: a planilla has a few thousand rows at most. Every
	 * value is bound.
	 *
	 * @param array{serie: string, anio: int, mes: int, estab: int, rows: list<list<int|string|null>>} $planilla
	 */
	private function insert(int $id, array $planilla): void {
		$columns = array_map(static fn (int $i): string => sprintf('col%02d', $i), range(1, RemReader::COLUMNS));
		$rows = array_map(
			static fn (array $row): array => ['codigo' => $row[2], ...array_combine($columns, array_slice($row, 3))],
			$planilla['rows'],
		);

		$this->db->executeStatement(
			sprintf(
				'INSERT INTO *PREFIX*estadistica_planilla_rem (file_id, serie, anio, mes, estab, codigo, %1$s) '
				. 'SELECT CAST(? AS bigint), ?, CAST(? AS smallint), CAST(? AS smallint), CAST(? AS integer), t.codigo, %2$s '
				. 'FROM jsonb_to_recordset(CAST(? AS jsonb)) AS t(codigo text, %3$s)',
				implode(', ', $columns),
				implode(', ', array_map(static fn (string $column): string => "t.$column", $columns)),
				implode(', ', array_map(static fn (string $column): string => "$column numeric", $columns)),
			),
			[$id, $planilla['serie'], $planilla['anio'], $planilla['mes'], $planilla['estab'], json_encode($rows, JSON_THROW_ON_ERROR)],
		);
	}

	/** Forgets a file's verdict and figures; true when it was leído, so a local series changes. */
	private function forget(int $id): bool {
		$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_planilla_rem WHERE file_id = ?', [$id]);
		$leido = $this->db->executeStatement('DELETE FROM *PREFIX*estadistica_planilla WHERE file_id = ? AND error IS NULL AND estab IS NOT NULL', [$id]) > 0;
		$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_planilla WHERE file_id = ?', [$id]);

		return $leido;
	}
}
