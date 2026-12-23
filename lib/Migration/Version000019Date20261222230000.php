<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Migration;

use Closure;
use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Rem\DeisRepository;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Every stored diccionario is read once more, so an upgrade that reads it
 * differently changes the labels shown. Each (año, serie) is queued for the
 * job. Its diccionario's identity and the kept ETags go too, so the daily check
 * queues it again when that attempt could not read it.
 */
class Version000019Date20261222230000 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
		private IAppConfig $appConfig,
	) {
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->db->executeStatement(
			'UPDATE *PREFIX*estadistica_ingest SET pending = true WHERE (anio, serie) IN '
			. '(SELECT anio, serie FROM *PREFIX*estadistica_dictionary WHERE member_crc IS NOT NULL)'
		);
		$this->db->executeStatement('UPDATE *PREFIX*estadistica_dictionary SET member_crc = NULL, member_size = NULL');
		$this->appConfig->deleteKey(Application::APP_ID, DeisRepository::KEY_ETAGS);
	}
}
