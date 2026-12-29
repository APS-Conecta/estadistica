<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Migration;

use Closure;
use OCP\BackgroundJob\IJobList;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Drops estadistica_archivo and estadistica_archivo_cifra, with the queued reads of their files (#268). */
class Version000022Date20261229233000 extends SimpleMigrationStep {
	public function __construct(
		private IJobList $jobs,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		foreach (['estadistica_archivo_cifra', 'estadistica_archivo'] as $table) {
			if ($schema->hasTable($table)) {
				$schema->dropTable($table);
			}
		}

		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->jobs->remove('OCA\Estadistica\BackgroundJob\ArchivoJob');
	}
}
