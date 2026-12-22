<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * A serie code takes two letters (BM, BS), in every table that stores one.
 * PostgreSQL widens a varchar without rewriting its table.
 */
class Version000018Date20261222000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		foreach (['rem', 'ingest', 'code', 'dictionary', 'planilla', 'planilla_rem'] as $table) {
			$schema->getTable('estadistica_' . $table)->getColumn('serie')->setLength(2);
		}

		return $schema;
	}
}
