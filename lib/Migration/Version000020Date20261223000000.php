<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Migration;

use Closure;
use OCA\Estadistica\BackgroundJob\ResumenJob;
use OCP\BackgroundJob\IJobList;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * What Configuración types beside the meta comprometida: the numerador the REM
 * does not give, the projection to December and «Cumple la de <año>». The rows
 * typed before stay as they are. The stored Resumen is rebuilt: its meta
 * mínima starts from the projection.
 */
class Version000020Date20261223000000 extends SimpleMigrationStep {
	public function __construct(
		private IJobList $jobs,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('estadistica_commitment');
		foreach (['numerador' => Types::FLOAT, 'proyeccion' => Types::FLOAT, 'cumplio' => Types::BOOLEAN] as $column => $type) {
			if (!$table->hasColumn($column)) {
				$table->addColumn($column, $type, ['notnull' => false]);
			}
		}

		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->jobs->add(ResumenJob::class);
	}
}
