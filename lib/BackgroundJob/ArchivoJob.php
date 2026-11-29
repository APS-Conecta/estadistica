<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\BackgroundJob;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Service\Archivos;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Reads an Archivo de la unidad again (Archivos::reread), queued by
 * ArchivoListener when its file is saved. Its argument is the fuente id.
 */
class ArchivoJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private Archivos $archivos,
	) {
		parent::__construct($time);
		// Two reads at once would wait on each other's transaction for nothing.
		$this->setAllowParallelRuns(false);
	}

	#[\Override]
	protected function run($argument): void {
		try {
			$this->archivos->reread((string)$argument);
		} catch (RefusedException) {
			// The fuente was removed after the save that queued this read.
		}
	}
}
