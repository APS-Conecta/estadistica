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
 * The Archivos de la unidad (docs/adr/0011):
 *
 * - estadistica_archivo: one row per registered file, keyed by its Nextcloud
 *   file id, with the name the admin gave it and what its last good read
 *   found.
 * - estadistica_archivo_cifra: the long table of its cifras, one row per
 *   written number (mes, the row's dimension values, the column, the value),
 *   read by fuente and mes.
 *
 * No foreign keys, hasTable() guards (farmacia's doctrine).
 */
class Version000015Date20261128120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('estadistica_archivo')) {
			$table = $schema->createTable('estadistica_archivo');
			// The Nextcloud file id: a file moved or renamed is the same fuente.
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			// Whose Files it was registered from: its path is shown as they see it.
			$table->addColumn('owner', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('nombre', Types::STRING, ['notnull' => true, 'length' => 100]);
			// Unix seconds: when the read version was saved.
			$table->addColumn('mtime', Types::BIGINT, ['notnull' => true]);
			// The data rows read, and the last month with a figure (YYYY-MM; null with none).
			$table->addColumn('filas', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('fecha_corte', Types::STRING, ['notnull' => false, 'length' => 7]);
			// The dimensions and the number columns, as JSON lists in the file's order.
			$table->addColumn('dimensiones', Types::TEXT, ['notnull' => true]);
			$table->addColumn('numericas', Types::TEXT, ['notnull' => true]);
			// The Spanish reason the last read was refused; null when it was read.
			$table->addColumn('error', Types::TEXT, ['notnull' => false]);
			$table->addColumn('checked_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['file_id']);
		}

		if (!$schema->hasTable('estadistica_archivo_cifra')) {
			$table = $schema->createTable('estadistica_archivo_cifra');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('anio', Types::SMALLINT, ['notnull' => true]);
			$table->addColumn('mes', Types::SMALLINT, ['notnull' => true]);
			// The row's dimension values as a JSON object, a blank one as null.
			$table->addColumn('dimensiones', Types::TEXT, ['notnull' => true]);
			$table->addColumn('columna', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('valor', Types::DECIMAL, ['notnull' => true, 'precision' => 20, 'scale' => 6]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['file_id', 'anio', 'mes'], 'estad_archivo_cifra_mes_idx');
		}

		return $schema;
	}
}
