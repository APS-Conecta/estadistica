<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use Closure;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Catalog\FormStructure;
use OCA\Estadistica\Db\IngestStateMapper;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\YearWindow;

/**
 * «Consultar el REM»: the form of a year (docs/adr/0015) with our centre's
 * figures in it, the local series of docs/adr/0010. The texts are DEIS's own,
 * letter by letter; the page writes them in normal letters (src/form-text.js).
 *
 * @psalm-import-type Hoja from FormStructure
 * @psalm-type SeccionDeHoja = array{seccion: string, letra: string, titulo: string, con_cifras: bool}
 * @psalm-type Indice = array{anio: int, series: list<array{serie: string, fechas: list<string>, hojas: list<array{hoja: string, titulo: string, secciones: list<SeccionDeHoja>}>}>}
 * @psalm-import-type Term from FormStructure
 * @psalm-type FilaSumada = array{hoja: string, seccion: string, fila: int, niveles: list<string>, resta: bool, columnas: list<int>}
 * @psalm-type FilaConCifras = array{fila: int, niveles: list<string>, codigo: ?string, encabezado: bool, cerrada: bool, total: bool, sin_columna: bool, ilegibles: list<int>, suma: list<FilaSumada>, celdas: list<int>, no_suman: list<?string>, cifras: list<list<?float>>}
 * @psalm-import-type Fin from Comparison
 * @psalm-import-type Celda from Comparison
 * @psalm-import-type Grupos from ColumnGroups
 * @psalm-import-type GrupoDeEdades from ColumnGroups
 * @psalm-import-type Marcas from ColumnGroups
 * @psalm-import-type TextoDelManual from Manual
 * @psalm-type FilaEntera = array{anio: int, serie: string, hoja: string, seccion: string, fila: int, niveles: list<string>, codigo: ?string, cerrada: bool, fechas: list<array{mes: string, origen: ?string, fecha_corte: ?string}>, columnas: list<array{columna: int, niveles: list<string>, cifras: list<?float>, estados: list<string>, no_suma: ?string, no_suman: list<?string>, antes: ?Fin, despues: ?Fin}>, totales: list<int>, grupos: list<GrupoDeEdades>, otras: list<int>, otras_edades: list<int>, marcas: Marcas}
 * @psalm-type Evolucion = array{fechas: list<string>, filas: list<array{fila: int, cifras: list<?float>, antes: ?Fin, despues: ?Fin}>}
 * @psalm-type Comparacion = array{anio: int, serie: string, hoja: string, seccion: string, columna: ?int, mes: int, anios: list<array{anio: int, origen: ?string, fecha_corte: ?string}>, filas: list<array{fila: int, cifras: list<?float>, estados: list<string>, faltan: list<list<int>>, no_suman: list<?string>, cambio: ?float, antes: ?Fin}>}
 * @psalm-type Seccion = array{anio: int, serie: string, hoja: string, hoja_titulo: string, seccion: string, letra: string, titulo: string, con_manual: bool, fecha: ?string, fechas: list<array{mes: string, origen: string, fecha_corte: ?string, enlace: ?string}>, tablas: list<array{columnas: list<array{columna: int, niveles: list<string>}>, filas: list<FilaConCifras>}>}
 */
class RemForm {
	/** The last year four digits write. */
	private const LAST_YEAR = 9999;

	/** The decimals a stored figure has (DECIMAL(20,6)). */
	private const DECIMALS = 6;

	/** What a year of a row is in a comparison: its figure. */
	public const FIGURE = 'cifra';

	/** Nobody filled its cell. */
	public const BLANK = 'sin_informar';

	/** The row or the column is not the same one that year (Comparison). */
	public const NOT_COMPARABLE = 'no_comparable';

	/** DEIS closed the row in the form in use. */
	private const CLOSED = 'cerrada';

	/** That year's file does not let the app know its figure: a column without a name, or a total's formula. */
	public const UNREADABLE = 'ilegible';

	/** That year's file has no column there for the row's código, or no formula for the total. */
	public const NO_CELL = 'sin_celda';

	/** Since January, its months are not to be added (AddedMonths). */
	public const NOT_ADDED = 'no_se_suma';

	public function __construct(
		private Catalog $catalog,
		private QueryExecutor $executor,
		private IngestStateMapper $states,
		private EstablishmentConfig $establishment,
		private YearWindow $window,
		private Planillas $planillas,
	) {
	}

	/**
	 * A year's hojas and secciones, and which have a figure of ours at some
	 * date of it; without a year, the newest with a figure, else the newest
	 * with a form. With each serie, every date of its kind that has a figure of
	 * ours, whatever its year: Serie P has its cuts, and the other four share
	 * their months.
	 *
	 * @return Indice
	 * @throws RefusedException
	 */
	public function index(?int $anio): array {
		$estab = $this->estab();
		$current = $this->window->currentYear();
		$anio ??= $this->executor->readOnly(fn (): ?int => $this->executor->lastYear($estab, $current)) ?? $this->catalog->lastForm($current) ?? $current;

		[$filled, $dates] = $this->executor->readOnly(fn (): array => [
			self::canHaveForm($anio) ? $this->executor->filled($anio, $estab) : [],
			$this->executor->dates($estab),
		]);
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
			$series[] = ['serie' => $serie, 'fechas' => self::fechas($dates, $serie), 'hojas' => $hojas];
		}
		if (array_merge(...array_column($series, 'hojas')) === []) {
			throw new RefusedException(sprintf('No hay formulario del REM de %d.', $anio));
		}

		return ['anio' => $anio, 'series' => $series];
	}

	/**
	 * A sección as its form draws it, with our figures at every date of the
	 * year. With $de, $seccion is the name the form of that year gives it, and
	 * the sección is the one the form of $anio has in its place. Each date of a
	 * planilla has the link that opens it for the person asking, if they may.
	 *
	 * @return Seccion
	 * @throws RefusedException
	 */
	public function seccion(int $anio, string $serie, string $hoja, string $seccion, ?int $de = null): array {
		$estab = $this->estab();
		[$hojas, $seccion, $found] = $this->opened($anio, $serie, $hoja, $seccion, $de);

		$codigos = array_values(array_unique([...self::codigos($found), ...array_column(self::terms($found), 0)]));
		$places = self::places($hojas);
		[$meses, $planillas, $files, $figures] = $this->executor->readOnly(fn (): array => [
			$this->executor->months($serie, $anio, $estab),
			$this->executor->planillas($estab)[$serie] ?? [],
			$this->executor->planillaFiles($serie, $anio, $estab),
			$this->executor->figures($serie, $anio, $estab, $codigos),
		]);
		$meses = array_unique([...$meses, ...array_filter(array_keys($planillas), static fn (string $mes): bool => str_starts_with($mes, "$anio-"))]);
		sort($meses);

		$cells = [];
		foreach ($found['tablas'] as $tabla) {
			foreach (self::totales($tabla) as $i => $totales) {
				$fila = $tabla['filas'][$i];
				// With no código of its own, a row's figures are its total's or none.
				$cells[$fila['fila']] = $fila['codigo'] === null ? array_keys(array_filter($totales)) : array_values($fila['celdas']);
			}
		}
		$forms = fn (int $year): array => $year === $anio ? $hojas : $this->hojas($year, $serie);
		$reasons = AddedMonths::of($forms, $anio, $serie, $hoja, $seccion, $cells);

		$fecha = null;
		$tablas = [];
		foreach ($found['tablas'] as $tabla) {
			$filas = [];
			foreach (self::totales($tabla) as $i => $all) {
				$fila = $tabla['filas'][$i];
				$totales = array_filter($all);
				$celdas = $cells[$fila['fila']];
				$cifras = [];
				// DEIS's file numbers a row's columns from 1: a number it leaves out has no column to be shown in.
				$isUnnamed = self::isUnnamed($fila, []);
				foreach ($meses as $mes) {
					$row = array_filter($figures[(string)$fila['codigo']][$mes] ?? [], 'is_float');
					$cifras[] = $fila['codigo'] === null
						? array_map(static fn (array $terms): ?float => self::total($terms, $figures, $mes), array_values($totales))
						: array_map(static fn (int $n): ?float => $row[$n] ?? null, array_keys($fila['celdas']));
					$isUnnamed = $isUnnamed || self::isUnnamed($fila, $row);
					if ($row !== [] || array_filter(end($cifras), 'is_float') !== []) {
						$fecha = max($fecha ?? '', $mes);
					}
				}
				$isTotal = FormStructure::isTotal($fila);
				$filas[] = [
					'fila' => $fila['fila'],
					'niveles' => $fila['niveles'],
					'codigo' => $fila['codigo'],
					'encabezado' => !$isTotal && FormStructure::isHeading($fila),
					'cerrada' => $fila['cerrada'],
					'total' => $isTotal,
					'sin_columna' => $isUnnamed,
					'ilegibles' => array_keys(array_diff_key($all, $totales)),
					'suma' => self::added($totales, $tabla['filas'], $places),
					'celdas' => $celdas,
					'no_suman' => array_values($reasons[$fila['fila']] ?? []),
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
			'hoja_titulo' => $hojas[$hoja]['titulo'],
			'seccion' => $seccion,
			'letra' => $found['letra'],
			'titulo' => $found['titulo'],
			'con_manual' => Manual::of($forms, $anio, $serie, $hoja, $seccion) !== null,
			'fecha' => $fecha,
			'fechas' => array_map(fn (string $mes): array => ['mes' => $mes] + self::source($planillas[$mes] ?? null, $corte) + ['enlace' => isset($files[$mes]) ? $this->planillas->linkForMe($files[$mes]) : null], $meses),
			'tablas' => $tablas,
		];
	}

	/**
	 * What DEIS's manual says of a sección of the form of $anio.
	 *
	 * @return TextoDelManual
	 * @throws RefusedException
	 */
	public function manual(int $anio, string $serie, string $hoja, string $seccion): array {
		[$hojas] = $this->opened($anio, $serie, $hoja, $seccion, null);

		return Manual::of(fn (int $year): array => $year === $anio ? $hojas : $this->hojas($year, $serie), $anio, $serie, $hoja, $seccion)
			?? throw new RefusedException('El manual del DEIS no describe esa sección.');
	}

	/**
	 * One column of a sección over every date of its serie: the figure of each
	 * row with a código and of each total, null where it is blank or the row or
	 * the column is not the same as in the form of $anio (Comparison). $columna
	 * is the sheet's own number; without it, the first of each tabla. cifras is
	 * empty for a row with none at any date.
	 *
	 * @return Evolucion
	 * @throws RefusedException
	 */
	public function evolucion(int $anio, string $serie, string $hoja, string $seccion, ?int $columna = null): array {
		$estab = $this->estab();
		$hojas = $this->hojasWith($anio, $serie, $hoja);
		$cells = [];
		foreach (self::shown(self::named($hojas[$hoja], $seccion, $hoja, $anio), $columna) as $n => [$fila, $shown]) {
			if (!$fila['cerrada']) {
				$cells[$n] = [$shown];
			}
		}

		$fechas = self::fechas($this->executor->readOnly(fn (): array => $this->executor->dates($estab)), $serie);

		return ['fechas' => $fechas, 'filas' => $this->lines($estab, fn (int $year): array => $year === $anio ? $hojas : $this->hojas($year, $serie), $anio, $serie, $hoja, $seccion, $cells, $fechas)];
	}

	/**
	 * Rows of any form, each with the newest figure of its first column, its
	 * origen and that column's evolucion(). It reads the hojas that hold them,
	 * and no whole form.
	 *
	 * @param list<array{anio: int, serie: string, hoja: string, seccion: string, fila: int, codigo: ?string, columna: int}> $filas
	 * @return list<array{mes: ?string, cifra: ?float, origen: ?string, fecha_corte: ?string, fechas: list<string>, cifras: list<?float>, antes: ?Fin, despues: ?Fin}>
	 * @throws RefusedException
	 */
	public function newest(array $filas): array {
		$estab = $this->estab();
		$dates = $this->executor->readOnly(fn (): array => $this->executor->dates($estab));
		$codigos = [];
		foreach ($filas as $fila) {
			$codigos[$fila['serie']][$fila['hoja']][] = $fila['codigo'];
		}
		$forms = [];
		foreach ($codigos as $serie => $hojas) {
			foreach ($hojas as $hoja => $ofHoja) {
				$forms[$serie][$hoja] = array_map(self::trimmed(...), $this->catalog->hojasOf($serie, (string)$hoja, array_values(array_filter($ofHoja))));
			}
		}

		return array_map(function (array $fila) use ($estab, $dates, $forms): array {
			['anio' => $anio, 'serie' => $serie, 'hoja' => $hoja] = $fila;
			$fechas = self::fechas($dates, $serie);
			$line = $this->lines($estab, static fn (int $year): array => $forms[$serie][$hoja][$year] ?? [], $anio, $serie, $hoja, $fila['seccion'], [$fila['fila'] => [$fila['columna']]], $fechas)[0];
			$n = array_key_last(array_filter($line['cifras'], 'is_float'));
			$newest = $n === null
				? ['mes' => null, 'cifra' => null, 'origen' => null, 'fecha_corte' => null]
				: ['mes' => $fechas[$n], 'cifra' => $line['cifras'][$n], ...$this->executor->readOnly(fn (): array => $this->sources($serie, $estab, [$fechas[$n]], [$fechas[$n]]))[0]];

			return [...$newest, 'fechas' => $fechas, 'cifras' => $line['cifras'], 'antes' => $line['antes'], 'despues' => $line['despues']];
		}, $filas);
	}

	/**
	 * Where the page opens a hoja: in the last year up to $anio with a figure of
	 * ours, if its form has the hoja, else in $anio; at the first sección with a
	 * figure then, else the first.
	 *
	 * @return array{anio: int, serie: string, hoja: string, seccion: string}
	 * @throws RefusedException
	 */
	public function opening(int $anio, string $serie, string $hoja): array {
		$estab = $this->estab();
		$last = $this->executor->readOnly(fn (): ?int => $this->executor->lastYear($estab, $anio));
		$hojas = $last === null ? [] : $this->hojas($last, $serie);
		[$anio, $hojas] = isset($hojas[$hoja]) ? [$last, $hojas] : [$anio, $this->hojasWith($anio, $serie, $hoja)];
		$secciones = self::keyed($hojas[$hoja]);
		$filled = $this->executor->readOnly(fn (): array => $this->executor->filled($anio, $estab))[$serie] ?? [];
		$first = array_key_first(array_filter($secciones, static fn (array $seccion): bool => self::hasFigure($seccion, $filled))) ?? array_key_first($secciones);

		return ['anio' => $anio, 'serie' => $serie, 'hoja' => $hoja, 'seccion' => (string)$first];
	}

	/**
	 * evolucion() of $cells, one column a row.
	 *
	 * @param Closure(int): array<array-key, Hoja> $forms a year's hojas of the serie
	 * @param array<int, list<int>> $cells by the row's number
	 * @param list<string> $fechas
	 * @return list<array{fila: int, cifras: list<?float>, antes: ?Fin, despues: ?Fin}>
	 */
	private function lines(int $estab, Closure $forms, int $anio, string $serie, string $hoja, string $seccion, array $cells, array $fechas): array {
		$years = array_map(static fn (string $mes): int => (int)substr($mes, 0, 4), $fechas);
		$followed = Comparison::follow($forms, $anio, $hoja, $seccion, $cells, min([$anio, ...$years]), max([$anio, ...$years]));
		$read = $this->executor->readOnly(fn (): array => $this->read($serie, $estab, self::firsts($followed['anios']), $fechas));

		return array_map(static function (int $fila) use ($fechas, $read, $followed): array {
			$row = array_map(static fn (string $mes): ?float => $read[$mes][$fila][0] ?? null, $fechas);

			return [
				'fila' => $fila,
				'cifras' => array_filter($row, 'is_float') === [] ? [] : $row,
				'antes' => array_values($followed['antes'][$fila] ?? [])[0] ?? null,
				'despues' => array_values($followed['despues'][$fila] ?? [])[0] ?? null,
			];
		}, array_keys($cells));
	}

	/**
	 * One column of a sección at the same month of several years, by the rows of
	 * the form of the newest: what each year of each row is, with its figure
	 * where there is one, and the change from the first year to the last. The
	 * rows compare as in evolucion(). With $de, $seccion and $columna are the
	 * ones of the form of that year. Every figure is of one snapshot. With
	 * $desdeEnero, each year's is what its months from January to $mes add, where
	 * AddedMonths says that they may be in that year.
	 *
	 * @param non-empty-list<int> $anios
	 * @return Comparacion
	 * @throws RefusedException
	 */
	public function comparacion(array $anios, int $mes, string $serie, string $hoja, string $seccion, ?int $columna = null, ?int $de = null, bool $desdeEnero = false): array {
		$estab = $this->estab();
		$anios = array_values(array_unique($anios));
		sort($anios);
		$anio = max($anios);
		[$hojas, $seccion, $found, $own] = $this->opened($anio, $serie, $hoja, $seccion, $de);
		if ($columna !== null && $own !== null) {
			$columna = Comparison::columnIn($columna, $own, $found) ?? throw new RefusedException(sprintf('El formulario de %d no tiene esa columna.', $anio));
		}
		$rows = self::shown($found, $columna);
		$cells = array_map(static fn (array $row): array => [$row[1]], array_filter($rows, static fn (array $row): bool => !$row[0]['cerrada']));
		$forms = fn (int $year): array => $year === $anio ? $hojas : $this->hojas($year, $serie);
		$followed = Comparison::follow($forms, $anio, $hoja, $seccion, $cells, $anios[0], $anio);
		$compared = array_intersect_key($followed['anios'], array_flip($anios));
		$reasons = $desdeEnero ? AddedMonths::ofYears($forms, $anio, $serie, $hoja, $seccion, $cells, $compared) : [];

		$fechas = array_map(static fn (int $year): string => sprintf('%04d-%02d', $year, $mes), $anios);
		[$meses, $sources, $read] = $this->executor->readOnly(function () use ($serie, $estab, $anios, $mes, $fechas, $compared, $desdeEnero): array {
			$dates = $this->executor->dates($estab);
			self::assertDates($fechas, self::fechas($dates, $serie), $serie);

			$meses = array_map(static fn (int $year): array => array_map(static fn (int $month): string => sprintf('%04d-%02d', $year, $month), range($desdeEnero ? 1 : $mes, $mes)), $anios);

			return [
				$meses,
				array_map(fn (array $ofYear): array => self::joined($this->sources($serie, $estab, $dates[$serie] ?? [], $ofYear)), $meses),
				$this->read($serie, $estab, self::firsts($compared), array_merge(...$meses)),
			];
		});

		return [
			'anio' => $anio,
			'serie' => $serie,
			'hoja' => $hoja,
			'seccion' => $seccion,
			'columna' => $columna,
			'mes' => $mes,
			'anios' => array_map(static fn (int $year, array $source): array => ['anio' => $year] + $source, $anios, $sources),
			'filas' => array_map(static function (int $n, array $row) use ($anios, $meses, $read, $reasons, $followed): array {
				$noSuman = array_map(static fn (int $year): ?string => $reasons[$year][$n][$row[1]] ?? null, $anios);
				$years = array_map(static fn (array $ofYear, ?string $reason): array => $row[0]['cerrada']
					? [null, self::CLOSED, []]
					: self::since(array_map(static fn (string $fecha): array => $read[$fecha][$n] ?? [null, self::NOT_COMPARABLE], $ofYear), $reason), $meses, $noSuman);
				$cifras = array_column($years, 0);

				return [
					'fila' => $n,
					'cifras' => $cifras,
					'estados' => array_column($years, 1),
					'faltan' => array_column($years, 2),
					'no_suman' => $noSuman,
					'cambio' => self::change($cifras),
					'antes' => array_values($followed['antes'][$n] ?? [])[0] ?? null,
				];
			}, array_keys($rows), $rows),
		];
	}

	/**
	 * @param list<string> $asked
	 * @param list<string> $fechas the dates of $serie
	 * @throws RefusedException one of $asked is none of them
	 */
	public static function assertDates(array $asked, array $fechas, string $serie): void {
		foreach (array_diff($asked, $fechas) as $mes) {
			throw new RefusedException(sprintf('El centro no tiene cifras de la Serie %s en el mes %d de %d.', $serie, ...array_reverse(array_map(intval(...), explode('-', $mes)))));
		}
	}

	/**
	 * The last figure less the first; null when either is none, and with one alone.
	 *
	 * @param non-empty-list<?float> $cifras
	 */
	public static function change(array $cifras): ?float {
		[$first, $last] = [$cifras[0], end($cifras)];

		return count($cifras) > 1 && $first !== null && $last !== null ? round($last - $first, self::DECIMALS) : null;
	}

	/**
	 * One row as the form of $anio draws it, in each of its columns at every
	 * date of the serie, and what those columns are (ColumnGroups). Each date is
	 * what read() says, and no_comparable where the row or the column is not the
	 * same; antes and despues are as in evolucion(), by column. $fila is the
	 * row's código or, when it has none, its number. With $de, that number and
	 * $seccion are the ones of the form of that year. otras_edades are the years
	 * whose form has the same row with an age this one has not, by the days it
	 * goes from and up to and not by its text, up to the first where none of its
	 * columns compares. marcas are marks() of $marcar.
	 *
	 * @return FilaEntera
	 * @throws RefusedException
	 */
	public function fila(int $anio, string $serie, string $hoja, string $seccion, string $fila, ?int $de = null, string $marcar = ''): array {
		$estab = $this->estab();
		[$hojas, $name, $found, $own] = $this->opened($anio, $serie, $hoja, $seccion, $de);
		$forms = fn (int $year): array => $year === $anio ? $hojas : $this->hojas($year, $serie);
		$row = self::row($found, static fn (array $one): bool => $one['codigo'] === $fila)
			?? self::row($own ?? $found, static fn (array $one): bool => $one['codigo'] === null && (string)$one['fila'] === $fila);
		if ($own !== null && $row !== null && $row['fila']['codigo'] === null) {
			$n = $row['fila']['fila'];
			$there = Comparison::follow($forms, (int)$de, $hoja, $seccion, [$n => self::columnasOf($row)], min($anio, (int)$de), max($anio, (int)$de))['anios'][$anio][$n] ?? [];
			$row = array_values($there)[0] ?? null;
		}
		if ($row === null) {
			throw new RefusedException(sprintf('Esa fila no está en la sección del formulario de %d.', $anio));
		}
		['fila' => $form, 'tabla' => $tabla] = $row;
		$n = $form['fila'];
		$columnas = self::columnasOf($row);

		$dates = $this->executor->readOnly(fn (): array => $this->executor->dates($estab));
		$fechas = self::fechas($dates, $serie);
		$dated = array_map(static fn (string $mes): int => (int)substr($mes, 0, 4), $fechas);
		$years = [$anio, ...$dated];
		$followed = Comparison::follow($forms, $anio, $hoja, $name, [$n => $columnas], min($years), max($years));
		[$sources, $read] = $this->executor->readOnly(fn (): array => [
			$this->sources($serie, $estab, $dates[$serie] ?? [], $fechas),
			$this->read($serie, $estab, array_map(static fn (array $rows): array => $rows[$n] ?? [], $followed['anios']), $fechas),
		]);
		$reasons = AddedMonths::ofYears($forms, $anio, $serie, $hoja, $name, [$n => $columnas], array_intersect_key($followed['anios'], array_flip($years)));
		$headings = self::headingsOf($row);
		$others = array_keys(array_filter($followed['filas'], static fn (array $rows): bool => ColumnGroups::hasOtherAges(self::headingsOf($rows[$n]), $headings)));
		sort($others);

		return [
			'anio' => $anio,
			'serie' => $serie,
			'hoja' => $hoja,
			'seccion' => $name,
			'fila' => $n,
			'niveles' => $form['niveles'],
			'codigo' => $form['codigo'],
			'cerrada' => $form['cerrada'],
			'fechas' => array_map(static fn (string $mes, array $source): array => ['mes' => $mes] + $source, $fechas, $sources),
			'columnas' => array_map(static function (int $columna) use ($tabla, $anio, $fechas, $dated, $read, $reasons, $followed, $n): array {
				$cells = array_map(static fn (string $mes): array => $read[$mes][$columna] ?? [null, self::NOT_COMPARABLE], $fechas);

				return [
					'columna' => $columna,
					'niveles' => $tabla['columnas'][$columna],
					'cifras' => array_column($cells, 0),
					'estados' => array_column($cells, 1),
					'no_suma' => $reasons[$anio][$n][$columna],
					'no_suman' => array_map(static fn (int $year): ?string => $reasons[$year][$n][$columna] ?? null, $dated),
					'antes' => $followed['antes'][$n][$columna] ?? null,
					'despues' => $followed['despues'][$n][$columna] ?? null,
				];
			}, $columnas),
		] + ColumnGroups::of($headings) + ['otras_edades' => $others, 'marcas' => self::marks($marcar, $headings, implode(' ', [...$form['niveles'], $found['titulo']]), static fn (int $columna): ?int => $own === null ? $columna : Comparison::columnIn($columna, $own, $found))];
	}

	/**
	 * ColumnGroups::marks() of what $marcar asks, separated by commas: an age,
	 * hombres or mujeres, or the columns of one thing by their number, separated
	 * by dots. A thing with no column in this form is in faltan too.
	 *
	 * @param array<int, list<string>> $headings
	 * @param Closure(int): ?int $here the column of this form that is one of the form that names the row
	 * @return Marcas
	 * @throws RefusedException
	 */
	private static function marks(string $marcar, array $headings, string $own, Closure $here): array {
		$edades = [];
		$sexo = null;
		$otras = [];
		$faltan = [];
		foreach ($marcar === '' ? [] : explode(',', $marcar) as $one) {
			if (in_array($one, ['hombres', 'mujeres'], true)) {
				$sexo = $one;
			} elseif (preg_match('/^\d{1,9}(\.\d{1,9})*$/', $one) === 1) {
				$columnas = array_values(array_intersect(array_map(static fn (string $n): ?int => $here((int)$n), explode('.', $one)), array_keys($headings)));
				if ($columnas === []) {
					$faltan[] = $one;
				} else {
					$otras[] = $columnas;
				}
			} elseif (ColumnGroups::isAge($one)) {
				$edades[] = $one;
			} else {
				throw new RefusedException('La app no entiende qué marcar en esa fila.');
			}
		}
		$marks = ColumnGroups::marks($headings, $edades, $sexo, $otras, $own);

		return array_replace($marks, ['faltan' => [...$marks['faltan'], ...$faltan]]);
	}

	/**
	 * The row of a sección that $isIt, with its table; not a heading.
	 *
	 * @param array{tablas: list<array>, ...} $seccion
	 * @param callable(array): bool $isIt
	 * @return ?array{fila: array, tabla: array}
	 */
	private static function row(array $seccion, callable $isIt): ?array {
		foreach ($seccion['tablas'] as $tabla) {
			foreach ($tabla['filas'] as $fila) {
				if ($isIt($fila) && ($fila['codigo'] !== null || $fila['cerrada'] || FormStructure::isTotal($fila))) {
					return ['fila' => $fila, 'tabla' => $tabla];
				}
			}
		}

		return null;
	}

	/**
	 * The columns of its table where a row may have a figure, in the form's
	 * order: a closed one has none.
	 *
	 * @param array{fila: array, tabla: array, ...} $row
	 * @return list<int>
	 */
	public static function columnasOf(array $row): array {
		['fila' => $fila, 'tabla' => $tabla] = $row;
		$celdas = match (true) {
			$fila['cerrada'] => [],
			$fila['codigo'] === null => array_keys($fila['totales']),
			default => $fila['celdas'],
		};

		return array_values(array_intersect(array_keys($tabla['columnas']), $celdas));
	}

	/**
	 * @param array{fila: array, tabla: array, ...} $row
	 * @return array<int, list<string>> the headings of columnasOf(), by column
	 */
	private static function headingsOf(array $row): array {
		return array_intersect_key($row['tabla']['columnas'], array_flip(self::columnasOf($row)));
	}

	/**
	 * The hojas of $anio, and $seccion of $hoja in them by its name there. With
	 * $de, $seccion is the name the form of that year gives it, and that year's
	 * own comes last; null when it is the same form.
	 *
	 * @return array{array<array-key, Hoja>, string, array{letra: string, titulo: string, fila: int, tablas: list<array>}, ?array{letra: string, titulo: string, fila: int, tablas: list<array>}}
	 * @throws RefusedException
	 */
	private function opened(int $anio, string $serie, string $hoja, string $seccion, ?int $de): array {
		$hojas = $this->hojasWith($anio, $serie, $hoja);
		$own = null;
		if ($de !== null && $de !== $anio) {
			$own = self::named($this->hojasWith($de, $serie, $hoja)[$hoja], $seccion, $hoja, $de);
			$seccion = self::counterpart($own, $hojas[$hoja]);
		}

		return [$hojas, $seccion, self::named($hojas[$hoja], $seccion, $hoja, $anio), $own];
	}

	/**
	 * The rows of a sección's tablas that have $columna: each one with a código,
	 * each total and each closed one, with its column. Without $columna, the
	 * first of each tabla.
	 *
	 * @param array{tablas: list<array>, ...} $seccion
	 * @return array<int, array{array, int}> by the row's number
	 * @throws RefusedException no tabla has $columna
	 */
	private static function shown(array $seccion, ?int $columna): array {
		$rows = [];
		foreach ($seccion['tablas'] as $tabla) {
			$shown = $columna ?? array_key_first($tabla['columnas']);
			foreach (isset($tabla['columnas'][$shown]) ? $tabla['filas'] : [] as $fila) {
				if ($fila['codigo'] !== null || $fila['cerrada'] || FormStructure::isTotal($fila)) {
					$rows[$fila['fila']] = [$fila, $shown];
				}
			}
		}
		if ($columna !== null && $rows === []) {
			throw new RefusedException('Esa sección no tiene esa columna.');
		}

		return $rows;
	}

	/**
	 * Comparison::follow()'s cells by year and row, when it followed one column
	 * of each row.
	 *
	 * @param array<int, array<int, array<int, Celda>>> $anios
	 * @return array<int, array<int, Celda>>
	 */
	private static function firsts(array $anios): array {
		return array_map(static fn (array $rows): array => array_map(static fn (array $columnas): array => array_values($columnas)[0], $rows), $anios);
	}

	/**
	 * Where the figures of each date come from; null in a date with none of the
	 * serie. It runs only inside readOnly().
	 *
	 * @param list<string> $dates those of the serie with a figure: QueryExecutor::dates()
	 * @param list<string> $fechas
	 * @return list<array{origen: ?string, fecha_corte: ?string}>
	 */
	private function sources(string $serie, int $estab, array $dates, array $fechas): array {
		$planillas = $this->executor->planillas($estab)[$serie] ?? [];
		$cortes = [];
		foreach (array_unique(array_map(static fn (string $mes): int => (int)substr($mes, 0, 4), $fechas)) as $year) {
			$cortes[$year] = $this->states->findOrNew($year, $serie)->getFechaCorte();
		}

		return array_map(static fn (string $mes): array => isset($planillas[$mes]) || in_array($mes, $dates, true)
			? self::source($planillas[$mes] ?? null, $cortes[(int)substr($mes, 0, 4)])
			: ['origen' => null, 'fecha_corte' => null], $fechas);
	}

	/**
	 * What each cell has at the dates of its year: its figure, and what it is.
	 * It runs only inside readOnly().
	 *
	 * @param array<int, array<int, Celda>> $anios by year and any key of its own
	 * @param list<string> $fechas
	 * @return array<string, array<int, array{?float, string}>> by date and that key
	 */
	private function read(string $serie, int $estab, array $anios, array $fechas): array {
		$read = [];
		foreach ($anios as $year => $cells) {
			$ofYear = array_filter($fechas, static fn (string $mes): bool => str_starts_with($mes, "$year-"));
			if ($ofYear === []) {
				continue;
			}
			$terms = array_map(static fn (array $cell): array => self::termsOf(...$cell), $cells);
			$codigos = array_filter([...array_column(array_merge(...$terms), 0), ...array_column(array_column($cells, 'fila'), 'codigo')]);
			$figures = $this->executor->figures($serie, $year, $estab, array_values(array_unique($codigos)));
			foreach ($ofYear as $mes) {
				foreach ($cells as $n => $cell) {
					$figure = self::total($terms[$n], $figures, $mes);
					$row = array_filter($figures[(string)$cell['fila']['codigo']][$mes] ?? [], 'is_float');
					$read[$mes][$n] = [$figure, $figure === null ? self::blank($cell, $terms[$n], $row) : self::FIGURE];
				}
			}
		}

		return $read;
	}

	/**
	 * Why a cell has no figure.
	 *
	 * @param Celda $cell
	 * @param list<Term> $terms termsOf() it
	 * @param array<int, float> $row the figures of its código at that date
	 */
	private static function blank(array $cell, array $terms, array $row): string {
		['fila' => $fila, 'columna' => $columna] = $cell;

		return match (true) {
			$terms !== [] => self::BLANK,
			$fila['codigo'] !== null => self::isUnnamed($fila, $row) ? self::UNREADABLE : self::NO_CELL,
			default => $fila['totales'] === [] || isset($fila['totales'][$columna]) ? self::UNREADABLE : self::NO_CELL,
		};
	}

	/**
	 * What the months of one cell, from January on, add: the figures there are.
	 * With one month, that one's.
	 *
	 * @param non-empty-list<array{?float, string}> $months what read() says of each, in their order
	 * @param ?string $reason why they are not added (AddedMonths)
	 * @return array{?float, string, list<int>} its figure, what it is and the months, from 1, that left it without theirs
	 */
	public static function since(array $months, ?string $reason): array {
		$last = end($months);
		$figures = array_filter(array_column($months, 0), 'is_float');

		return match (true) {
			$reason !== null && in_array($last[1], [self::FIGURE, self::BLANK], true) => [null, self::NOT_ADDED, []],
			$figures === [] => [...$last, []],
			default => [round(array_sum($figures), self::DECIMALS), self::FIGURE, array_map(static fn (int $i): int => $i + 1, array_keys(array_diff_key($months, $figures)))],
		};
	}

	/**
	 * Where a sum's figures come from: every origen of its months, and the
	 * newest's fecha de corte.
	 *
	 * @param list<array{origen: ?string, fecha_corte: ?string}> $sources one per month
	 * @return array{origen: ?string, fecha_corte: ?string}
	 */
	public static function joined(array $sources): array {
		$known = array_filter($sources, static fn (array $source): bool => $source['origen'] !== null);

		return $known === [] ? $sources[0] : ['origen' => implode(' y ', array_unique(array_column($known, 'origen'))), 'fecha_corte' => end($known)['fecha_corte']];
	}

	/**
	 * Where the figures of a month come from.
	 *
	 * @param ?string $saved the day its planilla was saved; null when DEIS's are the ones read
	 * @param ?string $corte DEIS's fecha de corte of the year
	 * @return array{origen: string, fecha_corte: ?string}
	 */
	private static function source(?string $saved, ?string $corte): array {
		return $saved === null
			? ['origen' => Sources::ORIGIN_DEIS, 'fecha_corte' => $corte]
			: ['origen' => Sources::ORIGIN_PLANILLA, 'fecha_corte' => $saved];
	}

	/**
	 * What the figure of a cell adds: a código's, its own alone.
	 *
	 * @param array{fila: int, codigo: ?string, celdas: array<int, int>, ...} $fila
	 * @param array{filas: list<array>, ...} $tabla
	 * @return list<Term>
	 */
	public static function termsOf(array $fila, array $tabla, int $columna): array {
		if ($fila['codigo'] === null) {
			return self::totales($tabla)[array_search($fila, $tabla['filas'], true)][$columna] ?? [];
		}
		$n = array_search($columna, $fila['celdas'], true);

		return $n === false ? [] : [[$fila['codigo'], $n, 1]];
	}

	/**
	 * The dates a person moves through in a serie: Serie P has its cuts, and
	 * the other four share the months of any of them.
	 *
	 * @param array<string, list<string>> $dates QueryExecutor::dates()
	 * @return list<string>
	 */
	private static function fechas(array $dates, string $serie): array {
		if ($serie === 'P') {
			return $dates['P'] ?? [];
		}
		$months = array_values(array_unique(array_merge(...array_values(array_diff_key($dates, ['P' => 0])))));
		sort($months);

		return $months;
	}

	/** @throws RefusedException this install has no establishment */
	private function estab(): int {
		$establishment = $this->establishment->get();
		if (!$establishment->isConfigured()) {
			throw new RefusedException('Esta instalación todavía no tiene su establecimiento configurado: sin su código DEIS no hay cifras REM propias.');
		}

		return (int)$establishment->deisCode;
	}

	/** @return array<array-key, Hoja> by name, without the space A30 of 2020 ends with; none for a year the tables cannot hold */
	public function hojas(int $anio, string $serie): array {
		return self::trimmed(self::canHaveForm($anio) ? $this->catalog->hojas($anio, $serie) : []);
	}

	/**
	 * @param array<array-key, Hoja> $hojas
	 * @return array<array-key, Hoja> by name, without the space A30 of 2020 ends with
	 */
	private static function trimmed(array $hojas): array {
		return array_combine(array_map(static fn (int|string $hoja): string => trim((string)$hoja), array_keys($hojas)), $hojas);
	}

	/**
	 * @return array<array-key, Hoja> the year's hojas, $hoja among them
	 * @throws RefusedException there is no such serie, the year has no form of it, or its form no such hoja
	 */
	private function hojasWith(int $anio, string $serie, string $hoja): array {
		if (!in_array($serie, Sources::REM, true)) {
			throw new RefusedException('Esa serie no existe: elige A, BM, BS, D o P.');
		}
		$hojas = $this->hojas($anio, $serie);
		if ($hojas === []) {
			throw new RefusedException(sprintf('No hay formulario de la Serie %s de %d.', $serie, $anio));
		}

		return isset($hojas[$hoja]) ? $hojas : throw new RefusedException(sprintf('La Serie %s de %d no tiene esa hoja.', $serie, $anio));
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
	public static function keyed(array $hoja): array {
		$times = array_count_values(array_column($hoja['secciones'], 'letra'));
		$keyed = [];
		foreach ($hoja['secciones'] as $seccion) {
			$letra = $seccion['letra'];
			$keyed[$letra === '' || $times[$letra] > 1 ? $seccion['fila'] : $letra] = $seccion;
		}

		return $keyed;
	}

	/**
	 * @param Hoja $form
	 * @return array{letra: string, titulo: string, fila: int, tablas: list<array>}
	 * @throws RefusedException the form has no sección of that name
	 */
	private static function named(array $form, string $seccion, string $hoja, int $anio): array {
		return self::keyed($form)[$seccion] ?? throw new RefusedException(sprintf('La hoja %s de %d no tiene esa sección.', $hoja, $anio));
	}

	/**
	 * The name of the sección of $form, the same hoja in another year, that is
	 * $seccion: the one with most of its códigos; with a tie, the one with its
	 * letter, then the first. '' when none has any.
	 *
	 * @param array{letra: string, tablas: list<array>, ...} $seccion
	 * @param Hoja $form
	 */
	public static function counterpart(array $seccion, array $form): string {
		$codigos = self::codigos($seccion);
		$name = '';
		$best = [0, false];
		foreach (self::keyed($form) as $key => $other) {
			$shared = [count(array_intersect($codigos, self::codigos($other))), $other['letra'] === $seccion['letra']];
			if ($shared[0] > 0 && $shared > $best) {
				[$name, $best] = [(string)$key, $shared];
			}
		}

		return $name;
	}

	/**
	 * @param array{tablas: list<array>, ...} $seccion
	 * @return list<string>
	 */
	private static function codigos(array $seccion): array {
		return array_values(array_filter(array_column(array_merge(...array_column($seccion['tablas'], 'filas')), 'codigo')));
	}

	/**
	 * @param list<array> $filas
	 * @return array<array-key, array<int, int>> código → its celdas
	 */
	private static function celdas(array $filas): array {
		return array_column(array_filter($filas, static fn (array $fila): bool => $fila['codigo'] !== null), 'celdas', 'codigo');
	}

	/**
	 * Whether DEIS's file leaves a row's código without some column of its own.
	 *
	 * @param array<int, int> $celdas number of «COLnn» → sheet column
	 */
	private static function skipsANumber(array $celdas): bool {
		return $celdas === [] || max(array_keys($celdas)) > count($celdas);
	}

	/**
	 * Whether a row with a código may have a figure, or has one in $row, in a
	 * column DEIS's file does not name.
	 *
	 * @param array{codigo: ?string, celdas: array<int, int>, ...} $fila
	 * @param array<int, float> $row number of «COLnn» → figure
	 */
	private static function isUnnamed(array $fila, array $row): bool {
		return $fila['codigo'] !== null && (self::skipsANumber($fila['celdas']) || array_diff_key($row, $fila['celdas']) !== []);
	}

	/**
	 * Each fila's totales, by its place in the tabla: with no terms in a column
	 * where a row the total adds elsewhere has no cell and may have the figure
	 * DEIS's file does not name.
	 *
	 * @param array{filas: list<array>, ...} $tabla
	 * @return list<array<int, list<Term>>>
	 */
	private static function totales(array $tabla): array {
		$unnamed = array_filter(self::celdas($tabla['filas']), self::skipsANumber(...));

		return array_map(static function (array $fila) use ($unnamed): array {
			$added = array_intersect_key($unnamed, array_column(array_merge(...$fila['totales']), 0, 0));
			$totales = [];
			foreach ($fila['totales'] as $columna => $terms) {
				$isLeftOut = array_filter($added, static fn (array $celdas): bool => !in_array($columna, $celdas, true)) !== [];
				$totales[$columna] = $isLeftOut ? [] : $terms;
			}

			return $totales;
		}, $tabla['filas']);
	}

	/**
	 * What every total of the sección adds and subtracts.
	 *
	 * @param array{tablas: list<array>, ...} $seccion
	 * @return list<Term>
	 */
	private static function terms(array $seccion): array {
		return array_merge(...array_merge(...array_merge(...array_map(self::totales(...), $seccion['tablas']))));
	}

	/**
	 * A total's figure at $mes: its cells' added and subtracted, or null when
	 * nobody filled any of them.
	 *
	 * @param list<Term> $terms
	 * @param array<array-key, array<string, array<int, ?float>>> $figures QueryExecutor::figures()
	 */
	private static function total(array $terms, array $figures, string $mes): ?float {
		$values = [];
		foreach ($terms as [$codigo, $n, $times]) {
			$value = $figures[$codigo][$mes][$n] ?? null;
			if ($value !== null) {
				$values[] = $times * $value;
			}
		}

		return $values === [] ? null : round(array_sum($values), self::DECIMALS);
	}

	/**
	 * The rows a total adds, and with resta the ones it takes away, in the
	 * form's order, each with the columns where it does; none when in every
	 * column it adds each row of its table with a cell there, and no other.
	 *
	 * @param array<int, list<Term>> $totales
	 * @param list<array{codigo: ?string, celdas: array<int, int>, ...}> $filas its table's
	 * @param array<array-key, array{hoja: string, seccion: string, fila: int, niveles: list<string>}> $places
	 * @return list<FilaSumada>
	 */
	private static function added(array $totales, array $filas, array $places): array {
		$table = self::celdas($filas);
		$columnas = [];
		$isWhole = true;
		foreach ($totales as $columna => $terms) {
			foreach ($terms as [$codigo, , $times]) {
				$columnas[$codigo][$times < 0][$columna] = $columna;
				$isWhole = $isWhole && $times > 0 && isset($table[$codigo]);
			}
			$here = array_filter($table, static fn (array $celdas): bool => in_array($columna, $celdas, true));
			$isWhole = $isWhole && array_diff_key($here, array_column($terms, 0, 0)) === [];
		}
		if ($isWhole) {
			return [];
		}
		$rows = [];
		foreach (array_intersect_key($places, $columnas) as $codigo => $place) {
			foreach ($columnas[$codigo] as $isTaken => $in) {
				$rows[] = $place + ['resta' => (bool)$isTaken, 'columnas' => array_values($in)];
			}
		}

		return $rows;
	}

	/**
	 * Where the form writes each código, in its order.
	 *
	 * @param array<array-key, Hoja> $hojas
	 * @return array<array-key, array{hoja: string, seccion: string, fila: int, niveles: list<string>}>
	 */
	private static function places(array $hojas): array {
		$places = [];
		foreach ($hojas as $hoja => $form) {
			foreach (self::keyed($form) as $key => $seccion) {
				foreach (array_merge(...array_column($seccion['tablas'], 'filas')) as $fila) {
					if ($fila['codigo'] !== null) {
						$places[$fila['codigo']] = ['hoja' => (string)$hoja, 'seccion' => (string)$key, 'fila' => $fila['fila'], 'niveles' => $fila['niveles']];
					}
				}
			}
		}

		return $places;
	}

	/**
	 * Whether a row of the sección has a figure: one whose column DEIS's file
	 * does not name, or a total's, included.
	 *
	 * @param array{tablas: list<array>, ...} $seccion
	 * @param array<array-key, list<int>> $filled código → the numbers of «COLnn» with one
	 */
	private static function hasFigure(array $seccion, array $filled): bool {
		return array_filter(self::codigos($seccion), static fn (string $codigo): bool => ($filled[$codigo] ?? []) !== []) !== []
			|| array_filter(self::terms($seccion), static fn (array $term): bool => in_array($term[1], $filled[$term[0]] ?? [], true)) !== [];
	}
}
