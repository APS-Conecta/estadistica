<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use APS\Common\XlsxWriter;
use Closure;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Register\Register;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Sources;
use OCP\ITempManager;

/**
 * What «Consultar el REM» has on screen as a workbook of values: a sección or the
 * page of a row, at a date or by years, out of the answers of RemForm the page
 * draws. The form's texts go whole, in DEIS's own letters. A figure is a number,
 * a cell nobody filled is blank, and one with no figure for another reason says
 * why in words, as the page does (src/components/consult/figures.js).
 *
 * @psalm-import-type Seccion from RemForm
 * @psalm-import-type Comparacion from RemForm
 * @psalm-import-type FilaEntera from RemForm
 * @psalm-type Casilla = array{?float, string, list<string>} its figure, what it is, and the months (YYYY-MM) its sum is without
 * @psalm-type Linea = array{name: string, depth: int, casillas: ?list<Casilla>, suma: string} a heading of the rows below it has no casillas
 * @psalm-type Lineas = list<list<string|float|null>>
 * @psalm-type Vista = array{title: string, sources: list<string>, notes: list<string>, tables: list<Lineas>}
 */
class RemWorkbook {
	/** What a cell with no figure says, by what it is; any other is blank. */
	private const WORDS = [
		RemForm::NOT_ADDED => 'no se suma',
		RemForm::NOT_COMPARABLE => 'no comparable',
		RemForm::UNREADABLE => 'el archivo del DEIS no permite saberlo',
	];

	/** The day Serie P is counted on, by month: DEIS's two cuts. */
	private const CUT_DAYS = [6 => 30, 12 => 31];

	public function __construct(
		private RemForm $form,
		private EstablishmentConfig $establishment,
		private Register $register,
		private ITempManager $tempManager,
	) {
	}

	/**
	 * The form of $anio names $seccion, $fila and $columnas.
	 *
	 * @param string $fila as RemForm::fila() takes it; '' for the sección
	 * @param list<int> $comparar the years side by side at the month $mes; none for that month of $anio alone
	 * @param list<int> $columnas those of the sección to show, or the one to compare; none for every one, or for the first of each tabla
	 * @param bool $desdeEnero whether each figure is what its months from January add
	 * @param bool $conDatos whether to leave out the rows of the sección with no figure
	 * @return array{name: string, content: string}
	 * @throws RefusedException
	 */
	public function of(int $anio, int $mes, string $serie, string $hoja, string $seccion, string $fila, array $comparar, array $columnas, bool $desdeEnero, bool $conDatos): array {
		if ($mes < 1 || $mes > 12) {
			throw new RefusedException('Ese mes no existe.');
		}
		$anios = array_values(array_unique($comparar === [] ? [$anio] : $comparar));
		sort($anios);
		$isByYears = $comparar !== [];
		$form = $this->form->seccion(max($anios), $serie, $hoja, $seccion, $anio);
		$row = $fila === '' ? null : $this->form->fila(max($anios), $serie, $hoja, $seccion, $fila, $anio);
		$fechas = array_map(static fn (int $year): string => sprintf('%04d-%02d', $year, $mes), $anios);
		$view = match (true) {
			$row !== null => self::row($row, $form, $fechas, $isByYears, $desdeEnero),
			!$isByYears => self::atADate($form, $fechas[0], $columnas, $desdeEnero, $conDatos),
			count($columnas) > 1 => throw new RefusedException('Al comparar años se muestra una sola columna.'),
			default => self::byYears($form, $this->form->comparacion($anios, $mes, $serie, $hoja, $seccion, $columnas[0] ?? null, $anio, $desdeEnero), $desdeEnero, $conDatos),
		};

		$top = [
			$form['hoja_titulo'],
			($form['letra'] === '' ? '' : "Sección {$form['letra']}: ") . self::text($form['titulo']),
			$view['title'],
			$this->centre(),
			ucfirst(self::period($serie, $mes, $desdeEnero)) . ' de ' . self::listed($anios),
			...$view['sources'],
			implode(', ', [
				sprintf('Formulario de %d: Serie %s', $form['anio'], $serie),
				"hoja $hoja",
				'sección ' . (ctype_digit($form['seccion']) ? 'de la fila ' : '') . $form['seccion'],
				...($row === null ? [] : ["fila {$row['fila']}"]),
				...(isset($row['codigo']) ? ["código {$row['codigo']}"] : []),
			]) . '.',
			...$view['notes'],
			'Lo que está sin informar queda en blanco, nunca en 0.',
			...(in_array(self::WORDS[RemForm::NOT_COMPARABLE], array_merge(...array_merge(...$view['tables'])), true)
				? [sprintf('Donde dice «no comparable»: en esa fecha, o en un año entre ella y %d, la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario.', $form['anio'])]
				: []),
		];
		$lines = self::column($top);
		foreach ($view['tables'] as $table) {
			$lines = [...$lines, [null], ...$table];
		}
		$name = ['REM', $hoja, $form['seccion'], ...($row === null ? [] : ['fila', $row['fila']]), ...($isByYears ? [...$anios, 'mes', sprintf('%02d', $mes)] : $fechas), ...($desdeEnero ? ['desde-enero'] : [])];

		return ['name' => preg_replace('/[^A-Za-z0-9.]+/', '-', implode('-', $name)) . '.xlsx', 'content' => $this->written($lines)];
	}

	/**
	 * @param Seccion $form
	 * @param list<int> $columnas
	 * @return Vista
	 * @throws RefusedException the sección has not one of $columnas
	 */
	private static function atADate(array $form, string $fecha, array $columnas, bool $desdeEnero, bool $conDatos): array {
		$sources = array_column($form['fechas'], null, 'mes');
		$months = isset($sources[$fecha]) ? self::months($fecha, $desdeEnero) : [];
		$at = array_flip(array_keys($sources));
		$tables = [];
		$shown = [];
		foreach ($form['tablas'] as $tabla) {
			$heads = array_column($tabla['columnas'], 'niveles', 'columna');
			if ($columnas !== []) {
				$heads = array_intersect_key($heads, array_flip($columnas));
				if ($heads === []) {
					continue;
				}
			}
			$shown += $heads;
			$casillas = static function (array $fila) use ($heads, $months, $at, $desdeEnero): array {
				$places = array_flip($fila['celdas']);
				$isUnread = $fila['total'] && $fila['celdas'] === [] && $fila['ilegibles'] === [];

				return array_map(static fn (int $columna): array => match (true) {
					!isset($places[$columna]) => [null, $isUnread || in_array($columna, $fila['ilegibles'], true) ? RemForm::UNREADABLE : RemForm::NO_CELL, []],
					$months === [] => [null, RemForm::BLANK, []],
					default => self::added($months, static function (string $mes) use ($fila, $at, $places, $columna): array {
						$figure = isset($at[$mes]) ? $fila['cifras'][$at[$mes]][$places[$columna]] : null;

						return [$figure, $figure === null ? RemForm::BLANK : RemForm::FIGURE];
					}, $desdeEnero ? $fila['no_suman'][$places[$columna]] : null),
				}, array_keys($heads));
			};
			array_push($tables, ...self::tabla($tabla, $form, array_values($heads), $casillas, $conDatos, true));
		}
		if (array_diff($columnas, array_keys($shown)) !== []) {
			throw new RefusedException('Esa sección no tiene esa columna.');
		}

		return [
			'title' => '',
			'sources' => self::sources(array_map(static fn (string $mes): array => [self::dateName($form['serie'], (int)substr($mes, 5)), self::source($sources[$mes])], array_values(array_intersect($months, array_keys($sources))))),
			'notes' => [
				$columnas === [] ? '' : 'Columnas: ' . implode('; ', array_unique(array_map(static fn (array $niveles): string => self::text($niveles[0] ?? 'Sin título'), $shown))) . '.',
				...self::notes($form, $conDatos),
				$form['fecha'] === null || $months === [] ? 'El centro no informó esta sección en esa fecha.' : '',
				array_filter(self::filas($form), static fn (array $fila): bool => $fila['sin_columna']) === [] ? '' : sprintf('En las filas con †, el archivo del DEIS de %d no dice en qué columna va una cifra, y esa cifra queda en blanco.', $form['anio']),
			],
			'tables' => $tables,
		];
	}

	/**
	 * @param Seccion $form
	 * @param Comparacion $comparacion
	 * @return Vista
	 */
	private static function byYears(array $form, array $comparacion, bool $desdeEnero, bool $conDatos): array {
		$anios = array_column($comparacion['anios'], 'anio');
		$compared = array_column($comparacion['filas'], null, 'fila');
		$tables = [];
		foreach ($form['tablas'] as $tabla) {
			$niveles = array_column($tabla['columnas'], 'niveles', 'columna');
			$columna = $comparacion['columna'] ?? array_key_first($niveles);
			if ($comparacion['columna'] !== null && !isset($niveles[$columna])) {
				continue;
			}
			$heads = [...array_map(static fn (int $year): array => [...$niveles[$columna] ?? [], (string)$year], $anios), ...self::changeHead($anios)];
			$casillas = static function (array $fila) use ($compared, $anios, $comparacion, $heads): array {
				$one = $compared[$fila['fila']] ?? null;
				if ($one === null) {
					return [];
				}
				$years = array_map(static fn (int $year, ?float $cifra, string $estado, array $months): array => [$cifra, $estado, array_map(static fn (int $mes): string => sprintf('%04d-%02d', $year, $mes), $months)], $anios, $one['cifras'], $one['estados'], $one['faltan']);

				return count($heads) > count($years) ? [...$years, [$one['cambio'], '', []]] : $years;
			};
			array_push($tables, ...self::tabla($tabla, $form, $heads, $casillas, $conDatos, false));
		}
		return [
			'title' => '',
			'sources' => self::sources(array_map(static fn (array $one): array => [(string)$one['anio'], self::source($one, $desdeEnero)], $comparacion['anios'])),
			'notes' => [
				...self::notes($form, $conDatos),
				in_array(RemForm::FIGURE, array_merge(...array_column($comparacion['filas'], 'estados')), true) ? '' : 'El centro no informó esta sección en esos años.',
				array_filter(array_column(self::filas($form), 'suma')) === [] ? '' : self::formula($form['anio']),
			],
			'tables' => $tables,
		];
	}

	/**
	 * Every column of a row at the dates on screen, a line each, and then its total,
	 * or its first column with none, at every date of the serie.
	 *
	 * @param FilaEntera $row
	 * @param Seccion $form its sección
	 * @param non-empty-list<string> $asked
	 * @return Vista
	 * @throws RefusedException a year of $asked has no figure of the serie that month
	 */
	private static function row(array $row, array $form, array $asked, bool $isByYears, bool $desdeEnero): array {
		$serie = $row['serie'];
		$sources = array_column($row['fechas'], null, 'mes');
		if ($isByYears) {
			RemForm::assertDates($asked, array_keys($sources), $serie);
		}
		$title = 'Fila: ' . ($row['niveles'] === [] ? $row['fila'] : implode(': ', array_map(self::text(...), $row['niveles'])));
		$bare = match (true) {
			$row['cerrada'] => sprintf('El formulario de %d tiene cerrada esta fila.', $row['anio']),
			$row['columnas'] === [] => sprintf('El archivo del DEIS de %d no dice en qué columna va cada cifra de esta fila.', $row['anio']),
			!isset($sources[$asked[0]]) => "El centro no tiene cifras de la Serie $serie en esa fecha.",
			default => '',
		};
		if ($bare !== '') {
			return ['title' => $title, 'sources' => [], 'notes' => [$bare], 'tables' => []];
		}

		$before = sprintf('%04d%s', (int)$asked[0] - 1, substr($asked[0], 4));
		$fechas = $isByYears ? $asked : array_values(array_intersect([$asked[0], $before], array_keys($sources)));
		$anios = array_map(intval(...), $fechas);
		$names = $isByYears ? array_map(strval(...), $anios) : array_map(static fn (string $fecha): string => self::period($serie, (int)substr($fecha, 5), $desdeEnero) . ' de ' . (int)$fecha, $fechas);
		$at = array_flip(array_keys($sources));
		$casillas = static fn (array $one): array => array_map(static fn (string $fecha): array => self::added(
			self::months($fecha, $desdeEnero),
			static fn (string $mes): array => isset($at[$mes]) ? [$one['cifras'][$at[$mes]], $one['estados'][$at[$mes]]] : [null, RemForm::BLANK],
			$desdeEnero ? $one['no_suman'][$at[$fecha]] : null,
		), $fechas);

		$rows = array_map($casillas, $row['columnas']);
		$width = max([1, ...array_map(static fn (array $one): int => count($one['niveles']), $row['columnas'])]);
		$change = $isByYears ? self::changeHead($anios) : [];
		$columns = [[...array_pad(['Columna'], $width, null), ...array_map(ucfirst(...), $names), ...array_merge(...$change)]];
		foreach ($row['columnas'] as $i => $one) {
			$columns[] = [
				...array_pad(array_map(self::text(...), $one['niveles'] ?: ['Sin título']), $width, null),
				...self::values($rows[$i]),
				...($change === [] ? [] : [RemForm::change(array_column($rows[$i], 0))]),
			];
		}
		$leads = $row['totales'] ?: [$row['columnas'][0]['columna']];
		$lead = array_column($row['columnas'], null, 'columna')[$leads[0]];
		$dates = [[$serie === 'P' ? 'En cada corte' : 'Mes a mes', implode(', ', array_map(self::text(...), $lead['niveles'])) ?: 'Sin título', 'Fuente']];
		foreach ($row['fechas'] as $i => $one) {
			$dates[] = [ucfirst(self::dateName($serie, (int)substr($one['mes'], 5))) . ' de ' . (int)$one['mes'], ...self::values([[$lead['cifras'][$i], $lead['estados'][$i], []]]), self::source($one)];
		}

		$own = array_values(array_filter(self::filas($form), static fn (array $fila): bool => $fila['fila'] === $row['fila']))[0];
		$otherAges = array_intersect($isByYears ? $anios : [], $row['otras_edades']);

		return [
			'title' => $title,
			'sources' => self::sources(array_map(static fn (string $fecha, string $name): array => [
				$name,
				self::source(RemForm::joined(array_values(array_intersect_key($sources, array_flip(self::months($fecha, $desdeEnero))))), $desdeEnero),
			], $fechas, $names)),
			'notes' => [
				$own['sin_columna'] && !$isByYears ? sprintf('En esta fila, el archivo del DEIS de %d no dice en qué columna va una cifra, y esa cifra queda en blanco.', $row['anio']) : '',
				$own['total'] ? 'Esta fila es un total del formulario y no tiene código.' : '',
				$own['total'] && $own['celdas'] !== [] ? self::suma($own, $form) ?: 'Suma todas las filas de su tabla.' : '',
				$own['total'] && $isByYears ? self::formula($row['anio']) : '',
				$otherAges === [] ? '' : sprintf('En %s el formulario tenía otras edades, que aquí no se muestran: las columnas son las del formulario de %d.', self::listed($otherAges), $row['anio']),
				// Each sum is a column of its own here: a month that any of them is without is named, as on the page (RowPage.vue).
				self::missing([array_merge(...array_intersect_key(array_combine(array_column($row['columnas'], 'columna'), $rows), array_flip($leads)))]),
			],
			'tables' => [$columns, $dates],
		];
	}

	/**
	 * One tabla of a sección under its headings, a level of them on each line, and
	 * what is said under it: the months its sums are without, and what its totals add.
	 *
	 * @param array $tabla one of the tablas of $form
	 * @param Seccion $form
	 * @param list<list<string>> $heads
	 * @param Closure(array): list<Casilla> $casillas of a fila, one for each of $heads
	 * @param bool $isMarked whether a fila with a figure in no column says so
	 * @return list<Lineas>
	 */
	private static function tabla(array $tabla, array $form, array $heads, Closure $casillas, bool $conDatos, bool $isMarked): array {
		$lineas = [];
		$above = [];
		foreach ($tabla['filas'] as $fila) {
			$path = array_map(self::text(...), $fila['niveles']);
			$over = $fila['encabezado'] ? $path : array_slice($path, 0, -1);
			foreach ($over as $depth => $text) {
				if (array_slice($over, 0, $depth + 1) !== array_slice($above, 0, $depth + 1)) {
					$above = array_slice($over, 0, $depth + 1);
					$lineas[] = ['name' => $text, 'depth' => $depth, 'casillas' => null, 'suma' => ''];
				}
			}
			$above = $over;
			if (!$fila['encabezado']) {
				$lineas[] = [
					'name' => ((string)end($path)) . ($fila['cerrada'] ? ' (cerrada)' : '') . ($isMarked && $fila['sin_columna'] ? ' †' : ''),
					'depth' => count($over),
					'casillas' => $casillas($fila),
					'suma' => self::suma($fila, $form),
				];
			}
		}
		$lineas = $conDatos ? self::filled($lineas) : $lineas;

		$lines = [];
		for ($level = 0; $level < max([1, ...array_map(count(...), $heads)]); $level++) {
			$lines[] = [$level === 0 ? 'Fila' : null, ...array_map(static fn (array $niveles): ?string => isset($niveles[$level]) ? self::text($niveles[$level]) : null, $heads)];
		}
		foreach ($lineas as $linea) {
			$lines[] = [$linea['name'], ...self::values($linea['casillas'] ?? [])];
		}
		if ($lineas === []) {
			$lines[] = ['Ninguna fila tiene cifras.'];
		}
		$under = self::column([self::missing(array_column($lineas, 'casillas')), ...array_column($lineas, 'suma')]);

		return $under === [] ? [$lines] : [$lines, $under];
	}

	/**
	 * The rows with a figure and the headings above them, as «Solo filas con datos»
	 * leaves them on the page (SeccionTable.vue): a heading left with no row goes.
	 *
	 * @param list<Linea> $lineas
	 * @return list<Linea>
	 */
	private static function filled(array $lineas): array {
		$kept = [];
		$above = [];
		$isBelowARow = false;
		foreach ($lineas as $linea) {
			$isRow = $linea['casillas'] !== null;
			if ($isRow || $isBelowARow) {
				$above = array_filter($above, static fn (array $one): bool => $one['depth'] < $linea['depth']);
			}
			$isBelowARow = $isRow;
			if (!$isRow) {
				$above[] = $linea;
			} elseif (array_filter(array_column($linea['casillas'], 0), 'is_float') !== []) {
				array_push($kept, ...$above, ...[$linea]);
				$above = [];
			}
		}

		return $kept;
	}

	/**
	 * What a total of the form adds and takes away, by the form's own formula; '' when
	 * that is every row of its tabla in every column, and for any other fila.
	 *
	 * @param Seccion $form
	 */
	private static function suma(array $fila, array $form): string {
		if ($fila['suma'] === []) {
			return '';
		}
		$quoted = static fn (array $niveles, string $none): string => $niveles === [] ? $none : '«' . implode(' › ', array_map(self::text(...), $niveles)) . '»';
		$names = [[], []];
		$counted = [];
		foreach ($fila['suma'] as $one) {
			$isHere = $one['hoja'] === $form['hoja'] && $one['seccion'] === $form['seccion'];
			$names[(int)$one['resta']][] = $quoted($one['niveles'], "la fila {$one['fila']}") . ($isHere ? '' : " (hoja {$one['hoja']}, sección {$one['seccion']})");
			if ($isHere) {
				$counted[$one['fila']] = [...$counted[$one['fila']] ?? [], ...$one['columnas']];
			}
		}
		// The columns where one of those rows has a cell the total does not count.
		$fewer = [];
		foreach ($form['tablas'] as $tabla) {
			foreach (array_intersect_key(array_column($tabla['filas'], 'celdas', 'fila'), $counted) as $n => $celdas) {
				$left = array_diff(array_intersect($celdas, $fila['celdas']), $counted[$n]);
				$fewer += array_intersect_key(array_column($tabla['columnas'], 'niveles', 'columna'), array_flip($left));
			}
		}
		ksort($fewer);

		return $quoted($fila['niveles'], "La fila {$fila['fila']}") . ' ' . implode('; ', array_filter([
			$names[0] === [] ? '' : 'suma estas filas: ' . implode(', ', $names[0]),
			$names[1] === [] ? '' : 'resta estas filas: ' . implode(', ', $names[1]),
			$fewer === [] ? '' : 'suma menos filas en estas columnas: ' . implode(', ', array_map(static fn (array $niveles): string => $quoted($niveles, 'sin título'), $fewer)),
		])) . '.';
	}

	private static function formula(int $anio): string {
		return "Lo que suma cada total es del formulario de $anio; cada año usa la fórmula de su propio formulario.";
	}

	/**
	 * @param Seccion $form
	 * @return list<string>
	 */
	private static function notes(array $form, bool $conDatos): array {
		return [
			$conDatos ? 'Solo filas con datos.' : '',
			$form['tablas'] === [] ? 'El formulario no tiene filas con código en esta sección.' : '',
		];
	}

	/**
	 * @param Seccion $form
	 * @return list<array>
	 */
	private static function filas(array $form): array {
		return array_merge(...array_column($form['tablas'], 'filas'));
	}

	/**
	 * The months every sum of a column is without, in words; '' for none.
	 *
	 * @param list<list<Casilla>> $rows
	 */
	private static function missing(array $rows): string {
		$missing = [];
		foreach (array_keys(max([[], ...$rows])) as $i) {
			$sums = array_filter(array_column($rows, $i), static fn (array $casilla): bool => $casilla[1] === RemForm::FIGURE);
			$missing = [...$missing, ...($sums === [] ? [] : array_intersect(...array_column($sums, 2)))];
		}
		$missing = array_unique($missing);
		sort($missing);

		return $missing === [] ? '' : 'Meses sin cifra, que no suman nada: ' . self::listed(array_map(static fn (string $mes): string => self::dateName('', (int)substr($mes, 5)) . ' de ' . (int)$mes, $missing)) . '.';
	}

	/**
	 * What some months of a cell add (RemForm::since()).
	 *
	 * @param non-empty-list<string> $months
	 * @param Closure(string): array{?float, string} $read what the cell has at a month
	 * @return Casilla
	 */
	private static function added(array $months, Closure $read, ?string $reason): array {
		[$figure, $state, $missing] = RemForm::since(array_map($read, $months), $reason);

		return [$figure, $state, array_map(static fn (int $n): string => $months[$n - 1], $missing)];
	}

	/** @return non-empty-list<string> $fecha or, with $desdeEnero, the months of its year up to it */
	private static function months(string $fecha, bool $desdeEnero): array {
		return $desdeEnero
			? array_map(static fn (int $mes): string => sprintf('%s-%02d', substr($fecha, 0, 4), $mes), range(1, (int)substr($fecha, 5)))
			: [$fecha];
	}

	/**
	 * @param list<Casilla> $casillas
	 * @return list<string|float|null>
	 */
	private static function values(array $casillas): array {
		return array_map(static fn (array $one): string|float|null => $one[0] ?? self::WORDS[$one[1]] ?? null, $casillas);
	}

	/**
	 * The heading of the change, when there is one.
	 *
	 * @param non-empty-list<int> $anios
	 * @return list<list<string>>
	 */
	private static function changeHead(array $anios): array {
		return count($anios) > 1 ? [[sprintf('Cambio %d a %d', $anios[0], end($anios))]] : [];
	}

	/**
	 * Where the figures come from, a line for each source: with the names of its
	 * dates when there are others.
	 *
	 * @param list<array{string, string}> $dated the name of each date, and its source
	 * @return list<string>
	 */
	private static function sources(array $dated): array {
		$names = [];
		foreach ($dated as [$name, $source]) {
			$names[$source][] = $name;
		}
		$isOne = count($names) === 1;
		unset($names['']);

		return array_map(static fn (string $source, array $of): string => 'Fuente' . ($isOne ? '' : ' (' . self::listed($of) . ')') . ": $source.", array_keys($names), $names);
	}

	/**
	 * The origen of a date and how recent it is: of several months with a planilla,
	 * each has its own day, and none is said.
	 *
	 * @param array{origen: ?string, fecha_corte: ?string, ...} $one
	 */
	private static function source(array $one, bool $isSum = false): string {
		['origen' => $origen, 'fecha_corte' => $corte] = $one;
		[$year, $mes, $day] = array_map(intval(...), explode('-', $corte ?? '')) + [0, 0, 0];

		return $origen . match (true) {
			$corte === null => '',
			$origen === Sources::ORIGIN_DEIS => sprintf(', con cifras hasta %s de %d', self::dateName('', $mes), $year),
			$isSum => '',
			default => sprintf(', guardada el %d de %s de %d', $day, self::dateName('', $mes), $year),
		};
	}

	/** «30 de junio» in Serie P, and «junio» in any other. */
	private static function dateName(string $serie, int $mes): string {
		$day = $serie === 'P' ? self::CUT_DAYS[$mes] ?? null : null;

		return ($day === null ? '' : "$day de ") . explode('|', Setting::MONTH)[$mes - 1];
	}

	private static function period(string $serie, int $mes, bool $desdeEnero): string {
		return ($desdeEnero && $mes > 1 ? 'enero a ' : '') . self::dateName($serie, $mes);
	}

	/** «a, b y c». */
	private static function listed(array $words): string {
		$last = array_pop($words);

		return $words === [] ? (string)$last : implode(', ', $words) . " y $last";
	}

	/** A text of the form whole; «T O T A L» is one word, as on the page (src/form-text.js). */
	private static function text(string $text): string {
		return preg_match('/^(\p{L} ){2,}\p{L}$/u', $text) === 1 ? str_replace(' ', '', $text) : $text;
	}

	/**
	 * A line for each text there is.
	 *
	 * @param list<string> $texts
	 * @return list<list<string>>
	 */
	private static function column(array $texts): array {
		return array_map(static fn (string $text): array => [$text], array_values(array_filter($texts, static fn (string $text): bool => $text !== '')));
	}

	/** The name of the establishment in DEIS's register or, with none there, its type and its code (src/status.js). */
	private function centre(): string {
		$establishment = $this->establishment->get();

		return $this->register->nameOf($establishment->deisCode) ?? sprintf('%s %s', $establishment->type ?: 'Establecimiento', $establishment->deisCode);
	}

	/** @param Lineas $lines */
	private function written(array $lines): string {
		$path = (string)$this->tempManager->getTemporaryFile('.xlsx');
		try {
			XlsxWriter::write($path, $lines);

			return (string)file_get_contents($path);
		} finally {
			@unlink($path);
		}
	}
}
