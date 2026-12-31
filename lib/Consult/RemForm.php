<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Catalog\FormStructure;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\YearWindow;

/**
 * «Consultar el REM»: the form of a year (docs/adr/0015) with our centre's
 * figures in it, the local series of docs/adr/0010. The texts are DEIS's own,
 * letter by letter; the page writes them in normal letters (src/form-text.js).
 *
 * @psalm-import-type Hoja from FormStructure
 * @psalm-type SeccionDeHoja = array{seccion: string, letra: string, titulo: string, con_cifras: bool}
 * @psalm-type Indice = array{anio: int, series: list<array{serie: string, hojas: list<array{hoja: string, titulo: string, secciones: list<SeccionDeHoja>}>}>}
 * @psalm-type FilaConCifras = array{fila: int, niveles: list<string>, codigo: ?string, encabezado: bool, cerrada: bool, celdas: list<int>, cifras: list<list<?float>>}
 * @psalm-type Seccion = array{anio: int, serie: string, hoja: string, hoja_titulo: string, seccion: string, letra: string, titulo: string, fecha: ?string, fechas: list<array{mes: string, origen: string, fecha_corte: ?string}>, tablas: list<array{columnas: list<array{columna: int, niveles: list<string>}>, filas: list<FilaConCifras>}>}
 */
class RemForm {
	/** The last year four digits write. */
	private const LAST_YEAR = 9999;

	public function __construct(
		private Catalog $catalog,
		private QueryExecutor $executor,
		private IngestStateMapper $states,
		private EstablishmentConfig $establishment,
		private YearWindow $window,
	) {
	}

	/**
	 * A year's hojas and secciones, and which have a figure of ours at some
	 * date of it; without a year, the newest with a figure, else the newest
	 * with a form.
	 *
	 * @return Indice
	 * @throws RefusedException
	 */
	public function index(?int $anio): array {
		$estab = $this->estab();
		$current = $this->window->currentYear();
		$anio ??= $this->executor->readOnly(fn (): ?int => $this->executor->lastYear($estab, $current)) ?? $this->catalog->lastForm($current) ?? $current;

		$filled = self::canHaveForm($anio) ? $this->executor->readOnly(fn (): array => $this->executor->filled($anio, $estab)) : [];
		$series = [];
		foreach (Sources::REM as $serie) {
			$hojas = [];
			foreach ($this->hojas($anio, $serie) as $hoja => $form) {
				$secciones = [];
				foreach (self::keyed($form) as $key => $seccion) {
					$secciones[] = ['seccion' => (string)$key, 'letra' => $seccion['letra'], 'titulo' => $seccion['titulo'], 'con_cifras' => self::hasFigure($seccion, $filled[$serie] ?? [])];
				}
				$hojas[] = ['hoja' => (string)$hoja, 'titulo' => $form['titulo'], 'secciones' => $secciones];
			}
			$series[] = ['serie' => $serie, 'hojas' => $hojas];
		}
		if (array_merge(...array_column($series, 'hojas')) === []) {
			throw new RefusedException(sprintf('No hay formulario del REM de %d.', $anio));
		}

		return ['anio' => $anio, 'series' => $series];
	}

	/**
	 * A sección as its form draws it, with our figures at every date of the
	 * year.
	 *
	 * @return Seccion
	 * @throws RefusedException
	 */
	public function seccion(int $anio, string $serie, string $hoja, string $seccion): array {
		$estab = $this->estab();
		if (!in_array($serie, Sources::REM, true)) {
			throw new RefusedException('Esa serie no existe: elige A, BM, BS, D o P.');
		}
		$hojas = $this->hojas($anio, $serie);
		if ($hojas === []) {
			throw new RefusedException(sprintf('No hay formulario de la Serie %s de %d.', $serie, $anio));
		}
		$form = $hojas[$hoja] ?? throw new RefusedException(sprintf('La Serie %s de %d no tiene esa hoja.', $serie, $anio));
		$found = self::keyed($form)[$seccion] ?? throw new RefusedException(sprintf('La hoja %s de %d no tiene esa sección.', $hoja, $anio));

		$codigos = array_values(array_filter(array_column(array_merge(...array_column($found['tablas'], 'filas')), 'codigo')));
		[$meses, $planillas, $figures] = $this->executor->readOnly(fn (): array => [
			$this->executor->months($serie, $anio, $estab),
			$this->executor->planillas($estab)[$serie] ?? [],
			$this->executor->figures($serie, $anio, $estab, $codigos),
		]);
		$meses = array_unique([...$meses, ...array_filter(array_keys($planillas), static fn (string $mes): bool => str_starts_with($mes, "$anio-"))]);
		sort($meses);

		$fecha = null;
		$tablas = [];
		foreach ($found['tablas'] as $tabla) {
			$filas = [];
			foreach ($tabla['filas'] as $fila) {
				// With no código of its own, no figure is this row's.
				$celdas = $fila['codigo'] === null ? [] : $fila['celdas'];
				$cifras = [];
				foreach ($meses as $mes) {
					$row = $figures[(string)$fila['codigo']][$mes] ?? [];
					$cifras[] = array_map(static fn (int $n): ?float => $row[$n] ?? null, array_keys($celdas));
					if (array_filter(end($cifras), 'is_float') !== []) {
						$fecha = max($fecha ?? '', $mes);
					}
				}
				$filas[] = [
					'fila' => $fila['fila'],
					'niveles' => $fila['niveles'],
					'codigo' => $fila['codigo'],
					'encabezado' => $fila['codigo'] === null && !$fila['cerrada'] && $fila['celdas'] === [] && $fila['totales'] === [],
					'cerrada' => $fila['cerrada'],
					'celdas' => array_values($celdas),
					'cifras' => $cifras,
				];
			}
			$columnas = array_map(static fn (int $columna, array $niveles): array => ['columna' => $columna, 'niveles' => $niveles], array_keys($tabla['columnas']), $tabla['columnas']);
			$tablas[] = ['columnas' => $columnas, 'filas' => $filas];
		}

		$corte = $this->states->findOrNew($anio, $serie)->getFechaCorte();

		return [
			'anio' => $anio,
			'serie' => $serie,
			'hoja' => $hoja,
			'hoja_titulo' => $form['titulo'],
			'seccion' => $seccion,
			'letra' => $found['letra'],
			'titulo' => $found['titulo'],
			'fecha' => $fecha,
			'fechas' => array_map(static fn (string $mes): array => isset($planillas[$mes])
				? ['mes' => $mes, 'origen' => Sources::ORIGIN_PLANILLA, 'fecha_corte' => $planillas[$mes]]
				: ['mes' => $mes, 'origen' => Sources::ORIGIN_DEIS, 'fecha_corte' => $corte], $meses),
			'tablas' => $tablas,
		];
	}

	/** @throws RefusedException this install has no establishment */
	private function estab(): int {
		$establishment = $this->establishment->get();
		if (!$establishment->isConfigured()) {
			throw new RefusedException('Esta instalación todavía no tiene su establecimiento configurado: sin su código DEIS no hay cifras REM propias.');
		}

		return (int)$establishment->deisCode;
	}

	/** @return array<string, Hoja> none for a year the tables cannot hold */
	private function hojas(int $anio, string $serie): array {
		return self::canHaveForm($anio) ? $this->catalog->hojas($anio, $serie) : [];
	}

	private static function canHaveForm(int $anio): bool {
		return $anio >= YearWindow::EARLIEST && $anio <= self::LAST_YEAR;
	}

	/**
	 * A hoja's secciones by the name an address gives them: the letter, or the
	 * row where the sección starts when the form writes no letter or repeats it.
	 *
	 * @param Hoja $hoja
	 * @return array<array-key, array{letra: string, titulo: string, fila: int, tablas: list<array>}>
	 */
	private static function keyed(array $hoja): array {
		$times = array_count_values(array_column($hoja['secciones'], 'letra'));
		$keyed = [];
		foreach ($hoja['secciones'] as $seccion) {
			$letra = $seccion['letra'];
			$keyed[$letra === '' || $times[$letra] > 1 ? $seccion['fila'] : $letra] = $seccion;
		}

		return $keyed;
	}

	/**
	 * Whether a cell the sección shows has a figure.
	 *
	 * @param array{tablas: list<array>, ...} $seccion
	 * @param array<array-key, list<int>> $filled código → the numbers of «COLnn» with one
	 */
	private static function hasFigure(array $seccion, array $filled): bool {
		foreach (array_merge(...array_column($seccion['tablas'], 'filas')) as $fila) {
			if (array_intersect(array_keys($fila['celdas']), $filled[(string)$fila['codigo']] ?? []) !== []) {
				return true;
			}
		}

		return false;
	}
}
