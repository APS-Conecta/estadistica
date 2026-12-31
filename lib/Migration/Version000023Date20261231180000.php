<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * estadistica_hoja keeps each hoja as the form draws it: one JSON document
 * (FormStructure) per (año, serie, hoja), written and forgotten with the
 * labels of the same diccionario (Catalog). Every stored diccionario is read
 * once more to fill it, as step 19 did.
 */
class Version000023Date20261231180000 extends Version000019Date20261222230000 {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('estadistica_hoja')) {
			$table = $schema->createTable('estadistica_hoja');
			$table->addColumn('anio', Types::SMALLINT, ['notnull' => true]);
			$table->addColumn('serie', Types::STRING, ['notnull' => true, 'length' => 2]);
			$table->addColumn('hoja', Types::STRING, ['notnull' => true, 'length' => 16]);
			// The hoja's place in the workbook.
			$table->addColumn('orden', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('documento', Types::TEXT, ['notnull' => true]);
			$table->setPrimaryKey(['anio', 'serie', 'hoja']);
		}

		return $schema;
	}
}
