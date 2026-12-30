<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Db\IngestState;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Piv\PivImporter;

/**
 * The fuentes: what this install holds, where it comes from, up to when, and
 * how whole it is (acceptance a14). The metas carry theirs over OCS, and the
 * informe prints them.
 *
 * M1's fuentes are system fuentes with fixed ids (M2 contract notes): the five
 * REM series and FONASA's Población Inscrita Validada.
 * The origen is the publisher, whatever carried the file here: a dropped zip
 * holds DEIS's figures all the same. A PIV figure an admin typed is not
 * FONASA's, and no fuente counts it.
 *
 * A REM fuente is DEIS's loads alone, which the metas count their DEIS months
 * by (Resumen::origin): no planilla is in it.
 *
 * The payload is the public contract, so its keys are Spanish (the Naming
 * decision); the shapers are pure, so ApiContractTest reads the served keys
 * from them.
 *
 * @psalm-import-type Status from Catalog
 * @psalm-import-type Corte from PivImporter
 * @psalm-type Anio = array{anio: int, fecha_corte: ?string, filas: int, estado: string, sin_descripcion: int, etiquetas_de: ?int}
 * @psalm-type Fuente = array{id: string, nombre: string, origen: string, fecha_corte: ?string, filas: int, estado: string, anios: list<Anio>}
 */
class Sources {
	public const ORIGIN_DEIS = 'datos públicos DEIS';

	/** A month's origen where the establishment's planilla covers it (docs/adr/0010, Resumen::origin). */
	public const ORIGIN_PLANILLA = 'planilla del establecimiento';

	/** Fuente id → the REM serie it is. */
	public const REM = ['rem-a' => 'A', 'rem-bm' => 'BM', 'rem-bs' => 'BS', 'rem-d' => 'D', 'rem-p' => 'P'];

	public const PIV = 'piv';

	public const ORIGIN_FONASA = 'FONASA';

	public const OK = 'ok';

	public const INCOMPLETE = 'incompleto';

	public const EMPTY = 'sin datos';

	public function __construct(
		private IngestStateMapper $states,
		private Catalog $catalog,
		private PivImporter $piv,
	) {
	}

	/** @return list<Fuente> */
	public function all(): array {
		$states = $this->states->findAll();
		$dictionaries = $this->catalog->status();

		return [
			...array_map(static fn (string $id): array => self::rem($id, $states, $dictionaries), array_keys(self::REM)),
			self::piv($this->piv->cortes()),
		];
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

		$loaded = array_filter($anios, static fn (array $anio): bool => $anio['filas'] > 0);
		$cortes = array_filter(array_column($loaded, 'fecha_corte'));

		return [
			'id' => $id,
			'nombre' => 'REM Serie ' . $serie,
			'origen' => self::ORIGIN_DEIS,
			'fecha_corte' => $cortes === [] ? null : max($cortes),
			'filas' => array_sum(array_column($anios, 'filas')),
			'estado' => match (true) {
				$loaded === [] => self::EMPTY,
				in_array(self::INCOMPLETE, array_column($loaded, 'estado'), true) => self::INCOMPLETE,
				default => self::OK,
			},
			'anios' => $anios,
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
		];
	}
}
