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
 * estadistica_archivo.etag: the Nextcloud etag of the version of an Archivo de
 * la unidad last read (docs/adr/0011); null when its file is gone.
 */
class Version000017Date20261129180000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$table = $schema->getTable('estadistica_archivo');
		if ($table->hasColumn('etag')) {
			return null;
		}
		$table->addColumn('etag', Types::STRING, ['notnull' => false, 'length' => 40]);

		return $schema;
	}
}
