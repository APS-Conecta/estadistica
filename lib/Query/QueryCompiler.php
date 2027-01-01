<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Query;

use OCA\Estadistica\Rem\RemReader;
use OCA\Estadistica\Service\YearWindow;

/**
 * A QuerySpec, as the SQL PostgreSQL runs (docs/adr/0006).
 *
 * - **Parameter-only.** Every value is bound. The SQL is built only from this
 *   class's own fixed text and from names QuerySpec checked against closed
 *   sets, the columns col01…col50, so two consultas that differ only in their
 *   values compile to the same SQL (QueryCompilerTest).
 * - **One series, the establishment's** (docs/adr/0014), and it is DEIS
 *   overlaid by planillas (docs/adr/0010): it reads local(), where the newest
 *   planilla of a serie and month stands in for every DEIS row of its
 *   establishment.
 * - **Only reported cells count.** A row's value is its reported cells among
 *   the chosen columns, summed. An empty cell is NULL, never 0 (docs/adr/0004).
 *
 * It is pure (no Nextcloud class).
 *
 * @psalm-type Compiled = array{sql: string, params: list<int|string>}
 * @psalm-type Punto = array{mes: string, valor: float}
 */
final class QueryCompiler {
	/**
	 * The planillas that count: the newest leído planilla of each
	 * establishment, serie and month, by modification time, then file id. One
	 * read before migration 13 names no establishment and counts nowhere until
	 * the next scan judges it again. local(), QueryExecutor::planillas,
	 * QueryExecutor::planillaFiles and Planillas::status all read it.
	 */
	public const PLANILLAS = 'SELECT DISTINCT ON (estab, serie, anio, mes) file_id, estab, serie, anio, mes, mtime'
		. ' FROM *PREFIX*estadistica_planilla WHERE error IS NULL AND estab IS NOT NULL ORDER BY estab, serie, anio, mes, mtime DESC, file_id DESC';

	/**
	 * What a statement over local() adds to leave out DEIS's years before the
	 * one bound to it. A planilla's months count whatever their year.
	 */
	public const DESDE = ' AND (anio >= ? OR (estab, serie, anio, mes) IN (SELECT estab, serie, anio, mes FROM (' . self::PLANILLAS . ') n))';

	/**
	 * @param int $estab the establishment whose series this is
	 * @param int $desde the first of DEIS's years that count (DESDE)
	 * @return Compiled
	 */
	public static function compile(QuerySpec $spec, int $estab, int $desde = YearWindow::EARLIEST): array {
		$columns = array_map(static fn (int $col): string => sprintf('r.col%02d', $col), $spec->columnas);

		return [
			'sql' => 'SELECT r.anio, r.mes, sum(' . self::total($columns) . ') AS valor FROM ' . self::local() . ' r'
				. ' WHERE r.serie = ? AND r.anio BETWEEN ? AND ? AND r.anio * 100 + r.mes BETWEEN ? AND ?'
				. ' AND r.codigo = ANY(CAST(? AS text[])) AND r.estab = ?' . self::DESDE . ' GROUP BY r.anio, r.mes ORDER BY r.anio, r.mes',
			'params' => [$spec->serie, $spec->firstYear(), $spec->lastYear(), $spec->desde, $spec->hasta, self::textArray($spec->codigos), $estab, $desde],
		];
	}

	/**
	 * Each establishment's rows as its local series reads them, in
	 * estadistica_rem's columns: a serie and month its planilla covers from
	 * the newest one (a blank cell is NULL, sin informar, whatever DEIS
	 * wrote), every other from DEIS. It is filtered from outside like the
	 * table, and PostgreSQL pushes the filter into both halves.
	 */
	public static function local(): string {
		$columns = 'serie, anio, mes, estab, codigo, ' . implode(', ', array_map(static fn (int $i): string => sprintf('col%02d', $i), range(1, RemReader::COLUMNS)));

		return "(SELECT $columns FROM *PREFIX*estadistica_rem d WHERE NOT EXISTS (SELECT 1 FROM *PREFIX*estadistica_planilla p"
			. ' WHERE p.error IS NULL AND p.estab = d.estab AND p.serie = d.serie AND p.anio = d.anio AND p.mes = d.mes)'
			. " UNION ALL SELECT $columns FROM *PREFIX*estadistica_planilla_rem WHERE file_id IN (SELECT file_id FROM (" . self::PLANILLAS . ') n))';
	}

	/**
	 * $values as one text[] literal, bound: a constant the planner hashes and
	 * estimates (#27).
	 *
	 * @param list<string> $values
	 */
	public static function textArray(array $values): string {
		return '{' . implode(',', array_map(static fn (string $value): string => '"' . addcslashes($value, '"\\') . '"', $values)) . '}';
	}

	/**
	 * A row's reported cells among $columns, summed: NULL when none is
	 * reported.
	 *
	 * @param non-empty-list<string> $columns
	 */
	private static function total(array $columns): string {
		return 'CASE WHEN COALESCE(' . implode(', ', $columns) . ') IS NOT NULL THEN '
			. implode(' + ', array_map(static fn (string $column): string => "COALESCE($column, 0)", $columns)) . ' END';
	}

	/**
	 * A series' rows as points, mes as YYYY-MM. A month whose chosen cells are
	 * all blank sums to NULL, and is no point.
	 *
	 * @param list<array<string, mixed>> $rows
	 * @return list<Punto>
	 */
	public static function points(array $rows): array {
		$reported = array_filter($rows, static fn (array $row): bool => $row['valor'] !== null);

		return array_values(array_map(static fn (array $row): array => ['mes' => sprintf('%04d-%02d', (int)$row['anio'], (int)$row['mes']), 'valor' => (float)$row['valor']], $reported));
	}
}
