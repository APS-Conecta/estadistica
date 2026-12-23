<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Piv\PivImporter;
use OCA\Estadistica\Query\QueryCompiler;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Register\Register;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;

/**
 * The fuentes: what this install holds, where it comes from, up to when, and
 * how whole it is (acceptance a14). The builder shows them beside every
 * figure, and suite apps and M3 read them over OCS.
 *
 * M1's fuentes are system fuentes with fixed ids (M2 contract notes): the five
 * REM series, the establishments, and FONASA's Población Inscrita Validada.
 * The origen is the publisher, whatever carried the file here: a dropped zip
 * holds DEIS's figures all the same. A PIV figure an admin typed is not
 * FONASA's, and no fuente counts it. Their tipo is «sistema», and their
 * archivo null.
 *
 * Each Archivo de la unidad is a fuente too, `archivo-<id>`, of tipo
 * «archivo» (docs/adr/0011): its archivo says the reason its last read was
 * refused and when, and its dimensions and number columns.
 *
 * A REM fuente has two readings. all() is DEIS's loads alone, which the metas
 * count their DEIS months by (Resumen::origin). served() and one(), what GET
 * fuentes and a consulta serve, add the months the establishment's planillas
 * hold a figure for, and name both origins.
 *
 * The payload is the public contract, so its keys are Spanish (the Naming
 * decision); the shapers are pure, so ApiContractTest reads the served keys
 * from them.
 *
 * @psalm-import-type Status from Catalog
 * @psalm-import-type Corte from PivImporter
 * @psalm-import-type Archivo from Archivos
 * @psalm-type Anio = array{anio: int, fecha_corte: ?string, filas: int, estado: string, sin_descripcion: int, etiquetas_de: ?int}
 * @psalm-type Fuente = array{id: string, nombre: string, origen: string, fecha_corte: ?string, filas: int, estado: string, anios: list<Anio>, tipo: string, archivo: ?array{rechazo: ?string, rechazado_el: ?int, dimensiones: list<string>, numericas: list<string>}}
 */
class Sources {
	public const ORIGIN_DEIS = 'datos públicos DEIS';

	/** A month's origen where the establishment's planilla covers it (docs/adr/0010, Resumen::origin). */
	public const ORIGIN_PLANILLA = 'planilla del establecimiento';

	/** Fuente id → the REM serie it is. */
	public const REM = ['rem-a' => 'A', 'rem-bm' => 'BM', 'rem-bs' => 'BS', 'rem-d' => 'D', 'rem-p' => 'P'];

	public const REGISTER = 'establecimientos';

	public const PIV = 'piv';

	public const ORIGIN_FONASA = 'FONASA';

	/** An Archivo de la unidad's origen, before the date its read version was saved. */
	public const ORIGIN_ARCHIVO = 'archivo de la unidad, guardado el ';

	/** A fuente's tipo: one this app reads from a publisher, or an Archivo de la unidad. */
	public const SYSTEM = 'sistema';

	public const ARCHIVO = 'archivo';

	public const OK = 'ok';

	public const INCOMPLETE = 'incompleto';

	public const EMPTY = 'sin datos';

	public function __construct(
		private IngestStateMapper $states,
		private Catalog $catalog,
		private Register $register,
		private YearWindow $window,
		private PivImporter $piv,
		private Archivos $archivos,
		private EstablishmentConfig $establishment,
		private IDBConnection $db,
	) {
	}

	/** @return list<Fuente> */
	public function all(): array {
		$states = $this->states->findAll();
		$dictionaries = $this->catalog->status();

		return [
			...array_map(static fn (string $id): array => self::rem($id, $states, $dictionaries), array_keys(self::REM)),
			self::register($this->register->status()),
			self::piv($this->piv->cortes()),
			...array_map(self::archivo(...), $this->archivos->all()),
		];
	}

	/** @return list<Fuente> all(), its REM fuentes with the planillas' months: as GET fuentes serves them */
	public function served(): array {
		$planillas = $this->planillas();

		return array_map(fn (array $fuente): array => $this->withPlanillas($fuente, $planillas), $this->all());
	}

	/**
	 * One fuente with its catálogo: for REM, one year's hojas, secciones,
	 * prestaciones and columns (the newest loaded year when none is asked
	 * for); for the establishments, the values of the attributes a consulta groups by;
	 * for the PIV, FONASA's cortes; for an Archivo de la unidad, the values
	 * each of its dimensions holds.
	 *
	 * @return Fuente&array{catalogo: array<string, mixed>}
	 * @throws DoesNotExistException no fuente has that id
	 * @throws RefusedException the year is not one DEIS could have published
	 */
	public function one(string $id, ?int $anio): array {
		if ($id === self::REGISTER) {
			return self::register($this->register->status()) + ['catalogo' => $this->register->dimensions()];
		}
		if ($id === self::PIV) {
			$cortes = $this->piv->cortes();

			return self::piv($cortes) + ['catalogo' => ['cortes' => array_map(static fn (array $corte): array => [
				'corte' => $corte['corte'],
				'establecimientos' => $corte['establishments'],
				'inscritos' => $corte['inscritos'],
			], $cortes)]];
		}
		$archivo = $this->archivos->one($id);
		if ($archivo !== null) {
			return self::archivo($archivo) + ['catalogo' => ['dimensiones' => $this->archivos->values($id, $archivo['dimensiones'])]];
		}
		if (!isset(self::REM[$id])) {
			throw new DoesNotExistException(sprintf('No hay una fuente «%s».', $id));
		}

		$fuente = $this->withPlanillas(self::rem($id, $this->states->findAll(), $this->catalog->status()), $this->planillas());
		$current = $this->window->currentYear();
		$anio ??= $fuente['anios'][0]['anio'] ?? $current;
		if ($anio < YearWindow::EARLIEST || $anio > $current) {
			throw new RefusedException(sprintf('El año debe estar entre %d y %d.', YearWindow::EARLIEST, $current));
		}

		return $fuente + ['catalogo' => $this->catalog->tree($anio, self::REM[$id])];
	}

	/**
	 * A REM fuente from the ingest rows and the dictionary rows: one entry per
	 * year this install knows, newest first, as IngestStateMapper::findAll
	 * orders them.
	 *
	 * @param list<IngestState> $states
	 * @param list<Status> $dictionaries
	 * @return Fuente
	 */
	public static function rem(string $id, array $states, array $dictionaries): array {
		$serie = self::REM[$id];
		$labels = [];
		foreach ($dictionaries as $dictionary) {
			if ($dictionary['serie'] === $serie) {
				$labels[$dictionary['anio']] = $dictionary;
			}
		}

		$anios = [];
		foreach ($states as $state) {
			if ($state->getSerie() !== $serie) {
				continue;
			}
			$anios[] = [
				'anio' => $state->getAnio(),
				'fecha_corte' => $state->getFechaCorte(),
				'filas' => $state->getRowCount(),
				'estado' => match (true) {
					$state->getRowCount() === 0 => self::EMPTY,
					$state->isIncomplete() => self::INCOMPLETE,
					default => self::OK,
				},
				'sin_descripcion' => $labels[$state->getAnio()]['unmapped'] ?? 0,
				'etiquetas_de' => $labels[$state->getAnio()]['labelsFrom'] ?? null,
			];
		}

		return self::summed($id, self::ORIGIN_DEIS, $anios);
	}

	/**
	 * A REM fuente over its years.
	 *
	 * @param list<Anio> $anios newest first
	 * @return Fuente
	 */
	private static function summed(string $id, string $origin, array $anios): array {
		$loaded = array_filter($anios, static fn (array $anio): bool => $anio['filas'] > 0);
		$cortes = array_filter(array_column($loaded, 'fecha_corte'));

		return [
			'id' => $id,
			'nombre' => 'REM Serie ' . self::REM[$id],
			'origen' => $origin,
			'fecha_corte' => $cortes === [] ? null : max($cortes),
			'filas' => array_sum(array_column($anios, 'filas')),
			'estado' => match (true) {
				$loaded === [] => self::EMPTY,
				in_array(self::INCOMPLETE, array_column($loaded, 'estado'), true) => self::INCOMPLETE,
				default => self::OK,
			},
			'anios' => $anios,
			'tipo' => self::SYSTEM,
			'archivo' => null,
		];
	}

	/**
	 * $fuente with the months of its serie's planillas, if it is a REM one
	 * that has any. A year DEIS holds no row of ours for is the planillas'
	 * alone; any other keeps DEIS's rows and reaches the later of the two
	 * last months.
	 *
	 * @param Fuente $fuente
	 * @param array<string, array<int, array{filas: int, mes: int}>> $planillas as planillas() reads them
	 * @return Fuente
	 */
	private function withPlanillas(array $fuente, array $planillas): array {
		$serie = self::REM[$fuente['id']] ?? '';
		if (!isset($planillas[$serie])) {
			return $fuente;
		}

		$anios = array_column($fuente['anios'], null, 'anio');
		$deis = array_sum(array_column($fuente['anios'], 'filas')) > 0;
		foreach ($planillas[$serie] as $anio => $own) {
			$until = sprintf('%04d-%02d', $anio, $own['mes']);
			if (($anios[$anio]['filas'] ?? 0) > 0) {
				$anios[$anio]['fecha_corte'] = max($anios[$anio]['fecha_corte'], $until);
				continue;
			}
			$anios[$anio] = [
				'anio' => $anio,
				'fecha_corte' => $until,
				'filas' => $own['filas'],
				'estado' => self::OK,
				'sin_descripcion' => 0,
				'etiquetas_de' => $this->catalog->labelYear($anio, $serie),
			];
		}
		krsort($anios);

		return self::summed($fuente['id'], $deis ? self::ORIGIN_DEIS . ' y ' . self::ORIGIN_PLANILLA : self::ORIGIN_PLANILLA, array_values($anios));
	}

	/**
	 * The establishment's planilla rows with a written number, up to the
	 * current year: serie → year → how many, and their last month.
	 *
	 * @return array<string, array<int, array{filas: int, mes: int}>>
	 */
	private function planillas(): array {
		$local = $this->establishment->get();
		if (!$local->isConfigured()) {
			return [];
		}

		$result = $this->db->executeQuery(
			'SELECT serie, anio, count(*) AS filas, max(mes) AS mes FROM *PREFIX*estadistica_planilla_rem '
			. 'WHERE file_id IN (SELECT file_id FROM (' . QueryCompiler::PLANILLAS . ') n WHERE estab = ?) '
			. 'AND anio <= ? AND ' . QueryExecutor::written() . ' GROUP BY serie, anio',
			[(int)$local->deisCode, $this->window->currentYear()],
		);
		$years = [];
		while (($row = $result->fetch()) !== false) {
			$years[(string)$row['serie']][(int)$row['anio']] = ['filas' => (int)$row['filas'], 'mes' => (int)$row['mes']];
		}
		$result->closeCursor();

		return $years;
	}

	/**
	 * The establishments as a fuente. Its fecha de corte is the year DEIS put
	 * on the file, or the day a dropped one was loaded.
	 *
	 * @param array{origin: ?string, year: ?int, loadedAt: ?int, rows: int} $status
	 * @return Fuente
	 */
	public static function register(array $status): array {
		return [
			'id' => self::REGISTER,
			'nombre' => 'Establecimientos de salud (Base de Establecimientos)',
			'origen' => self::ORIGIN_DEIS,
			'fecha_corte' => match (true) {
				$status['year'] !== null => (string)$status['year'],
				$status['loadedAt'] !== null => gmdate('Y-m-d', $status['loadedAt']),
				default => null,
			},
			'filas' => $status['rows'],
			'estado' => $status['rows'] > 0 ? self::OK : self::EMPTY,
			'anios' => [],
			'tipo' => self::SYSTEM,
			'archivo' => null,
		];
	}

	/**
	 * FONASA's Población Inscrita Validada as a fuente. Its fecha de corte is
	 * the newest corte a FONASA file brought (YYYY-MM-DD).
	 *
	 * @param list<Corte> $cortes newest first (PivImporter::cortes)
	 * @return Fuente
	 */
	public static function piv(array $cortes): array {
		return [
			'id' => self::PIV,
			'nombre' => 'Población inscrita validada (FONASA)',
			'origen' => self::ORIGIN_FONASA,
			'fecha_corte' => $cortes[0]['corte'] ?? null,
			'filas' => array_sum(array_column($cortes, 'rows')),
			'estado' => $cortes === [] ? self::EMPTY : self::OK,
			'anios' => [],
			'tipo' => self::SYSTEM,
			'archivo' => null,
		];
	}

	/**
	 * An Archivo de la unidad as a fuente. Its origen carries the day its read
	 * version was saved, and its fecha de corte is its last month with a
	 * figure (YYYY-MM).
	 *
	 * @param Archivo $archivo as Archivos::all lists it
	 * @return Fuente
	 */
	public static function archivo(array $archivo): array {
		return [
			'id' => $archivo['id'],
			'nombre' => $archivo['nombre'],
			'origen' => self::ORIGIN_ARCHIVO . gmdate('d-m-Y', $archivo['mtime']),
			'fecha_corte' => $archivo['fecha_corte'],
			'filas' => $archivo['filas'],
			'estado' => $archivo['fecha_corte'] === null ? self::EMPTY : self::OK,
			'anios' => [],
			'tipo' => self::ARCHIVO,
			'archivo' => ['rechazo' => $archivo['rechazo'], 'rechazado_el' => $archivo['rechazado_el'], 'dimensiones' => $archivo['dimensiones'], 'numericas' => $archivo['numericas']],
		];
	}
}
