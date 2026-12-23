<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\BackgroundJob;

use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Form\FormCheck;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\RemImporter;
use OCA\Estadistica\Service\Archivos;
use OCA\Estadistica\Service\DroppedFiles;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\YearWindow;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The only scheduled work in the app, declared in info.xml (acceptance a18:
 * nothing on the host's scheduler).
 *
 * Each hourly tick first reads the establishment's planilla folders, the team
 * folder «REM» and the chosen one (docs/adr/0013), through Planillas::scan:
 * only their new and changed files are read, so a quiet tick there costs one
 * listing per folder and subfolder and two small queries. A failure there is
 * logged and never stops the REM work, and so does a failure of the Archivos
 * de la unidad's catch-up that follows (Archivos::catchUp): only a file whose
 * etag changed is read. Then it does at most ONE unit of REM work, the first
 * of these that applies:
 *
 * 1. **Forget a year the window no longer keeps**, the oldest first. Its rows,
 *    its state and its kept ETag go together. Narrowing happens here, never in
 *    the request (the Window decision), and a window that slides with the
 *    calendar lets its oldest year go the same way.
 * 2. **Load one queued (año, serie)**, the newest year first. Before it, what
 *    is stored is made the configured establishment's alone
 *    (RemImporter::keepOnly); without one nothing is loaded and the queue
 *    waits. It is read from the admin's drop when there is one, and otherwise
 *    from DEIS by Range (docs/adr/0005).
 * 3. **Check DEIS, once a day** (DeisRepository::check). The check queues what
 *    changed, and the next ticks load it. The same tick takes the new versiones
 *    de formulario (FormCheck, docs/adr/0012).
 *
 * Otherwise the tick touches no network, only two indexed queries.
 *
 * Outcomes are the importer's to record. RemImporter never throws for a
 * member, and a pair that cannot even start is recorded through fail(). What
 * can still reach this job's runner is a failure to record one, meaning the
 * database itself is failing, and Nextcloud's runner logs it.
 */
class RemJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private IngestStateMapper $states,
		private DroppedFiles $drops,
		private RemImporter $importer,
		private DeisRepository $deis,
		private YearWindow $window,
		private Planillas $planillas,
		private Archivos $archivos,
		private LoggerInterface $logger,
		private FormCheck $forms,
		private EstablishmentConfig $establishment,
	) {
		parent::__construct($time);

		$this->setInterval(3600);
		// The owner's cadence: REMs publish monthly and semi-annually, and people
		// consult sometimes, so the tick is hourly and mostly does nothing.
		// TIME_SENSITIVE so it runs around the clock, not only in the 05–09 UTC
		// maintenance window. This is decided here, at the class's creation,
		// because Nextcloud ratchets it: the flag flips to insensitive once and
		// nothing resets it (JobList::setLastRun), so a change needs a new job
		// class.
		$this->setTimeSensitivity(self::TIME_SENSITIVE);
		// Two runs at once would load the same (año, serie) twice over.
		$this->setAllowParallelRuns(false);
	}

	#[\Override]
	protected function run($argument): void {
		try {
			$this->planillas->scan();
		} catch (Throwable $e) {
			$this->logger->warning('Reading the planilla folders failed', ['exception' => $e]);
		}
		try {
			$this->archivos->catchUp();
		} catch (Throwable $e) {
			$this->logger->warning('Reading the Archivos de la unidad again failed', ['exception' => $e]);
		}

		$outside = $this->oldestOutsideTheWindow();
		if ($outside !== null) {
			// The rows go last: they are what makes the year «outside», so a tick
			// that dies part-way finds it again and forgets it whole. Rows first
			// stranded the kept ETag, and a year widened back read as unchanged.
			$this->deis->forget($outside);
			$this->drops->remove($outside);
			$this->importer->forget($outside);
			return;
		}

		$ours = $this->establishment->get();
		if ($ours->isConfigured()) {
			$this->importer->keepOnly((int)$ours->deisCode);
		}

		$next = $this->states->nextPending();
		if ($next === null) {
			$this->drops->removeStale();
		} elseif ($ours->isConfigured()) {
			$this->load($next->getAnio(), $next->getSerie());
			return;
		}

		if ($this->deis->checkDue()) {
			$this->deis->check();
			$this->forms->check();
		}
	}

	private function oldestOutsideTheWindow(): ?int {
		$first = $this->window->firstYear();
		$outside = array_filter(
			array_map(static fn (IngestState $state): int => $state->getAnio(), $this->states->findAll()),
			static fn (int $year): bool => $year < $first,
		);

		return $outside === [] ? null : min($outside);
	}

	private function load(int $year, string $serie): void {
		try {
			$local = $this->drops->localCopyOf($year);
		} catch (RefusedException $e) {
			$this->importer->fail($year, $serie, $e->getMessage());
			return;
		}

		if ($local === null) {
			$this->fromDeis($year, $serie);
			return;
		}

		try {
			$this->importer->import(new LocalRange($local), $year, $serie, IngestState::ORIGIN_FILE);
		} finally {
			unlink($local);
		}

		// The drop served every series it queued once none of its year is still
		// waiting. A pair a newer drop re-queued keeps its file for the next tick,
		// and so does a serie whose load broke on our side: the next queue of the
		// year retries the admin's file instead of falling back to DEIS's copy.
		if (!$this->states->hasPending($year) && !$this->brokeOnOurSide($year)) {
			$this->drops->remove($year);
		}
	}

	private function brokeOnOurSide(int $year): bool {
		foreach ($this->states->findAll() as $state) {
			if ($state->getAnio() === $year && RemImporter::brokeOnOurSide($state)) {
				return true;
			}
		}

		return false;
	}

	private function fromDeis(int $year, string $serie): void {
		try {
			$zip = $this->deis->zip($year);
		} catch (RefusedException $e) {
			$this->importer->fail($year, $serie, $e->getMessage());
			return;
		}

		$this->importer->import($zip, $year, $serie, IngestState::ORIGIN_DEIS);
	}
}
