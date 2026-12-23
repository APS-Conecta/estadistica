<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Rem;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Query\QueryExecutor;
use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * Replaces one (año, serie) in estadistica_rem with our centre's rows of those
 * it is given (docs/adr/0014), in the caller's transaction. RemImporter owns that transaction: the rows and
 * their state commit together, or neither does (acceptance a4).
 *
 * The rows go in as PostgreSQL arrays, one per column, through
 * INSERT … SELECT FROM unnest(…). Measured in Nextcloud's own driver mode
 * (ATTR_DISABLE_PREPARES): 32k rows/s, 6.1× a 1,000-row multi-row VALUES, with
 * a 22 MiB peak at 5,000 rows per batch (design, 2026-09-28).
 *
 * Every value is a bound parameter; the SQL carries only fixed table and
 * column names. The casts are written CAST(? AS …), not ?::…, so no SQL parser
 * between here and PostgreSQL can read the cast's colon as a named parameter.
 *
 * @psalm-import-type Row from RemReader
 */
class RemLoader {
	/** Rows per INSERT. 20,000 measured no faster, at 2.5× the memory. */
	public const BATCH = 5000;

	private readonly string $insert;

	public function __construct(
		private IDBConnection $db,
	) {
		$this->insert = sprintf(
			'INSERT INTO *PREFIX*estadistica_rem (serie, anio, mes, estab, codigo, %s) '
			. 'SELECT ?, CAST(? AS smallint), t.* FROM unnest(CAST(? AS smallint[]), CAST(? AS integer[]), CAST(? AS text[]), %s) AS t',
			implode(', ', array_map(static fn (int $i): string => sprintf('col%02d', $i), range(1, RemReader::COLUMNS))),
			implode(', ', array_fill(0, RemReader::COLUMNS, 'CAST(? AS numeric(20,6)[])')),
		);
	}

	/**
	 * Every row is read, whoever's it is; only $estab's are stored.
	 *
	 * @param iterable<Row> $rows
	 * @throws RefusedException the member repeats a row of $estab
	 */
	public function replace(string $serie, int $year, iterable $rows, int $estab): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_rem WHERE anio = ? AND serie = ?', [$year, $serie]);

		$batch = [];
		foreach ($rows as $row) {
			// Row = [mes, estab, …] (RemReader::rows).
			if ($row[1] !== $estab) {
				continue;
			}
			$batch[] = $row;
			if (count($batch) === self::BATCH) {
				$this->insert($serie, $year, $batch);
				$batch = [];
			}
		}
		if ($batch !== []) {
			$this->insert($serie, $year, $batch);
		}
	}

	/** Deletes the rows of (año, serie) that are not $estab's. */
	public function keepOnly(string $serie, int $year, int $estab): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_rem WHERE anio = ? AND serie = ? AND estab <> ?', [$year, $serie, $estab]);
	}

	/**
	 * What (año, serie) holds, all of it our centre's: its rows, and its last
	 * month with a written number (YYYY-MM), the date the serie reaches.
	 *
	 * @return array{rows: int, fechaCorte: ?string}
	 */
	public function stored(string $serie, int $year): array {
		$result = $this->db->executeQuery(
			'SELECT count(*) AS n, max(mes) FILTER (WHERE ' . QueryExecutor::written() . ') AS mes FROM *PREFIX*estadistica_rem WHERE anio = ? AND serie = ?',
			[$year, $serie],
		);
		$row = $result->fetch();
		$result->closeCursor();

		return ['rows' => (int)$row['n'], 'fechaCorte' => $row['mes'] === null ? null : sprintf('%04d-%02d', $year, (int)$row['mes'])];
	}

	/** Every row of $year, every serie: a year the window let go (RemImporter::forget). */
	public function forget(int $year): void {
		$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_rem WHERE anio = ?', [$year]);
	}

	/**
	 * One array literal per column. Their elements are safe unquoted, or quoted
	 * without escaping, because RemReader lets through only integers, is_numeric()
	 * strings and códigos from a closed charset.
	 *
	 * @param non-empty-list<Row> $batch
	 */
	private function insert(string $serie, int $year, array $batch): void {
		$params = [$serie, $year];
		foreach (array_keys($batch[0]) as $i) {
			$column = array_column($batch, $i);
			$params[] = match (true) {
				$i < 2 => '{' . implode(',', $column) . '}',
				$i === 2 => '{"' . implode('","', $column) . '"}',
				default => '{' . implode(',', array_map(static fn (?string $value): string => $value ?? 'NULL', $column)) . '}',
			};
		}

		try {
			$this->db->executeStatement($this->insert, $params);
		} catch (Exception $e) {
			if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new RefusedException('El archivo repite una fila (mismo establecimiento, mes y código): no se cargó.');
			}
			throw $e;
		}
	}
}
