<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Register;

use OCA\Estadistica\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Throwable;

/**
 * The establishments, stored once in estadistica_establishment under their
 * DEIS code (acceptance a5).
 *
 * It is replaced whole, in one transaction, by the newest Base de
 * Establecimientos DEIS publishes (DeisRepository's daily check) or by one an
 * admin drops (DroppedFiles). Readers see the old register until the new one
 * commits.
 *
 * @psalm-import-type Row from RegisterParser
 */
class Register {
	/** What the stored register is: where it came from, its year, when, and how many. */
	public const KEY = 'register';

	public function __construct(
		private IDBConnection $db,
		private IAppConfig $appConfig,
		private ITimeFactory $time,
	) {
	}

	/**
	 * The rows go in as one JSON document through jsonb_to_recordset (free
	 * text, escaped by json_encode; every value is bound).
	 *
	 * @param list<Row> $rows
	 * @param ?int $year the file's year when DEIS named it, null for a dropped file
	 * @return int the establishments stored
	 */
	public function replace(array $rows, string $origin, ?int $year): int {
		$this->db->beginTransaction();
		try {
			$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_establishment');
			$this->db->executeStatement(
				'INSERT INTO *PREFIX*estadistica_establishment (estab, nombre, tipo, dependencia, nivel, comuna_cut, comuna, servicio_codigo, servicio, region_codigo, region, estado) '
				. 'SELECT t.estab, t.nombre, t.tipo, t.dependencia, t.nivel, t.comuna_cut, t.comuna, t.servicio_codigo, t.servicio, t.region_codigo, t.region, t.estado '
				. 'FROM jsonb_to_recordset(CAST(? AS jsonb)) AS t(estab integer, nombre text, tipo text, dependencia text, nivel text, comuna_cut text, '
				. 'comuna text, servicio_codigo text, servicio text, region_codigo text, region text, estado text)',
				[json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
			);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		$this->appConfig->setValueArray(Application::APP_ID, self::KEY, [
			'origin' => $origin,
			'year' => $year,
			'loadedAt' => $this->time->getTime(),
			'rows' => count($rows),
		]);

		return count($rows);
	}

	/** @return array{origin: ?string, year: ?int, loadedAt: ?int, rows: int} */
	public function status(): array {
		$stored = $this->appConfig->getValueArray(Application::APP_ID, self::KEY);

		return [
			'origin' => isset($stored['origin']) ? (string)$stored['origin'] : null,
			'year' => isset($stored['year']) ? (int)$stored['year'] : null,
			'loadedAt' => isset($stored['loadedAt']) ? (int)$stored['loadedAt'] : null,
			'rows' => (int)($stored['rows'] ?? 0),
		];
	}

	/** An establishment's name as the DEIS writes it; null when the register has none for $deisCode. */
	public function nameOf(string $deisCode): ?string {
		$name = $this->db->executeQuery('SELECT nombre FROM *PREFIX*estadistica_establishment WHERE estab = ?', [(int)$deisCode])->fetchOne();

		return is_string($name) ? $name : null;
	}
}
