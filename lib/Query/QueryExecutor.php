<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Query;

use Closure;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Domain\Establishment;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Rem\RemReader;
use OCA\Estadistica\Service\Sources;
use OCP\DB\Exception;
use OCP\IDBConnection;
use Throwable;

/**
 * Answers a consulta against the database (acceptance a7, a14, a16). It
 * resolves what the spec names by reference (a hoja's códigos, the peer
 * traits «like ours»), runs one compiled statement per series, and returns
 * the series with their labels and their fuente.
 *
 * **The guard is PostgreSQL's, not this class's.** Every statement runs in a
 * transaction opened with SET TRANSACTION … READ ONLY, with statement_timeout
 * set locally. set_config(…, true) is the SET LOCAL that a bound value can
 * reach. So a write that got this far fails in PostgreSQL, whoever built it,
 * and a statement past the timeout is cancelled and answered as a Spanish
 * refusal. JIT is set off the same way: compiling a whole hoja's 50 columns
 * took 2.9 s of the limit (#27). REPEATABLE READ gives the whole answer one
 * snapshot: a load or a dictionary that commits mid-request cannot put the
 * local series and the national one on different data, nor the labels on
 * another dictionary than the códigos they label.
 *
 * Nextcloud issues nothing between BEGIN and the transaction's first statement
 * (lib/private/DB/Connection.php; design, Key Discoveries), so SET TRANSACTION
 * comes first, as PostgreSQL requires.
 *
 * @psalm-import-type Punto from QueryCompiler
 * @psalm-import-type Compiled from QueryCompiler
 * @psalm-import-type Label from Catalog
 * @psalm-import-type Fuente from Sources
 * @psalm-type Etiqueta = array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<string, string>, nota: ?string}
 * @psalm-type Respuesta = array{series: array{local: ?list<Punto>, nacional: ?list<Punto>, pares: ?list<Punto>}, etiquetas: array{local: ?string, pares: ?array<string, string>, codigos: list<Etiqueta>}, fuente: Fuente}
 */
class QueryExecutor {
	/**
	 * Research measured a national-history consulta at ≈ 5–6 s cold over 18
	 * years, so this fits one.
	 */
	public const TIMEOUT_MS = 10_000;

	/** PostgreSQL's query_canceled: a statement_timeout raises it, and so does pg_cancel_backend(). */
	private const CANCELLED = '57014';

	public function __construct(
		private IDBConnection $db,
		private Catalog $catalog,
		private Register $register,
		private Sources $sources,
	) {
	}

	/**
	 * @param Establishment $local the local series' establishment; none() computes no local series
	 * @return Respuesta
	 * @throws RefusedException
	 */
	public function answer(QuerySpec $spec, Establishment $local): array {
		if ($spec->isArchivo()) {
			return $this->readOnly(fn (): array => $this->archivo($spec));
		}
		$estab = $local->isConfigured() ? (int)$local->deisCode : null;
		if ($estab === null && !$spec->nacional && $spec->pares === []) {
			throw new RefusedException('La consulta no tiene ninguna serie que calcular: no hay establecimiento configurado, y no se compara con el país ni con pares.');
		}

		// Everything the answer reads, in the one snapshot: the códigos, the
		// peers, the series, the labels and the fuente all describe the same
		// dictionary and the same loads.
		return $this->readOnly(function () use ($spec, $local, $estab): array {
			$codigos = $this->codes($spec);
			$pares = $spec->pares === [] ? null : $this->peers($spec->pares, $local);
			$mine = $estab === null ? null : $this->series($spec, $codigos, ['estab' => $estab]);
			$country = $spec->nacional ? $this->series($spec, $codigos, []) : null;
			$peers = $pares === null ? null : $this->series($spec, $codigos, $pares);

			$anio = $spec->lastYear();
			$labels = array_map(
				static fn (array $label): array => self::label($label, $anio, $spec->columnas),
				array_values($this->catalog->labels($anio, $spec->serie, $codigos)),
			);

			return self::response($mine, $country, $peers, $estab === null ? null : $local->deisCode, $pares, $labels,
				array_column($this->sources->all(), null, 'id')[$spec->fuente]);
		});
	}

	/**
	 * A consulta over an Archivo de la unidad: its one series, as the local
	 * one, checked against the file's own columns (QueryCompiler::archivo).
	 *
	 * @return Respuesta
	 * @throws RefusedException
	 */
	private function archivo(QuerySpec $spec): array {
		$fuente = array_column($this->sources->all(), null, 'id')[$spec->fuente] ?? null;
		if ($fuente === null) {
			throw new RefusedException('La fuente ya no existe.');
		}

		return self::response(
			$this->points($spec, QueryCompiler::archivo($spec, $fuente['archivo']['dimensiones'], $fuente['archivo']['numericas'])),
			null, null, null, null, [], $fuente,
		);
	}

	/**
	 * The answer's shape, in one place, so ApiContractTest reads the served
	 * keys from it.
	 *
	 * @param ?list<Punto> $local
	 * @param ?list<Punto> $nacional
	 * @param ?list<Punto> $pares
	 * @param ?array<string, string> $peers the peer traits, «true» resolved
	 * @param list<Etiqueta> $codigos
	 * @param Fuente $fuente
	 * @return Respuesta
	 */
	public static function response(?array $local, ?array $nacional, ?array $pares, ?string $establishment, ?array $peers, array $codigos, array $fuente): array {
		return [
			'series' => ['local' => $local, 'nacional' => $nacional, 'pares' => $pares],
			'etiquetas' => ['local' => $establishment, 'pares' => $peers, 'codigos' => $codigos],
			'fuente' => $fuente,
		];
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
					'La consulta se canceló antes de terminar: superó el límite de %s s, o el servidor la interrumpió. Acota el periodo, las prestaciones o la comparación.',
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
	 * The códigos the filtros name: a hoja's (and sección's), resolved
	 * through the dictionaries the periodo reads; the códigos named; or those
	 * named, each checked to be in the hoja named with them.
	 *
	 * @return list<string>
	 * @throws RefusedException
	 */
	private function codes(QuerySpec $spec): array {
		if ($spec->hoja === null) {
			return $spec->codigos;
		}

		$where = $spec->seccion === null
			? sprintf('la hoja «%s»', $spec->hoja)
			: sprintf('la sección «%s» de la hoja «%s»', $spec->seccion, $spec->hoja);
		$scope = $this->catalog->scope($spec->serie, $spec->firstYear(), $spec->lastYear(), $spec->hoja, $spec->seccion);
		if ($scope === []) {
			throw new RefusedException(sprintf('Ningún diccionario del periodo tiene %s.', $where));
		}
		if ($spec->codigos === []) {
			return $scope;
		}

		$outside = array_values(array_diff($spec->codigos, $scope));
		if ($outside !== []) {
			throw new RefusedException(sprintf('La prestación %s no está en %s según los diccionarios del periodo.', $outside[0], $where));
		}

		return $spec->codigos;
	}

	/**
	 * @param array<string, string|true> $traits
	 * @return array<string, string> each trait's value, with true resolved to the local establishment's own
	 * @throws RefusedException
	 */
	private function peers(array $traits, Establishment $local): array {
		$own = null;
		$peers = [];
		foreach ($traits as $trait => $value) {
			if ($value === true) {
				if (!$local->isConfigured()) {
					throw new RefusedException('Para elegir pares parecidos al propio establecimiento hace falta saber cuál es, y no hay establecimiento configurado.');
				}
				$own ??= $this->register->traits((int)$local->deisCode);
				if ($own === null) {
					throw new RefusedException(sprintf('El establecimiento %s no está en la Base de Establecimientos cargada: no se pueden elegir sus pares.', $local->deisCode));
				}
				$value = $own[$trait] ?? null;
				if ($value === null) {
					throw new RefusedException(sprintf('La Base de Establecimientos no tiene «%s» para el establecimiento %s: no se pueden elegir sus pares por ese rasgo.', $trait, $local->deisCode));
				}
			}
			$peers[$trait] = $value;
		}

		return $peers;
	}

	/**
	 * One series of a consulta, as answer() asks it. Public for the metas
	 * (GoalEvaluator), which ask every route of a year inside one readOnly():
	 * it runs only there.
	 *
	 * @param list<string> $codigos
	 * @param array<string, int|string> $who [] for the country; ['estab' => code]; trait → value for a peer group
	 * @return list<Punto>
	 */
	public function series(QuerySpec $spec, array $codigos, array $who): array {
		return $this->points($spec, QueryCompiler::compile($spec, $codigos, $who));
	}

	/**
	 * A compiled statement's rows, as $spec's points.
	 *
	 * @param Compiled $compiled
	 * @return list<Punto>
	 */
	private function points(QuerySpec $spec, array $compiled): array {
		$result = $this->db->executeQuery($compiled['sql'], $compiled['params']);
		$rows = $result->fetchAll();
		$result->closeCursor();

		return QueryCompiler::points($spec, $rows);
	}

	/**
	 * The establishment's last month of $anio with a written number in Serie
	 * $serie, as YYYY-MM, or null when it wrote none: its own fecha de corte,
	 * which another establishment's later month never moves (#25). It reads
	 * the local series' rows, so a planilla's month counts (docs/adr/0010).
	 * Like series(), it runs only inside readOnly().
	 */
	public function lastReported(string $serie, int $anio, int $estab): ?string {
		$result = $this->db->executeQuery(
			'SELECT max(mes) FROM ' . QueryCompiler::local() . ' r WHERE estab = ? AND anio = ? AND serie = ? AND ' . self::written(),
			[$estab, $anio, $serie],
		);
		$mes = $result->fetchOne();
		$result->closeCursor();

		return $mes === null || $mes === false ? null : sprintf('%04d-%02d', $anio, (int)$mes);
	}

	/**
	 * The latest year, up to $hasta, with a written number in the
	 * establishment's local series of any serie, from a planilla or from DEIS;
	 * null with none. Like series(), it runs only inside readOnly().
	 */
	public function lastYear(int $estab, int $hasta): ?int {
		$result = $this->db->executeQuery(
			'SELECT max(anio) FROM ' . QueryCompiler::local() . ' r WHERE estab = ? AND anio <= ? AND ' . self::written(),
			[$estab, $hasta],
		);
		$anio = $result->fetchOne();
		$result->closeCursor();

		return $anio === null || $anio === false ? null : (int)$anio;
	}

	/** The SQL test that a row has a written number in some column. */
	private static function written(): string {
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
}
