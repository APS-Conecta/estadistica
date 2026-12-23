<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Goals;

use Closure;
use JsonException;
use OCA\Estadistica\BackgroundJob\ResumenJob;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\YearWindow;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IDBConnection;
use Throwable;

/**
 * The metas' one writer, and what Configuración and the metas view read
 * back (acceptance a9, a10, a12; docs/adr/0008). Two things write here:
 *
 * - A year's seed file: the one the app ships (EnsureSeedData), or one an
 *   admin picks in Files through the drop door (DroppedFiles). It replaces
 *   that year's metas whole, and is kept as it was sent, once GoalSeed
 *   accepts it.
 * - What this install's establishment typed in Configuración, by the year the
 *   figure belongs to and the meta's codigo: the meta comprometida, the
 *   numerador and denominador the REM does not give, the projection to
 *   December and «Cumple la de <año>». A write changes only what it names. A
 *   new seed for the year leaves them alone: they name their meta by codigo.
 *
 * Each write queues a rebuild of the stored Resumen in its own transaction
 * (ResumenJob, docs/adr/0009): a write rolled back queues none.
 *
 * @psalm-import-type Metas from GoalSeed
 * @psalm-type Commitment = array{meta: ?float, denominador: ?float, cumplimiento: ?float, numerador: ?float, proyeccion: ?float, cumplio: ?bool}
 */
class Goals {
	/** A seed is a few KB. This stops a mistaken pick before it is decoded. */
	public const MAX_BYTES = 1024 * 1024;

	public function __construct(
		private IDBConnection $db,
		private EstablishmentConfig $establishment,
		private YearWindow $window,
		private ITimeFactory $time,
		private IJobList $jobs,
	) {
	}

	/**
	 * Loads a seed file from a local path (the drop door).
	 *
	 * @return array{anio: int, version: int, indicadores: int}
	 * @throws RefusedException
	 */
	public function import(string $local): array {
		$size = filesize($local);
		if ($size === false || $size > self::MAX_BYTES) {
			throw new RefusedException('Un archivo de metas pesa unos pocos KB, y este pesa más de 1 MB: no es uno.');
		}
		// Bounded above: a seed is read whole, as JSON is.
		$text = (string)file_get_contents($local);
		try {
			$raw = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text, true, 64, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			throw new RefusedException('El archivo de metas no es un JSON válido: revisa las comas, las comillas y las llaves. Nada se guardó.');
		}
		if (!is_array($raw)) {
			throw new RefusedException('Un archivo de metas es un objeto JSON con anio, version, nombre e indicadores. Nada se guardó.');
		}

		return $this->store($raw);
	}

	/**
	 * Replaces a year's metas with $raw, once GoalSeed accepts it.
	 *
	 * @param array<array-key, mixed> $raw the file, decoded
	 * @return array{anio: int, version: int, indicadores: int}
	 * @throws RefusedException
	 */
	public function store(array $raw): array {
		$metas = GoalSeed::parse($raw, $this->window->currentYear());

		$this->db->beginTransaction();
		try {
			$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_goal WHERE anio = ?', [$metas['anio']]);
			$this->db->executeStatement(
				'INSERT INTO *PREFIX*estadistica_goal (anio, version, document, loaded_at) VALUES (?, ?, ?, ?)',
				[$metas['anio'], $metas['version'], json_encode($raw, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), $this->time->getTime()],
			);
			$this->jobs->add(ResumenJob::class);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return ['anio' => $metas['anio'], 'version' => $metas['version'], 'indicadores' => count($metas['indicadores'])];
	}

	/** The version of $anio's stored metas, or null when there are none. */
	public function version(int $anio): ?int {
		$result = $this->db->executeQuery('SELECT version FROM *PREFIX*estadistica_goal WHERE anio = ?', [$anio]);
		$version = $result->fetchOne();
		$result->closeCursor();

		return $version === false ? null : (int)$version;
	}

	/** @return list<int> every year with metas, newest first */
	public function years(): array {
		$result = $this->db->executeQuery('SELECT anio FROM *PREFIX*estadistica_goal ORDER BY anio DESC');
		$years = array_map('intval', $result->fetchFirstColumn());
		$result->closeCursor();

		return $years;
	}

	/**
	 * $anio's metas, judged again as they are read (docs/adr/0008), or null
	 * when the year has none.
	 *
	 * @return ?Metas
	 * @throws RefusedException
	 */
	public function get(int $anio): ?array {
		$result = $this->db->executeQuery('SELECT document FROM *PREFIX*estadistica_goal WHERE anio = ?', [$anio]);
		$document = $result->fetchOne();
		$result->closeCursor();

		return $document === false ? null : $this->parse((string)$document);
	}

	/**
	 * An establishment's commitments for $anio, by the meta's codigo.
	 *
	 * @return array<string, Commitment>
	 */
	public function commitments(int $anio, int $estab): array {
		$result = $this->db->executeQuery(
			'SELECT codigo, meta, denominador, cumplimiento, numerador, proyeccion, cumplio FROM *PREFIX*estadistica_commitment WHERE anio = ? AND estab = ? ORDER BY codigo',
			[$anio, $estab],
		);
		$commitments = [];
		while (($row = $result->fetch()) !== false) {
			$commitments[(string)$row['codigo']] = self::commitment($row);
		}
		$result->closeCursor();

		return $commitments;
	}

	/**
	 * Writes what this install's establishment typed for $anio. Each item
	 * names a meta of $anio's seed or of the newest one, which is counted over
	 * $anio's figures; a key it carries replaces that figure (null clears it),
	 * and a key or meta left out stays as it was. Refused while no
	 * establishment is configured: the figures are its own.
	 *
	 * @param list<mixed> $commitments each {codigo, meta?, denominador?, cumplimiento?, numerador?, proyeccion?, cumplio?}
	 * @param array<string, array{numerador?: bool, denominador?: bool}> $rem by codigo, the figures of $anio the REM gives, which are never typed over
	 * @throws RefusedException
	 */
	public function commit(int $anio, array $commitments, array $rem = []): void {
		$establishment = $this->establishment->get();
		if (!$establishment->isConfigured()) {
			throw new RefusedException('Todavía no se ha configurado el establecimiento de esta instalación, así que no hay metas propias que comprometer.');
		}
		$metas = $this->get($anio);
		if ($metas === null) {
			throw new RefusedException(sprintf('No hay Metas Sanitarias cargadas para %d.', $anio));
		}
		$newest = $this->get($this->years()[0]) ?? $metas;

		$estab = (int)$establishment->deisCode;
		$byCode = array_column($newest['indicadores'], null, 'codigo') + array_column($metas['indicadores'], null, 'codigo');
		$saved = $this->commitments($anio, $estab);
		$rows = [];
		foreach ($commitments as $item) {
			$codigo = is_array($item) ? ($item['codigo'] ?? null) : null;
			if (!is_string($codigo) || !isset($byCode[$codigo])) {
				throw new RefusedException(sprintf('Cada compromiso nombra una meta de %d: %s.', $anio, implode(', ', array_keys($byCode))));
			}
			if (isset($rows[$codigo])) {
				throw new RefusedException(sprintf('El compromiso de la Meta %s viene dos veces.', $codigo));
			}
			$rows[$codigo] = self::row($byCode[$codigo], $item, $saved[$codigo] ?? [], $rem[$codigo] ?? []);
		}
		if ($rows === []) {
			return;
		}
		// A meta with nothing left typed keeps no row.
		$kept = array_values(array_filter($rows, static fn (array $row): bool => count(array_filter($row, static fn (mixed $value): bool => $value !== null)) > 1));

		$this->db->beginTransaction();
		try {
			foreach (array_keys($rows) as $codigo) {
				$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_commitment WHERE anio = ? AND estab = ? AND codigo = ?', [$anio, $estab, (string)$codigo]);
			}
			if ($kept !== []) {
				// The table's one INSERT, naming every column (lesson #74); the rows
				// ride one bound JSON document, the way PivImporter writes its.
				$this->db->executeStatement(
					'INSERT INTO *PREFIX*estadistica_commitment (anio, codigo, estab, meta, denominador, cumplimiento, numerador, proyeccion, cumplio, updated_at) '
					. 'SELECT CAST(? AS smallint), t.codigo, CAST(? AS integer), t.meta, t.denominador, t.cumplimiento, t.numerador, t.proyeccion, t.cumplio, CAST(? AS bigint) '
					. 'FROM jsonb_to_recordset(CAST(? AS jsonb)) AS t(codigo text, meta double precision, denominador double precision, cumplimiento double precision, numerador double precision, proyeccion double precision, cumplio boolean)',
					[$anio, $estab, $this->time->getTime(), json_encode($kept, JSON_THROW_ON_ERROR)],
				);
			}
			$this->jobs->add(ResumenJob::class);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * One meta's row: $saved with the keys $item carries.
	 *
	 * @param array<string, mixed> $meta a GoalSeed indicador
	 * @param array<array-key, mixed> $item
	 * @param Commitment|array{} $saved
	 * @param array{numerador?: bool, denominador?: bool} $rem the figures the REM gives it
	 * @return array<string, mixed>
	 * @throws RefusedException
	 */
	private static function row(array $meta, array $item, array $saved, array $rem): array {
		$codigo = $meta['codigo'];
		$percent = static fn (string $what): Closure => static fn (mixed $value): ?float => self::number($value, 100, sprintf('%s de la Meta %s es un porcentaje de 0 a 100.', $what, $codigo));
		$people = static fn (string $what): Closure => static fn (mixed $value): ?float => self::number($value, null, sprintf('%s de la Meta %s es un número de personas, de cero para arriba.', $what, $codigo));
		$read = [
			'meta' => $percent('La meta comprometida'),
			'denominador' => $people('El denominador comprometido'),
			'cumplimiento' => $percent('El cumplimiento'),
			'numerador' => $people('El numerador'),
			'proyeccion' => $percent('La proyección'),
			'cumplio' => static fn (mixed $value): ?bool => $value === null || is_bool($value)
				? $value
				: throw new RefusedException(sprintf('«Cumple» de la Meta %s se marca o no se marca.', $codigo)),
		];
		$row = ['codigo' => $codigo] + $saved + array_fill_keys(array_keys($read), null);
		foreach (array_intersect_key($read, $item) as $key => $value) {
			$row[$key] = $value($item[$key]);
		}

		$rule = $meta['meta_minima'];
		foreach (['numerador', 'denominador'] as $side) {
			if (isset($item[$side]) && ($rem[$side] ?? false)) {
				throw new RefusedException(sprintf('El %s de la Meta %s sale del REM: se corrige en la planilla.', $side, $codigo));
			}
		}
		if (isset($item['cumplimiento']) && !$meta['manual']) {
			throw new RefusedException(sprintf('La Meta %s se calcula de las cifras: su cumplimiento no se escribe a mano.', $codigo));
		}
		if (isset($item['proyeccion']) && ($rule['brecha'] ?? null) === null) {
			throw new RefusedException(sprintf('El mínimo de la Meta %s no sale de una proyección.', $codigo));
		}
		if (isset($item['cumplio']) && ($rule['brecha_si_cumplio'] ?? null) === null) {
			throw new RefusedException(sprintf('El mínimo de la Meta %s no depende de cumplir la anterior.', $codigo));
		}

		return $row;
	}

	/**
	 * @return Metas
	 * @throws RefusedException
	 */
	private function parse(string $document): array {
		return GoalSeed::parse(json_decode($document, true, 64, JSON_THROW_ON_ERROR), $this->window->currentYear());
	}

	/**
	 * @param array<string, mixed> $row
	 * @return Commitment
	 */
	private static function commitment(array $row): array {
		$number = static fn (mixed $value): ?float => $value === null ? null : (float)$value;

		return [
			'meta' => $number($row['meta']),
			'denominador' => $number($row['denominador']),
			'cumplimiento' => $number($row['cumplimiento']),
			'numerador' => $number($row['numerador']),
			'proyeccion' => $number($row['proyeccion']),
			'cumplio' => $row['cumplio'] === null ? null : (bool)$row['cumplio'],
		];
	}

	/**
	 * A typed figure: null when left blank, else a number from 0 to $max
	 * (no ceiling when null).
	 *
	 * @throws RefusedException
	 */
	private static function number(mixed $value, ?int $max, string $refusal): ?float {
		if ($value === null) {
			return null;
		}
		if ((!is_int($value) && !is_float($value)) || $value < 0 || ($max !== null && $value > $max)) {
			throw new RefusedException($refusal);
		}

		return (float)$value;
	}
}
