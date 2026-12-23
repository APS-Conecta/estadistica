<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\BackgroundJob;

use OCA\Estadistica\Service\Planillas;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Reads one saved planilla (Planillas::reread), queued by its save. Its
 * argument is the file id, so Nextcloud keeps one queued reading per file and
 * the saves that arrive before it runs share it.
 */
class PlanillaJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private Planillas $planillas,
	) {
		parent::__construct($time);
		// As ArchivoJob: two reads at once would wait on each other's transaction for nothing.
		$this->setAllowParallelRuns(false);
	}

	#[\Override]
	protected function run($argument): void {
		$this->planillas->reread((int)$argument);
	}
}
