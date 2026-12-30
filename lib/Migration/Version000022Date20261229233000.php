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

/** Drops what no code reads (#268, #269, #270): four tables, the diccionarios' sheet titles, the index by hoja, and the queued reads of files one table listed. */
class Version000022Date20261229233000 extends SimpleMigrationStep {
	private const TABLES = ['estadistica_archivo_cifra', 'estadistica_archivo', 'estadistica_question', 'estadistica_dashboard'];

	public function __construct(
		private IJobList $jobs,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		foreach (self::TABLES as $table) {
			if ($schema->hasTable($table)) {
				$schema->dropTable($table);
			}
		}
		$dictionaries = $schema->getTable('estadistica_dictionary');
		if ($dictionaries->hasColumn('sheets')) {
			$dictionaries->dropColumn('sheets');
		}
		$codes = $schema->getTable('estadistica_code');
		if ($codes->hasIndex('estad_code_hoja_idx')) {
			$codes->dropIndex('estad_code_hoja_idx');
		}

		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->jobs->remove('OCA\Estadistica\BackgroundJob\ArchivoJob');
	}
}
