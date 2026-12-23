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
 * (Goals::commit).
 *
 * @psalm-type Lado = array{valor: ?float, rem: bool}
 * @psalm-type Fila = array{codigo: string, nombre: string, resolucion: ?array{numerador: string, denominador: string, evaluacion: string, regla: string}, meta_nacional: float, manual: bool, numerador: Lado, denominador: Lado, proyeccion: ?array{valor: ?float, escrita: bool}, cumplio: ?bool, minimo: ?array{porcentaje: ?float, base: ?int, motivo: ?string}, fija: bool, comprometida: ?float, cumplimiento: ?float}
 * @psalm-type Respuesta = array{anio: int, anio_cifras: int, establecimiento: bool, metas: list<Fila>}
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
		[$resumen, $escrito] = $this->resumen->detail($local);
		$anio = $resumen['anio'];
		$metas = array_column($this->goals->get($anio)['indicadores'] ?? [], null, 'codigo');
		// A manual meta has no histórico: the year being counted is the other cards'.
		$counted = array_filter(array_map(static fn (array $card): ?int => $card['historico'][array_key_last($card['historico'])]['anio'] ?? null, $resumen['metas']));
		$cifras = $counted === [] ? $anio : max($counted);
		$estab = $local->isConfigured() ? (int)$local->deisCode : null;
		[$own, $base, $goal] = $estab === null ? [[], [], []] : [
			$this->goals->commitments($cifras, $estab),
			$this->goals->commitments($anio - 1, $estab),
			$this->goals->commitments($anio, $estab),
		];

		$filas = [];
		foreach ($resumen['metas'] as $i => $card) {
			$codigo = $card['codigo'];
			$meta = $metas[$codigo];
			$meses = $card['historico'][array_key_last($card['historico'])]['meses'] ?? [];
			$rule = $meta['meta_minima'];
			$filas[] = [
				'codigo' => $codigo,
				'nombre' => $card['nombre'],
				'resolucion' => $card['resolucion'],
				'meta_nacional' => $card['meta_nacional'],
				'manual' => $card['manual'],
				'numerador' => self::side($meses, 'numerador', !$card['manual'] && !$escrito[$i]['numerador'], $own[$codigo]['numerador'] ?? null),
				'denominador' => self::side($meses, 'denominador', $meta['base'] === GoalSeed::BASE_REM && !$escrito[$i]['denominador'], $own[$codigo]['denominador'] ?? null),
				'proyeccion' => ($rule['brecha'] ?? null) === null ? null : [
					'valor' => $base[$codigo]['proyeccion'] ?? Resumen::projection($card['historico'], $anio - 1),
					'escrita' => ($base[$codigo]['proyeccion'] ?? null) !== null,
				],
				'cumplio' => ($rule['brecha_si_cumplio'] ?? null) === null ? null : $base[$codigo]['cumplio'] ?? false,
				'minimo' => $card['meta_minima'],
				'fija' => ($rule['fija'] ?? null) !== null,
				'comprometida' => $goal[$codigo]['meta'] ?? null,
				'cumplimiento' => $goal[$codigo]['cumplimiento'] ?? null,
			];
		}

		return ['anio' => $anio, 'anio_cifras' => $cifras, 'establecimiento' => $estab !== null, 'metas' => $filas];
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
			$counted = $this->evaluator->history($newest, $this->window->firstYear(), $local)[$anio] ?? null;
			foreach ($counted['indicadores'] ?? [] as $i => $indicador) {
				$fromRem = ['numerador' => !$indicador['manual'], 'denominador' => $newest['indicadores'][$i]['base'] === GoalSeed::BASE_REM];
				foreach ($fromRem as $side => $routed) {
					$rem[$indicador['codigo']][$side] = $routed && !$counted['escrito'][$i][$side]
						&& array_filter(array_column($indicador['meses'], $side), 'is_float') !== [];
				}
			}
		}
		$this->goals->commit($anio, $commitments, $rem);

		return $this->view();
	}

	/**
	 * One side of a meta: what the REM gives at the last month with a
	 * numerador, else what was typed for the year being counted.
	 *
	 * @param list<array<string, mixed>> $meses the year's, as the Resumen's histórico serves them
	 * @return Lado
	 */
	private static function side(array $meses, string $side, bool $routed, ?float $typed): array {
		$counted = array_filter($meses, static fn (array $mes): bool => $mes['numerador'] !== null);
		$read = array_filter(array_column($counted === [] ? $meses : $counted, $side), 'is_float');

		return $routed && $read !== [] ? ['valor' => end($read), 'rem' => true] : ['valor' => $typed, 'rem' => false];
	}
}
