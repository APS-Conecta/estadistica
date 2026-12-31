<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Goals;

use OCA\Estadistica\Domain\Establishment;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Piv\Population;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\YearWindow;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The Metas Sanitarias month by month (acceptance a12, a13): for each meta of
 * a year, this install's establishment's numerador, denominador and %, and its
 * gaps to the meta comprometida and to the meta nacional. Only our centre's
 * figures: the published fields nacional and pares are null (#195).
 *
 * - **A month is the progress up to it.** A Serie A route adds up from its
 *   periodo's first month to that month, and no further than the periodo's
 *   last: Meta I's denominator stops in September. A Serie P route is a
 *   snapshot at a corte (June and December, measured on SERIE_REM_2025), so a
 *   month shows the latest corte up to it, and nothing before the first;
 *   carried() names the months that show an earlier one.
 * - **No figure past the data.** A Serie A month after the establishment's
 *   own last month with a written number (#25) has none yet, rather than
 *   repeating the last month's.
 * - **Denominators.** REM, like a numerador; FONASA's inscritos for the meta
 *   year (Population: its corte rule, whole bands only), each age group times
 *   its prevalence; or the establishment's commitment alone. A committed
 *   figure wins over FONASA's (docs/adr/0007).
 * - **Typed figures.** A numerador, or a REM denominator, typed in
 *   Configuración counts only while the REM gives none that year.
 * - Every REM route is asked through QueryExecutor, in one read-only snapshot,
 *   with the statement its consulta compiles to (docs/adr/0006).
 *
 * The month rules are pure and public (GoalEvaluatorTest).
 *
 * @psalm-import-type Metas from GoalSeed
 * @psalm-import-type Indicador from GoalSeed
 * @psalm-import-type Parte from GoalSeed
 * @psalm-import-type Grupo from GoalSeed
 * @psalm-import-type Commitment from Goals
 * @psalm-import-type Punto from \OCA\Estadistica\Query\QueryCompiler
 * @psalm-import-type Inscritos from Population
 * @psalm-import-type Fuente from Sources
 * @psalm-type Mes = array{mes: string, numerador: ?float, denominador: ?float, porcentaje: ?float, brecha_comprometida: ?float, brecha_nacional: ?float, nacional: ?float, pares: ?float}
 * @psalm-type Poblacion = array{comprometida: bool, corte: ?string, factor: ?float, falta_oficial: bool}
 * @psalm-type Carried = array{numerador: list<string>, denominador: list<string>}
 * @psalm-type Meta = array{codigo: string, nombre: string, indicador: string, resolucion: ?array{numerador: string, denominador: string, evaluacion: string, regla: string}, meta_nacional: float, meta_comprometida: ?float, peso: ?float, nota: ?string, numerador: ?array<string, mixed>, denominador: ?array<string, mixed>, manual: bool, cumplimiento: ?float, denominador_comprometido: ?float, poblacion: ?Poblacion, meses: list<Mes>}
 * @psalm-type Respuesta = array{anios: list<int>, anio: int, nombre: string, referencia: string, nota: ?string, diccionarios: array<string, string>, version: int, establecimiento: ?string, pares: ?array<string, string>, aviso: ?string, fuentes: list<Fuente>, fecha_corte_local: ?array<string, ?string>, indicadores: list<Meta>}
 */
class GoalEvaluator {
	private const NO_COMMITMENT = ['meta' => null, 'denominador' => null, 'cumplimiento' => null, 'numerador' => null, 'proyeccion' => null, 'cumplio' => null];

	public function __construct(
		private Goals $goals,
		private QueryExecutor $executor,
		private Population $population,
		private Sources $sources,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @param ?int $anio the metas' year; null for the newest with metas up to the current year (else the newest)
	 * @return Respuesta
	 * @throws DoesNotExistException no metas for that year
	 * @throws RefusedException
	 */
	public function evaluate(?int $anio, Establishment $local): array {
		$years = $this->goals->years();
		$anio ??= self::defaultYear($years, (int)gmdate('Y', $this->time->getTime()));
		$metas = $anio === null ? null : $this->goals->get($anio);
		if ($anio === null || $metas === null) {
			throw new DoesNotExistException('No hay Metas Sanitarias cargadas para ese año.');
		}

		$estab = $local->isConfigured() ? (int)$local->deisCode : null;
		$fuentes = array_column($this->sources->all(), null, 'id');
		$commitments = $estab === null ? [] : $this->goals->commitments($anio, $estab);
		$counted = $this->count([$anio => [$metas, $commitments]], $estab, YearWindow::EARLIEST)[$anio];

		return self::response($years, $metas, $estab === null ? null : $local->deisCode,
			[$fuentes['rem-a'], $fuentes['rem-p'], $fuentes['piv']], $counted['fecha_corte_local'], $counted['indicadores']);
	}

	/**
	 * The Resumen's histórico (docs/adr/0009): the newest metas counted for
	 * the establishment over each year from
	 * $firstYear to the current year, every periodo moved by whole years
	 * (GoalSeed::shift). The current year is the latest with a figure of
	 * the establishment, from a planilla or from DEIS, and never past the
	 * metas' own, which it is with no figure at all: October's metas of next
	 * year are counted over this year's figures. DEIS's months before
	 * $firstYear count nowhere in the answer; a planilla's do, whatever their
	 * year (QueryCompiler::DESDE).
	 * Every year is asked in one read-only snapshot.
	 * Each year reads the figures typed for it (Goals::figures), the official
	 * ones of that year; the meta comprometida and the cumplimiento informado
	 * stay the metas year's. Beside each meta, the months its local Serie P
	 * figure only carries an earlier corte (carried()); and, the same beside
	 * every year, the months the establishment's planillas cover
	 * (QueryExecutor::planillas), read in that snapshot.
	 *
	 * @param Metas $metas
	 * @return array<int, array{indicadores: list<Meta>, carried: list<Carried>, typed: list<array{numerador: bool, denominador: bool}>, fecha_corte_local: ?array<string, ?string>, planillas: array<string, array<string, string>>}> by year, oldest first; the last is the current year
	 * @throws RefusedException
	 */
	public function history(array $metas, int $firstYear, Establishment $local): array {
		$estab = $local->isConfigured() ? (int)$local->deisCode : null;
		$current = ($estab === null ? null : $this->executor->readOnly(fn (): ?int => $this->executor->lastYear($estab, $metas['anio'], $firstYear))) ?? $metas['anio'];
		$newest = $estab === null ? [] : $this->goals->commitments($metas['anio'], $estab);
		$years = [];
		foreach (range(min($firstYear, $current), $current) as $year) {
			$figures = $estab === null ? [] : $this->goals->figures($metas, $year, $estab);
			$commitments = [];
			foreach ($metas['indicadores'] as $meta) {
				$codigo = $meta['codigo'];
				// The figures typed in Configuración are the year's (Goals::figures); the meta comprometida is the metas'.
				$commitments[$codigo] = ($figures[$codigo] ?? []) + ($newest[$codigo] ?? self::NO_COMMITMENT);
			}
			$years[$year] = [GoalSeed::shift($metas, $year - $metas['anio']), $commitments];
		}

		return $this->count($years, $estab, $firstYear);
	}

	/**
	 * Each year's metas, asked in one read-only snapshot so no meta mixes
	 * two loads, then counted month by month.
	 *
	 * @param non-empty-array<int, array{0: Metas, 1: array<string, Commitment>}> $years each year's metas and commitments, by year
	 * @param int $desde the first of DEIS's years that count (QueryCompiler::DESDE)
	 * @return array<int, array{indicadores: list<Meta>, carried: list<Carried>, typed: list<array{numerador: bool, denominador: bool}>, fecha_corte_local: ?array<string, ?string>, planillas: array<string, array<string, string>>}>
	 * @throws RefusedException
	 */
	private function count(array $years, ?int $estab, int $desde): array {
		$now = $this->time->getTime();
		[$answers, $own, $planillas] = $this->ask(array_column($years, 0), $estab, $desde);

		$counted = [];
		foreach ($years as $anio => [$metas, $commitments]) {
			$months = self::months($anio, (int)gmdate('Y', $now), (int)gmdate('n', $now));
			$localThrough = ($own[$anio]['rem-a'] ?? null) === null ? null : (int)str_replace('-', '', $own[$anio]['rem-a']);
			$inscritos = $estab !== null && in_array(GoalSeed::BASE_POPULATION, array_column($metas['indicadores'], 'base'), true)
				? $this->population->local($anio, $estab)
				: null;

			$indicadores = [];
			$carried = [];
			$standIns = [];
			foreach ($metas['indicadores'] as $meta) {
				$commitment = $commitments[$meta['codigo']] ?? self::NO_COMMITMENT;
				$standIn = null;
				$indicadores[] = self::indicator($meta, $commitment, $answers, $inscritos, $estab !== null, $anio, $months, $localThrough, $standIn);
				$standIns[] = $standIn;
				$carried[] = self::carried($meta, $answers, $anio, $months);
			}
			$counted[$anio] = ['indicadores' => $indicadores, 'carried' => $carried, 'typed' => $standIns, 'fecha_corte_local' => $own[$anio] ?? null, 'planillas' => $planillas];
		}

		return $counted;
	}

	/**
	 * The answer's shape, in one place, so ApiContractTest reads the served
	 * keys from it.
	 *
	 * @param list<int> $years
	 * @param Metas $metas
	 * @param list<Fuente> $fuentes
	 * @param ?array<string, ?string> $fechaCorteLocal the establishment's own last month, by fuente; null without one
	 * @param list<Meta> $indicadores
	 * @return Respuesta
	 */
	public static function response(array $years, array $metas, ?string $establecimiento, array $fuentes, ?array $fechaCorteLocal, array $indicadores): array {
		return [
			'anios' => $years,
			'anio' => $metas['anio'],
			'nombre' => $metas['nombre'],
			'referencia' => $metas['referencia'],
			'nota' => $metas['nota'],
			'diccionarios' => $metas['diccionarios'],
			'version' => $metas['version'],
			'establecimiento' => $establecimiento,
			'pares' => null,
			'aviso' => null,
			'fuentes' => $fuentes,
			'fecha_corte_local' => $fechaCorteLocal,
			'indicadores' => $indicadores,
		];
	}

	/**
	 * One meta as the view and the API read it, from its routes' answers.
	 *
	 * @param Indicador $meta
	 * @param Commitment $commitment
	 * @param array<int, list<Punto>> $answers each route's series of the establishment, by spl_object_id of its QuerySpec; none without one
	 * @param ?Inscritos $inscritos the establishment's
	 * @param ?int $localThrough the establishment's own last reported month (YYYYMM)
	 * @param ?array{numerador: bool, denominador: bool} $typed set to which figures the typed ones stand in for
	 * @return Meta
	 */
	public static function indicator(array $meta, array $commitment, array $answers, ?array $inscritos, bool $configured, int $anio, int $months, ?int $localThrough, ?array &$typed = null): array {
		$typed = ['numerador' => false, 'denominador' => false];
		$counted = in_array($meta['base'], [GoalSeed::BASE_POPULATION, GoalSeed::BASE_COMMITTED], true);
		$indicator = [
			'codigo' => $meta['codigo'],
			'nombre' => $meta['nombre'],
			'indicador' => $meta['indicador'],
			'resolucion' => $meta['resolucion'],
			'meta_nacional' => $meta['meta_nacional'],
			'meta_comprometida' => $commitment['meta'],
			'peso' => $meta['peso'],
			'nota' => $meta['nota'],
			'numerador' => $meta['ruta']['numerador'],
			'denominador' => $meta['ruta']['denominador'],
			'manual' => $meta['manual'],
			// A manual meta is its numerador over its denominador once both are typed, the percentage typed before until then.
			'cumplimiento' => $meta['manual'] ? self::percent($commitment['numerador'] ?? null, $commitment['denominador']) ?? $commitment['cumplimiento'] : null,
			'denominador_comprometido' => $counted ? $commitment['denominador'] : null,
			'poblacion' => null,
			'meses' => [],
		];
		if ($meta['manual'] || $meta['numerador'] === null) {
			return $indicator;
		}

		$numerador = $configured ? self::route($meta['numerador'], $answers, $anio, $months, $localThrough) : null;
		$denominador = $configured && $meta['denominador'] !== null
			? self::route($meta['denominador'], $answers, $anio, $months, $localThrough)
			: null;

		$committed = $configured ? $commitment['denominador'] : null;
		// A figure typed in Configuración stands in only while the REM gives none.
		if ($configured) {
			$numerador = self::standIn($numerador, $commitment['numerador'] ?? null, $months, $typed['numerador']);
		}
		if ($configured && $meta['base'] === GoalSeed::BASE_REM) {
			$denominador = self::standIn($denominador, $committed, $months, $typed['denominador']);
		}
		if ($meta['base'] === GoalSeed::BASE_POPULATION) {
			$whole = array_filter($meta['poblacion'], static fn (array $group): bool => !Population::whole($group['desde'], $group['hasta'])) === [];
			$fonasa = $committed === null && $whole;
			$indicator['poblacion'] = [
				'comprometida' => $committed !== null,
				'corte' => $fonasa ? ($inscritos['corte'] ?? null) : null,
				'factor' => $fonasa ? ($inscritos['factor'] ?? null) : null,
				'falta_oficial' => $committed === null && !$whole,
			];
			$valor = $committed ?? self::people($meta['poblacion'], $inscritos);
			$denominador = $valor === null || !$configured ? null : array_fill(0, $months, $valor);
		} elseif ($meta['base'] === GoalSeed::BASE_COMMITTED) {
			$indicator['poblacion'] = ['comprometida' => $committed !== null, 'corte' => null, 'factor' => null, 'falta_oficial' => $committed === null];
			$denominador = $committed === null ? null : array_fill(0, $months, $committed);
		}

		for ($i = 0; $i < $months; $i++) {
			$indicator['meses'][] = self::month(
				sprintf('%04d-%02d', $anio, $i + 1),
				$numerador[$i] ?? null,
				$denominador[$i] ?? null,
				$commitment['meta'],
				$meta['meta_nacional'],
			);
		}

		return $indicator;
	}

	/**
	 * $rem, or $value at every month when $rem has no figure at all.
	 *
	 * @param ?list<?float> $rem
	 * @return ?list<?float>
	 */
	private static function standIn(?array $rem, ?float $value, int $months, bool &$used): ?array {
		$used = $value !== null && array_filter($rem ?? [], 'is_float') === [];

		return $used ? array_fill(0, $months, $value) : $rem;
	}

	/**
	 * One month of a meta: the local figures, their % and gaps; the published
	 * fields nacional and pares are null. The shape in one place, so
	 * ApiContractTest reads the served keys from it.
	 *
	 * @return Mes
	 */
	public static function month(string $mes, ?float $numerador, ?float $denominador, ?float $comprometida, float $nacional): array {
		$porcentaje = self::percent($numerador, $denominador);

		return [
			'mes' => $mes,
			'numerador' => $numerador,
			'denominador' => $denominador,
			'porcentaje' => $porcentaje,
			'brecha_comprometida' => self::gap($porcentaje, $comprometida),
			'brecha_nacional' => self::gap($porcentaje, $nacional),
			'nacional' => null,
			'pares' => null,
		];
	}

	/**
	 * A route's figure at each month of the meta year (index 0 is January).
	 * - Serie A: the sum from the periodo's first month to that month, and no
	 *   further than its last. Null after $through, the establishment's
	 *   last month, and while nothing in that range was reported.
	 * - Serie P: the latest corte up to that month within the periodo; null
	 *   before the first.
	 *
	 * @param list<Punto> $points one consulta's series, grouped by mes
	 * @param int $desde YYYYMM
	 * @param int $hasta YYYYMM
	 * @param ?int $through YYYYMM
	 * @return list<?float>
	 */
	public static function monthly(array $points, string $serie, int $desde, int $hasta, int $anio, int $months, ?int $through): array {
		$byMonth = [];
		foreach ($points as $point) {
			$byMonth[(int)str_replace('-', '', $point['mes'])] = $point['valor'];
		}
		ksort($byMonth);

		$values = [];
		for ($m = 1; $m <= $months; $m++) {
			$month = $anio * 100 + $m;
			$upTo = min($month, $hasta);
			$inRange = array_filter($byMonth, static fn (int $at): bool => $at >= $desde && $at <= $upTo, ARRAY_FILTER_USE_KEY);
			if ($serie === 'P') {
				$values[] = $inRange === [] ? null : (float)end($inRange);
			} else {
				$values[] = $through === null || $month > $through || $inRange === [] ? null : (float)array_sum($inRange);
			}
		}

		return $values;
	}

	/**
	 * A route's months: its sumar terms added and its restar terms taken
	 * away. A month is null when no sumar term has a figure for it; a restar
	 * term without one takes nothing away.
	 *
	 * @param list<list<?float>> $sumar
	 * @param list<list<?float>> $restar
	 * @return list<?float>
	 */
	public static function combine(array $sumar, array $restar, int $months): array {
		$values = [];
		for ($i = 0; $i < $months; $i++) {
			$added = array_filter(array_column($sumar, $i), static fn (?float $value): bool => $value !== null);
			$values[] = $added === [] ? null : array_sum($added) - array_sum(array_filter(array_column($restar, $i), static fn (?float $value): bool => $value !== null));
		}

		return $values;
	}

	/**
	 * A meta's people from FONASA's inscritos: each group counted by
	 * Population, times its prevalence. Null when a group cuts a band.
	 *
	 * @param list<Grupo> $groups
	 * @param ?Inscritos $inscritos
	 */
	public static function people(array $groups, ?array $inscritos): ?float {
		if ($inscritos === null) {
			return null;
		}

		$valor = 0.0;
		foreach ($groups as $group) {
			$count = Population::count($inscritos, $group['desde'], $group['hasta'], $group['sexo']);
			if ($count === null) {
				return null;
			}
			$valor += $count * $group['prevalencia'] / 100;
		}

		return $valor;
	}

	public static function percent(?float $numerador, ?float $denominador): ?float {
		return $numerador === null || $denominador === null || $denominador <= 0.0 ? null : round($numerador / $denominador * 100, 2);
	}

	public static function gap(?float $porcentaje, ?float $meta): ?float {
		return $porcentaje === null || $meta === null ? null : round($porcentaje - $meta, 2);
	}

	/** How many of the meta year's months have passed: all of a past year, none of a future one. */
	public static function months(int $anio, int $currentYear, int $currentMonth): int {
		return $anio < $currentYear ? 12 : ($anio === $currentYear ? $currentMonth : 0);
	}

	/**
	 * The year GET indicadores answers when none is asked for: the newest with
	 * metas up to the current one, else the newest (next year's, loaded early).
	 *
	 * @param list<int> $years newest first
	 */
	public static function defaultYear(array $years, int $currentYear): ?int {
		foreach ($years as $year) {
			if ($year <= $currentYear) {
				return $year;
			}
		}

		return $years[0] ?? null;
	}

	/**
	 * Every REM route of each year's metas, asked for the establishment, its
	 * own last month in each serie of each year, and the months its planillas
	 * cover, in one read-only snapshot, so no meta mixes two loads.
	 *
	 * @param list<Metas> $list
	 * @param int $desde the first of DEIS's years that count (QueryCompiler::DESDE)
	 * @return array{0: array<int, list<Punto>>, 1: array<int, array<string, ?string>>, 2: array<string, array<string, string>>} the answers by spl_object_id of the route's QuerySpec; the last months by year and fuente; the planilla months (QueryExecutor::planillas); all empty without an establishment
	 */
	private function ask(array $list, ?int $estab, int $desde): array {
		if ($estab === null) {
			return [[], [], []];
		}
		$specs = [];
		foreach ($list as $metas) {
			foreach ($metas['indicadores'] as $meta) {
				foreach (GoalSeed::terms($meta) as $spec) {
					$specs[spl_object_id($spec)] = $spec;
				}
			}
		}
		$years = array_column($list, 'anio');

		return $this->executor->readOnly(function () use ($specs, $years, $estab, $desde): array {
			$answers = [];
			foreach ($specs as $id => $spec) {
				$answers[$id] = $this->executor->series($spec, $estab, $desde);
			}
			$own = [];
			foreach ($years as $anio) {
				$own[$anio] = [
					'rem-a' => $this->executor->lastReported('A', $anio, $estab, $desde),
					'rem-p' => $this->executor->lastReported('P', $anio, $estab, $desde),
				];
			}

			return [$answers, $own, $this->executor->planillas($estab)];
		});
	}

	/**
	 * @param Parte $part
	 * @param array<int, list<Punto>> $answers
	 * @return list<?float>
	 */
	private static function route(array $part, array $answers, int $anio, int $months, ?int $through): array {
		$terms = [];
		foreach (['sumar', 'restar'] as $sign) {
			$terms[$sign] = [];
			foreach ($part[$sign] as $spec) {
				$terms[$sign][] = self::monthly($answers[spl_object_id($spec)] ?? [], $part['serie'], $part['desde'], $part['hasta'], $anio, $months, $through);
			}
		}

		return self::combine($terms['sumar'], $terms['restar'], $months);
	}

	/**
	 * The months (YYYY-MM) whose local Serie P figure, by side, is an earlier
	 * corte carried forward (monthly()): some term of the ruta has a figure
	 * that month but no corte of its own in it. Serie A carries none.
	 *
	 * @param Indicador $meta
	 * @param array<int, list<Punto>> $answers
	 * @return Carried
	 */
	private static function carried(array $meta, array $answers, int $anio, int $months): array {
		$carried = ['numerador' => [], 'denominador' => []];
		foreach (['numerador', 'denominador'] as $side) {
			$part = $meta[$side];
			foreach ($part === null || $part['serie'] !== 'P' ? [] : [...$part['sumar'], ...$part['restar']] as $spec) {
				$points = $answers[spl_object_id($spec)] ?? [];
				$cut = array_column($points, 'mes');
				foreach (self::monthly($points, 'P', $part['desde'], $part['hasta'], $anio, $months, null) as $i => $value) {
					$mes = sprintf('%04d-%02d', $anio, $i + 1);
					if ($value !== null && !in_array($mes, $cut, true)) {
						$carried[$side][] = $mes;
					}
				}
			}
			$carried[$side] = array_values(array_unique($carried[$side]));
		}

		return $carried;
	}
}
