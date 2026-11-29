<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * estadistica_archivo.hoja: the sheet an XLSX Archivo de la unidad is read
 * from (docs/adr/0011); null for a CSV.
 */
class Version000016Date20261129120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$table = $schema->getTable('estadistica_archivo');
		if ($table->hasColumn('hoja')) {
			return null;
		}
		$table->addColumn('hoja', Types::TEXT, ['notnull' => false]);

		return $schema;
	}
}
