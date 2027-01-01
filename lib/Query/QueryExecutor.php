<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Query;

use Closure;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Rem\RemReader;
use OCA\Estadistica\Service\YearWindow;
use OCP\DB\Exception;
use OCP\IDBConnection;
use Throwable;

/**
 * Asks the database what the metas need (acceptance a12, a16): each consulta's
 * series of our centre, its last months and its planillas' months.
 *
 * **The guard is PostgreSQL's, not this class's.** Every statement runs in a
 * transaction opened with SET TRANSACTION … READ ONLY, with statement_timeout
 * set locally. set_config(…, true) is the SET LOCAL that a bound value can
 * reach. So a write that got this far fails in PostgreSQL, whoever built it,
 * and a statement past the timeout is cancelled and answered as a Spanish
 * refusal. JIT is set off the same way: compiling 50 columns took 2.9 s of the
 * limit (#27). REPEATABLE READ gives everything $work asks one snapshot, so no
 * meta mixes two loads.
 *
 * Nextcloud issues nothing between BEGIN and the transaction's first statement
 * (lib/private/DB/Connection.php; design, Key Discoveries), so SET TRANSACTION
 * comes first, as PostgreSQL requires.
 *
 * @psalm-import-type Punto from QueryCompiler
 * @psalm-import-type Label from Catalog
 * @psalm-type Etiqueta = array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<string, string>, nota: ?string}
 */
class QueryExecutor {
	/** A statement's limit. */
	public const TIMEOUT_MS = 10_000;

	/** PostgreSQL's query_canceled: a statement_timeout raises it, and so does pg_cancel_backend(). */
	private const CANCELLED = '57014';

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/**
	 * A código's label as the series' readers need it: its hoja, sección and
	 * prestación, and the chosen columns' headers. It comes from the periodo's
	 * last year's own dictionary, else the nearest later or earlier year's
	 * that has it; nota says which.
	 *
	 * @param Label $label
	 * @param non-empty-list<int> $columnas
	 * @return Etiqueta
	 */
	public static function label(array $label, int $anio, array $columnas): array {
		$columns = [];
		foreach ($columnas as $col) {
			$columns[sprintf('col%02d', $col)] = Catalog::describe($label, $anio, $col)['columna'];
		}
		$described = Catalog::describe($label, $anio, $columnas[0]);

		return [
			'codigo' => $label['codigo'],
			'hoja' => $described['hoja'],
			'seccion' => $described['seccion'],
			'prestacion' => $described['prestacion'],
			'columnas' => $columns,
			'nota' => $described['nota'],
		];
	}

	/**
	 * Runs $work in a transaction PostgreSQL holds to reading, each statement
	 * under the timeout. It is public for what only the database can prove:
	 * that a write through here fails, and that a slow statement is cancelled
	 * (QueryExecutorTest).
	 *
	 * @template T
	 * @param Closure(): T $work
	 * @return T
	 * @throws RefusedException a statement ran past the timeout
	 */
	public function readOnly(Closure $work, int $timeoutMs = self::TIMEOUT_MS): mixed {
		$this->db->beginTransaction();
		try {
			$this->db->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
			$this->db->executeQuery("SELECT set_config('statement_timeout', ?, true), set_config('jit', 'off', true)", [(string)$timeoutMs])->closeCursor();
			$value = $work();
			$this->db->commit();

			return $value;
		} catch (Exception $e) {
			$this->db->rollBack();
			$driver = $e->getPrevious();
			// The driver's SQLSTATE, read without naming Doctrine (OCP only). An
			// administrator's pg_cancel_backend() raises the same one, so the
			// message names the limit without claiming it was the cause.
			if ($driver !== null && method_exists($driver, 'getSQLState') && $driver->getSQLState() === self::CANCELLED) {
				throw new RefusedException(sprintf(
					'La consulta se canceló antes de terminar: superó el límite de %s s, o el servidor la interrumpió. Vuelve a intentarlo.',
					str_replace('.', ',', (string)($timeoutMs / 1000)),
				));
			}
			throw $e;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * A consulta's series for the establishment. It runs only inside
	 * readOnly(), where GoalEvaluator asks every term of a year. DEIS's years
	 * before $desde do not count (QueryCompiler::DESDE).
	 *
	 * @return list<Punto>
	 */
	public function series(QuerySpec $spec, int $estab, int $desde = YearWindow::EARLIEST): array {
		$compiled = QueryCompiler::compile($spec, $estab, $desde);
		$result = $this->db->executeQuery($compiled['sql'], $compiled['params']);
		$rows = $result->fetchAll();
		$result->closeCursor();

		return QueryCompiler::points($rows);
	}

	/**
	 * The establishment's last month of $anio with a written number in Serie
	 * $serie, as YYYY-MM, or null when it wrote none: its own fecha de corte,
	 * which another establishment's later month never moves (#25). It reads
	 * the local series' rows, so a planilla's month counts (docs/adr/0010).
	 * DEIS's years before $desde do not. Like series(), it runs only inside
	 * readOnly().
	 */
	public function lastReported(string $serie, int $anio, int $estab, int $desde = YearWindow::EARLIEST): ?string {
		$result = $this->db->executeQuery(
			'SELECT max(mes) FROM ' . QueryCompiler::local() . ' r WHERE estab = ? AND anio = ? AND serie = ? AND ' . self::written() . QueryCompiler::DESDE,
			[$estab, $anio, $serie, $desde],
		);
		$mes = $result->fetchOne();
		$result->closeCursor();

		return $mes === null || $mes === false ? null : sprintf('%04d-%02d', $anio, (int)$mes);
	}

	/**
	 * The latest year, up to $hasta, with a written number in the
	 * establishment's local series of any serie, from a planilla or from DEIS;
	 * null with none. DEIS's years before $desde do not count; a planilla's do.
	 * Like series(), it runs only inside readOnly().
	 */
	public function lastYear(int $estab, int $hasta, int $desde = YearWindow::EARLIEST): ?int {
		$result = $this->db->executeQuery(
			'SELECT max(anio) FROM ' . QueryCompiler::local() . ' r WHERE estab = ? AND anio <= ? AND ' . self::written() . QueryCompiler::DESDE,
			[$estab, $hasta, $desde],
		);
		$anio = $result->fetchOne();
		$result->closeCursor();

		return $anio === null || $anio === false ? null : (int)$anio;
	}

	/**
	 * The months with a written number of the establishment in the local series,
	 * by serie, as YYYY-MM and oldest first. Like series(), it runs only inside
	 * readOnly().
	 *
	 * @return array<string, list<string>>
	 */
	public function dates(int $estab): array {
		$result = $this->db->executeQuery(
			'SELECT DISTINCT serie, anio, mes FROM ' . QueryCompiler::local() . ' r WHERE estab = ? AND ' . self::written() . ' ORDER BY anio, mes',
			[$estab],
		);
		$dates = [];
		while (($row = $result->fetch()) !== false) {
			$dates[(string)$row['serie']][] = sprintf('%04d-%02d', (int)$row['anio'], (int)$row['mes']);
		}
		$result->closeCursor();

		return $dates;
	}

	/**
	 * The months of $anio with a row of the establishment in Serie $serie's
	 * local series, as YYYY-MM. Like series(), it runs only inside readOnly(),
	 * as do figures() and filled().
	 *
	 * @return list<string>
	 */
	public function months(string $serie, int $anio, int $estab): array {
		$result = $this->db->executeQuery(
			'SELECT DISTINCT mes FROM ' . QueryCompiler::local() . ' r WHERE estab = ? AND anio = ? AND serie = ? ORDER BY mes',
			[$estab, $anio, $serie],
		);
		$months = array_map(static fn (array $row): string => sprintf('%04d-%02d', $anio, (int)$row['mes']), $result->fetchAll());
		$result->closeCursor();

		return $months;
	}

	/**
	 * The establishment's figures of $anio in the local series, cell by cell:
	 * código → YYYY-MM → number of «COLnn» → figure, null when it is blank.
	 *
	 * @param list<string> $codigos
	 * @return array<array-key, array<string, array<int, ?float>>>
	 */
	public function figures(string $serie, int $anio, int $estab, array $codigos): array {
		$result = $this->db->executeQuery(
			'SELECT * FROM ' . QueryCompiler::local() . ' r WHERE estab = ? AND anio = ? AND serie = ? AND codigo = ANY(CAST(? AS text[]))',
			[$estab, $anio, $serie, QueryCompiler::textArray($codigos)],
		);
		$figures = [];
		while (($row = $result->fetch()) !== false) {
			foreach (range(1, RemReader::COLUMNS) as $n) {
				$value = $row[sprintf('col%02d', $n)];
				$figures[(string)$row['codigo']][sprintf('%04d-%02d', $anio, (int)$row['mes'])][$n] = $value === null ? null : (float)$value;
			}
		}
		$result->closeCursor();

		return $figures;
	}

	/**
	 * The cells of $anio with a figure of the establishment at some month, in
	 * the local series: serie → código → numbers of «COLnn».
	 *
	 * @return array<string, array<array-key, list<int>>>
	 */
	public function filled(int $anio, int $estab): array {
		$counts = implode(', ', array_map(static fn (int $n): string => sprintf('count(col%1$02d) AS col%1$02d', $n), range(1, RemReader::COLUMNS)));
		$result = $this->db->executeQuery(
			"SELECT serie, codigo, $counts FROM " . QueryCompiler::local() . ' r WHERE estab = ? AND anio = ? GROUP BY serie, codigo',
			[$estab, $anio],
		);
		$filled = [];
		while (($row = $result->fetch()) !== false) {
			$filled[(string)$row['serie']][(string)$row['codigo']] = array_values(array_filter(
				range(1, RemReader::COLUMNS),
				static fn (int $n): bool => (int)$row[sprintf('col%02d', $n)] > 0,
			));
		}
		$result->closeCursor();

		return $filled;
	}

	/** The SQL test that a row has a written number in some column. */
	public static function written(): string {
		$cells = implode(', ', array_map(static fn (int $i): string => sprintf('col%02d', $i), range(1, RemReader::COLUMNS)));

		return "COALESCE($cells) IS NOT NULL";
	}

	/**
	 * The months the establishment's planillas cover, each with the day its
	 * newest one was saved (YYYY-MM-DD): serie → YYYY-MM → day. Like
	 * lastReported(), it runs only inside readOnly().
	 *
	 * @return array<string, array<string, string>>
	 */
	public function planillas(int $estab): array {
		$result = $this->db->executeQuery('SELECT serie, anio, mes, mtime FROM (' . QueryCompiler::PLANILLAS . ') n WHERE estab = ?', [$estab]);
		$months = [];
		while (($row = $result->fetch()) !== false) {
			$months[(string)$row['serie']][sprintf('%04d-%02d', (int)$row['anio'], (int)$row['mes'])] = gmdate('Y-m-d', (int)$row['mtime']);
		}
		$result->closeCursor();

		return $months;
	}

	/**
	 * The file whose figures are each month's, of those planillas() gives of
	 * one serie and year: YYYY-MM → file id. It runs only inside readOnly().
	 *
	 * @return array<string, int>
	 */
	public function planillaFiles(string $serie, int $anio, int $estab): array {
		$result = $this->db->executeQuery('SELECT mes, file_id FROM (' . QueryCompiler::PLANILLAS . ') n WHERE estab = ? AND serie = ? AND anio = ?', [$estab, $serie, $anio]);
		$files = [];
		while (($row = $result->fetch()) !== false) {
			$files[sprintf('%04d-%02d', $anio, (int)$row['mes'])] = (int)$row['file_id'];
		}
		$result->closeCursor();

		return $files;
	}
}
