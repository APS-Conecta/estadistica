<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Goals;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\YearWindow;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * «Configuración» → «Metas Sanitarias»: for each meta of the newest metas, the
 * numerador and denominador of the year being counted, the projection to
 * December of the year before the metas', the meta mínima and the meta
 * comprometida. The figures the REM gives are read; only the others are typed
 * (Goals::commit). A manual meta's two are the metas' year's.
 *
 * @psalm-type Side = array{valor: ?float, rem: bool}
 * @psalm-type Row = array{codigo: string, nombre: string, resolucion: ?array{numerador: string, denominador: string, evaluacion: string, regla: string}, meta_nacional: float, manual: bool, numerador: Side, denominador: Side, proyeccion: ?array{valor: ?float, typed: bool}, cumplio: ?bool, minimo: ?array{porcentaje: ?float, base: ?int, motivo: ?string}, fija: bool, comprometida: ?float, cumplimiento: ?float}
 * @psalm-type Respuesta = array{anio: int, anio_cifras: int, establecimiento: bool, metas: list<Row>}
 */
class Configuracion {
	public function __construct(
		private Goals $goals,
		private GoalEvaluator $evaluator,
		private Resumen $resumen,
		private EstablishmentConfig $establishment,
		private YearWindow $window,
	) {
	}

	/**
	 * @return Respuesta
	 * @throws DoesNotExistException no metas are loaded
	 * @throws RefusedException
	 */
	public function view(): array {
		$local = $this->establishment->get();
		[$resumen, $typed] = $this->resumen->detail($local);
		$anio = $resumen['anio'];
		$document = $this->goals->get($anio);
		$metas = array_column($document['indicadores'] ?? [], null, 'codigo');
		// A manual meta has no histórico: the year being counted is the other cards'.
		$counted = array_filter(array_map(static fn (array $card): ?int => $card['historico'][array_key_last($card['historico'])]['anio'] ?? null, $resumen['metas']));
		$countedYear = $counted === [] ? $anio : max($counted);
		$estab = $local->isConfigured() ? (int)$local->deisCode : null;
		[$own, $base, $goal] = $estab === null || $document === null ? [[], [], []] : [
			$this->goals->figures($document, $countedYear, $estab),
			$this->goals->commitments($anio - 1, $estab),
			$this->goals->commitments($anio, $estab),
		];

		$rows = [];
		foreach ($resumen['metas'] as $i => $card) {
			$codigo = $card['codigo'];
			$meta = $metas[$codigo];
			$meses = $card['historico'][array_key_last($card['historico'])]['meses'] ?? [];
			$rule = $meta['meta_minima'];
			$rows[] = [
				'codigo' => $codigo,
				'nombre' => $card['nombre'],
				'resolucion' => $card['resolucion'],
				'meta_nacional' => $card['meta_nacional'],
				'manual' => $card['manual'],
				'numerador' => self::side(self::rem($meta, $meses, $typed[$i], 'numerador'), $own[$codigo]['numerador'] ?? null),
				'denominador' => self::side(self::rem($meta, $meses, $typed[$i], 'denominador'), $own[$codigo]['denominador'] ?? null),
				'proyeccion' => ($rule['brecha'] ?? null) === null ? null : [
					'valor' => $base[$codigo]['proyeccion'] ?? Resumen::projection($card['historico'], $anio - 1),
					'typed' => ($base[$codigo]['proyeccion'] ?? null) !== null,
				],
				'cumplio' => ($rule['brecha_si_cumplio'] ?? null) === null ? null : $base[$codigo]['cumplio'] ?? false,
				'minimo' => $card['meta_minima'],
				'fija' => ($rule['fija'] ?? null) !== null,
				'comprometida' => $goal[$codigo]['meta'] ?? null,
				'cumplimiento' => $goal[$codigo]['cumplimiento'] ?? null,
			];
		}

		return ['anio' => $anio, 'anio_cifras' => $countedYear, 'establecimiento' => $estab !== null, 'metas' => $rows];
	}

	/**
	 * Goals::commit, refusing a numerador or denominador the REM gives for
	 * $anio.
	 *
	 * @param list<mixed> $commitments
	 * @return Respuesta
	 * @throws DoesNotExistException
	 * @throws RefusedException
	 */
	public function save(int $anio, array $commitments): array {
		$local = $this->establishment->get();
		$newest = $this->goals->get($this->goals->years()[0] ?? $anio);
		$rem = [];
		if ($local->isConfigured() && $newest !== null) {
			$counted = $this->evaluator->history($newest, $this->window->metasFirstYear(), $local)[$anio] ?? null;
			foreach ($counted['indicadores'] ?? [] as $i => $indicador) {
				foreach (['numerador', 'denominador'] as $side) {
					$rem[$indicador['codigo']][$side] = self::rem($newest['indicadores'][$i], $indicador['meses'], $counted['typed'][$i], $side) !== null;
				}
			}
		}
		$this->goals->commit($anio, $commitments, $rem);

		return $this->view();
	}

	/**
	 * The figure the REM gives for one side of a meta: at the last month with a
	 * numerador that has it, else the last of the year's months. Null when the
	 * REM gives none: the side has no route, or its figure stands in (typed).
	 *
	 * @param array<string, mixed> $meta a GoalSeed indicador
	 * @param list<array<string, mixed>> $meses the year's, as GoalEvaluator or the Resumen's histórico serves them
	 * @param array{numerador: bool, denominador: bool} $typed GoalEvaluator::history's
	 */
	private static function rem(array $meta, array $meses, array $typed, string $side): ?float {
		$routed = $side === 'numerador' ? !$meta['manual'] : $meta['base'] === GoalSeed::BASE_REM;
		if (!$routed || $typed[$side]) {
			return null;
		}
		$counted = array_filter($meses, static fn (array $mes): bool => $mes['numerador'] !== null);
		$read = array_filter(array_column($counted, $side), 'is_float') ?: array_filter(array_column($meses, $side), 'is_float');

		return $read === [] ? null : end($read);
	}

	/** @return Side the REM's figure, locked, else what was typed */
	private static function side(?float $rem, ?float $typed): array {
		return $rem === null ? ['valor' => $typed, 'rem' => false] : ['valor' => $rem, 'rem' => true];
	}
}
