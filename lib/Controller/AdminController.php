<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Controller;

use APS\Common\Refuses;
use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Form\FormCheck;
use OCA\Estadistica\Form\HandLoad;
use OCA\Estadistica\Goals\Configuracion;
use OCA\Estadistica\Goals\ResumenStore;
use OCA\Estadistica\Piv\PivImporter;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Service\Archivos;
use OCA\Estadistica\Service\DroppedFiles;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\TeamFolder;
use OCA\Estadistica\Service\YearWindow;
use OCA\Estadistica\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The admin section's actions: its writes, and the ingest state it reads.
 * Every public method carries
 * #[AuthorizedAdminSetting(settings: AdminSettings::class)] and nothing else
 * that decides who may call it: NC core lets a real admin through, lets a
 * member of any group an admin delegated the section to through, and answers
 * 403 to everyone else (SecurityMiddleware). A hand-written admin check beside
 * it would refuse every delegate — IntraVox's SettingsApiController does
 * exactly that — so there is none, and MetadataTest fails a method without the
 * attribute (docs/adr/0003). The check's name is not even written here: the
 * a10 gate greps this directory for it.
 *
 * CSRF stays on: the section's own requests carry the token, and an API client
 * sends OCS-APIRequest: true, which NC accepts in its place.
 */
class AdminController extends Controller {
	use Refuses;

	public function __construct(
		IRequest $request,
		private YearWindow $window,
		private DroppedFiles $drops,
		private IngestStateMapper $states,
		private DeisRepository $deis,
		private Catalog $catalog,
		private Register $register,
		private PivImporter $piv,
		private Configuracion $configuracion,
		private Planillas $planillas,
		private ResumenStore $resumen,
		private Archivos $archivos,
		private FormCheck $forms,
		private HandLoad $handLoad,
		private TeamFolder $teamFolder,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The first year of REM history this install keeps. Widening makes the
	 * REM job look the new years up at DEIS within the hour, rather than at the
	 * next daily check, and load them in the background, one (año, serie) at a
	 * time. Narrowing makes it drop the years left outside. This only records
	 * the choice — the job acts on it.
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function window(int $firstYear = 0): JSONResponse {
		return $this->attempt(function () use ($firstYear): array {
			$this->window->choose($firstYear);
			$this->deis->recheck();
			return $this->window->toArray();
		});
	}

	/**
	 * A file the admin put in their own Files and picked there. The platform's
	 * picker hands over a path, never bytes.
	 * - A REM zip is checked now: a zip, with Serie A, BM, BS, D or P, of a year inside
	 *   the window. A wrong file is refused in this request, in Spanish. A
	 *   right one loads in the background, one serie per hourly run (RemJob).
	 * - A Base de Establecimientos loads now.
	 * - FONASA's «Inscritos APS» CSV loads now. Any other header is refused
	 *   whole, with nothing stored (a11, docs/adr/0007).
	 * - A year's Metas Sanitarias file (JSON) loads now, replacing that year's
	 *   metas; its commitments stay (a9, docs/adr/0008).
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function drop(string $path = ''): JSONResponse {
		return $this->attempt(fn (): array => $this->drops->accept($path));
	}

	/**
	 * Every (año, serie) this install knows about: what is loaded, its fecha de
	 * corte and row count, whether it is incompleto, and what the last attempt
	 * did; beside each, its dictionary and how many of its códigos are left
	 * «sin descripción» (a6). Also the Base de Establecimientos, when DEIS was
	 * last checked, and what that check could not do. A failure is never
	 * silent (a4): a check that cannot reach DEIS must not read as a quiet day
	 * (docs/adr/0005). And the PIV: FONASA's cortes, and this install's
	 * establishment's figures, FONASA's beside the ones typed here. And the
	 * Archivos de la unidad.
	 * And the versión de formulario in use per serie, with what failed.
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function ingests(): JSONResponse {
		return $this->attempt(fn (): array => [
			'ingests' => array_map(static fn (IngestState $state): array => $state->toClient(), $this->states->findAll()),
			'dictionaries' => $this->catalog->status(),
			'register' => $this->register->status(),
			'deis' => $this->deis->status(),
			'piv' => $this->piv->status(),
			'archivos' => $this->archivos->status(),
			'resumen' => $this->resumen->status(),
			'forms' => $this->forms->status(),
		]);
	}

	/** «Configuración» → «Formularios del DEIS», as FormCheck::status serves it. */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function forms(): JSONResponse {
		return $this->attempt(fn (): array => $this->forms->status());
	}

	/**
	 * A versión de formulario and its diccionario, both picked in the caller's
	 * own Files, checked and kept at once (HandLoad). A refused pair stores
	 * nothing; a version already held is not replaced, and «added» says so.
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function addForm(string $form = '', string $dictionary = ''): JSONResponse {
		return $this->attempt(fn (): array => $this->handLoad->load($form, $dictionary) + $this->forms->status());
	}

	/**
	 * The folder where the establishment saves its planillas, picked in the
	 * caller's own Files with the platform's picker, which hands over a path.
	 * The job reads it at its next run, as the person who chose it (docs/adr/0010).
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function planillas(string $path = ''): JSONResponse {
		return $this->attempt(function () use ($path): array {
			$this->planillas->choose($path);
			return $this->planillas->settings();
		});
	}

	/** «Configuración» → «Planillas y permisos», as Planillas::settings serves it. */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function planillaSettings(): JSONResponse {
		return $this->attempt(fn (): array => $this->planillas->settings());
	}

	/**
	 * The groups chosen to fill the planillas, written as the groups of the team folder «REM» (TeamFolder::choose),
	 * which are the only record of the choice.
	 *
	 * @param list<string> $groups
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function planillaGroups(array $groups = []): JSONResponse {
		return $this->attempt(function () use ($groups): array {
			$this->teamFolder->choose(array_values(array_map(strval(...), $groups)));
			return $this->planillas->settings();
		});
	}

	/**
	 * The series ticked in «Planillas y permisos» as the ones the centre reports (Planillas::report).
	 *
	 * @param list<string> $series
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function planillaSeries(array $series = []): JSONResponse {
		return $this->attempt(function () use ($series): array {
			$this->planillas->report(array_values(array_map(strval(...), $series)));
			return $this->planillas->settings();
		});
	}

	/**
	 * A CSV, or sheet $hoja of an XLSX (its first when $hoja is ''), in the
	 * caller's own Files, picked with the platform's picker, which hands over
	 * a path, becomes the Archivo de la unidad $nombre. It is read now: a file
	 * of the wrong shape or over a limit is refused whole, in Spanish, with
	 * nothing stored (docs/adr/0011).
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function archivo(string $path = '', string $nombre = '', string $hoja = ''): JSONResponse {
		return $this->attempt(fn (): array => $this->archivos->register($path, $nombre, $hoja));
	}

	/** The sheets of the XLSX at $path in the caller's own Files, in workbook order, for the admin to pick one. */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function archivoSheets(string $path = ''): JSONResponse {
		return $this->attempt(fn (): array => $this->archivos->sheets($path));
	}

	/**
	 * «Leer ahora»: reads the Archivo de la unidad $id (archivo-<id>) again at
	 * once. A refused version keeps the last good read, with its reason.
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function readArchivo(string $id): JSONResponse {
		return $this->attempt(function () use ($id): array {
			$this->archivos->reread($id);
			return $this->archivos->status();
		});
	}

	/** The preguntas whose consulta asks the Archivo de la unidad $id (archivo-<id>), for «Quitar» to name before it removes it. */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function archivoPreguntas(string $id): JSONResponse {
		return $this->attempt(fn (): array => $this->archivos->preguntas($id));
	}

	/** Removes the Archivo de la unidad $id (archivo-<id>) and its cifras; the file stays in Files. */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function removeArchivo(string $id): JSONResponse {
		return $this->attempt(fn (): array => $this->archivos->remove($id));
	}

	/**
	 * This install's establishment's inscritos at 31 December of $year, as an
	 * admin typed them. They replace what was typed before for that corte, and
	 * a cell left out goes back to FONASA's figure. They count for this
	 * establishment's own series only (owner, Slice 8, docs/adr/0007). Refused
	 * while no establishment is configured.
	 *
	 * @param list<mixed> $cells each {edad, sexo, inscritos}
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function piv(int $year = 0, array $cells = []): JSONResponse {
		return $this->attempt(function () use ($year, $cells): array {
			$this->piv->enter($year, $cells);
			return $this->piv->status();
		});
	}

	/** «Configuración» → «Metas Sanitarias», as Configuracion::view serves it. */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function metas(): JSONResponse {
		return $this->attempt(fn (): array => $this->configuracion->view() + ['resumen' => $this->resumen->status()]);
	}

	/**
	 * Writes what «Configuración» typed for $year, the year each figure
	 * belongs to, and answers the page again. Only the keys an item carries
	 * change. A numerador or denominador the REM gives is refused (a10, a11).
	 *
	 * @param list<mixed> $commitments each {codigo, meta?, denominador?, cumplimiento?, numerador?, proyeccion?, cumplio?}
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function goals(int $year = 0, array $commitments = []): JSONResponse {
		return $this->attempt(fn (): array => $this->configuracion->save($year, $commitments) + ['resumen' => $this->resumen->status()]);
	}
}
