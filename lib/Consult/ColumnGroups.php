<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use APS\Common\Text;

/**
 * What the columns of a row are, by their headings alone (docs/adr/0015): its
 * totals, its ages and the rest. A column no rule places is one of the rest.
 *
 * @psalm-type GrupoDeEdades = array{niveles: list<string>, total: ?array{todos: ?int, hombres: ?int, mujeres: ?int}, edades: list<array{edad: string, todos: ?int, hombres: ?int, mujeres: ?int}>}
 * @psalm-type Grupos = array{totales: list<int>, grupos: list<GrupoDeEdades>, otras: list<int>}
 * @psalm-type Marcas = array{cosas: list<list<int>>, faltan: list<string>, edades: list<string>}
 * @psalm-type Heading = array{titulo: list<string>, edad: ?string, dias: array{int, int}, sexo: ?string, total: bool, sobre: list<string>, resto: list<string>}
 */
final class ColumnGroups {
	/** A heading of everyone the row counts: «TOTAL», «T O T A L», «Total **», «TOTAL (Ambos sexos)». */
	private const TOTAL = '/^(total(es)?|t o t a l|(total )?ambos( sexos)?)$/';

	private const SEX = '/^(?:total )?(?:(?<hombres>hombres?)|(?<mujeres>mujer(?:es)?)|ambos(?: sexos)?)$/';

	/** A heading that says only that ages or sexes come below: «RANGO ETARIO (en meses - años) Y SEXO», «INGRESOS POR EDAD». */
	private const ONLY_AGES = '/^(\w+ por |por |segun )?(de )?((grupos?|rangos?) )?((de )?edad|etarios?|etareos?)( en)?([ -](meses|anos))*( y sexo| o de riesgo)?$|^(por )?sexo$/';

	/** What a heading above a number without a unit says for it to be an age. */
	private const SAYS_AGE = '/edad|etari|etareo/';

	/** A note that an age is counted in another: «12 años (incluido en el grupo de 10-14 años)». */
	private const INCLUDED = '/\(inclui?d[^)]*\)/iu';

	/** The days of an age's unit: twelve months of 30 make a year, so «11 meses 29 días» ends where «1 año» starts. */
	private const DAYS = ['dia' => 1, 'mes' => 30, 'ano' => 360];

	private const UNIT = ' ?(?:(dia|mes|ano)(?:es|s)?)?';

	private const ANY_AGE = '(?:(<|menor(?:es)?|menos|menor o igual|hasta|>|mayor(?:es)?)(?: de| a)? ?)?(\d+)' . self::UNIT
		. '(?:(?:-| a | y )(\d+)' . self::UNIT . '(?: (\d+)' . self::UNIT . ')?|( [yo] mas)' . self::UNIT . ')?';

	/** An age and nothing more: «15 - 19 años», «80 y más», «Menor de 1 año», «De 1 mes a 2 meses 29 días», «Niños de 2 a 5 años». */
	private const AGE = '/^(?:(?:de|ninos|ninas|as|adolescentes) )*' . self::ANY_AGE . '$/';

	/** An age among other words. */
	private const AGE_IN_TEXT = '/(?<![a-z0-9-])' . self::ANY_AGE . '(?![a-z0-9-])/';

	/**
	 * totales are the row's first column, unless it is an age's, with the others
	 * under the same total and the first one of each sex. A group is the ages under one
	 * heading, all by sex or all without it, when they are parts of one whole
	 * (edades()); its total is the column of that whole, null when the form has
	 * none.
	 *
	 * @param array<int, list<string>> $columnas the headings by levels, by the sheet's own number, in order
	 * @return Grupos
	 */
	public static function of(array $columnas): array {
		$headings = self::headings($columnas);
		$ages = [];
		foreach ($headings as $columna => $heading) {
			if ($heading['edad'] !== null && $heading['sexo'] !== 'todos') {
				$ages[json_encode([$heading['resto'], $heading['sexo'] === null])][$columna] = $heading;
			}
		}
		$grupos = [];
		$totales = self::totales($headings);
		$placed = $totales;
		foreach ($ages as $group) {
			$edades = self::edades($group);
			if ($edades === []) {
				continue;
			}
			$first = $group[array_key_first($group)];
			$total = self::total($first['resto'], $headings);
			$grupos[] = [
				'niveles' => $first['titulo'],
				'total' => match (true) {
					$total === null => null,
					$first['sexo'] === null => ['todos' => $total['todos'], 'hombres' => null, 'mujeres' => null],
					default => ['todos' => null, 'hombres' => $total['hombres'] ?? $total['todos'], 'mujeres' => $total['mujeres'] ?? $total['todos']],
				},
				'edades' => $edades,
			];
			array_push($placed, ...array_column($edades, 'todos'), ...array_column($edades, 'hombres'), ...array_column($edades, 'mujeres'));
		}

		return ['totales' => $totales, 'grupos' => $grupos, 'otras' => array_values(array_diff(array_keys($columnas), array_filter($placed)))];
	}

	/**
	 * Whether a group of $columnas has an age that no heading of $own has, by
	 * the days it goes from and up to.
	 *
	 * @param array<int, list<string>> $columnas as in of()
	 * @param array<int, list<string>> $own as in of()
	 */
	public static function hasOtherAges(array $columnas, array $own): bool {
		$headings = self::headings($columnas);
		$known = array_column(array_filter(self::headings($own), static fn (array $one): bool => $one['edad'] !== null), 'dias');
		foreach (array_merge(...array_column(self::of($columnas)['grupos'], 'edades')) as $edad) {
			// hombres and mujeres of an age are of the same days.
			if (!in_array($headings[$edad['todos'] ?? $edad['hombres']]['dias'], $known, true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The columns of a row a person asks for: ages, by the days they go from
	 * and up to, a sex, and the columns of each other thing. cosas has one list,
	 * of the columns that are all of it at once; when the form has none, one
	 * for each thing, for it does not cross them. faltan are the ages and the sex
	 * the row has no column of, and then edades are the ages it has: none is
	 * approximated, split or added.
	 *
	 * An age alone is one of those of the row's first column: «Menor de 20 años»
	 * under «Migrantes» is theirs. An age or a sex in $own, or an age in one of
	 * $otras, is already said there, in those words or in others of the same days.
	 *
	 * @param array<int, list<string>> $columnas as in of()
	 * @param list<string> $edades as Setting writes them: «15 a 19 anos»
	 * @param ?string $sexo hombres or mujeres
	 * @param list<list<int>> $otras
	 * @param string $own the row's text, with what is above it
	 * @return Marcas
	 */
	public static function marks(array $columnas, array $edades, ?string $sexo, array $otras, string $own): array {
		$headings = self::headings(array_map(static fn (array $niveles): array => (array)preg_replace(self::INCLUDED, '', $niveles), $columnas));
		$aged = array_filter($headings, static fn (array $one): bool => $one['edad'] !== null);
		$resto = $headings[array_key_first($headings) ?? 0]['resto'] ?? [];
		if (!in_array($resto, array_column($aged, 'resto'), true)) {
			$resto = $aged[array_key_first($aged) ?? 0]['resto'] ?? [];
		}
		$rowsOwn = array_filter($aged, static fn (array $one): bool => $one['resto'] === $resto);
		$inOthers = array_merge(...$otras);
		$said = self::words($own . ' ' . implode(' ', array_merge(...array_values(array_intersect_key(array_diff_key($columnas, $aged), array_flip($inOthers))))));
		preg_match_all(self::AGE_IN_TEXT, $said, $saidAges);
		$saidDays = array_filter(array_map(static fn (string $one): ?array => self::age($one, '', false), $saidAges[0]));

		$faltan = [];
		$ofAges = [];
		foreach ($edades as $edad) {
			$dias = self::age(self::words($edad), self::words($edad), false);
			if (in_array($dias, $saidDays, true)) {
				continue;
			}
			$is = static fn (array $one): bool => $one['dias'] === $dias;
			$found = array_keys(array_intersect_key(array_filter($aged, $is), array_flip($inOthers)) ?: array_filter($rowsOwn, $is));
			if ($found === []) {
				$faltan[] = $edad;
			}
			array_push($ofAges, ...$found);
		}
		$cosas = array_values(array_filter([$ofAges, ...$otras]));
		$ofSex = array_keys(array_filter($headings, static fn (array $one): bool => $sexo !== null && $one['sexo'] === $sexo));
		if ($ofSex !== []) {
			$bySex = array_map(static fn (array $cosa): array => array_values(array_intersect($cosa, $ofSex)), $cosas);
			$total = array_values(array_intersect(self::totales($headings), $ofSex));
			$cosas = array_filter($bySex) === [] && $total !== [] ? [...$cosas, $total] : array_map(static fn (array $one, array $cosa): array => $one ?: $cosa, $bySex, $cosas);
		} elseif ($sexo !== null && !str_contains(" $said", $sexo === 'hombres' ? ' hombre' : ' mujer')) {
			$faltan[] = $sexo;
		}
		$all = $cosas === [] ? [] : array_values(array_intersect(...$cosas));

		return [
			'cosas' => $all === [] ? $cosas : [$all],
			'faltan' => $faltan,
			'edades' => array_diff($faltan, [$sexo]) === [] ? [] : array_values(array_column($rowsOwn, 'edad', 'edad')),
		];
	}

	/** Whether a text is an age and nothing more, with its unit. */
	public static function isAge(string $text): bool {
		return self::age(self::words($text), self::words($text), false) !== null;
	}

	/**
	 * @param array<int, list<string>> $columnas
	 * @return array<int, Heading>
	 */
	private static function headings(array $columnas): array {
		$headings = [];
		$isAfterAnAge = false;
		foreach ($columnas as $columna => $niveles) {
			$headings[$columna] = self::heading($niveles, $isAfterAnAge);
			$isAfterAnAge = $headings[$columna]['edad'] !== null;
		}

		return $headings;
	}

	/**
	 * @param list<string> $niveles
	 * @return Heading titulo is niveles without the age and the sex; sobre and resto are words(), of what is above the sex and of what says neither age, sex nor total
	 */
	private static function heading(array $niveles, bool $isAfterAnAge): array {
		$words = array_map(self::words(...), $niveles);
		$last = count($words) - 1;
		$sexo = null;
		if (preg_match(self::SEX, $words[$last] ?? '', $is) === 1) {
			$sexo = ($is['hombres'] ?? '') !== '' ? 'hombres' : (isset($is['mujeres']) ? 'mujeres' : 'todos');
		}
		$at = null;
		$dias = [0, 0];
		foreach ($words as $i => $text) {
			$age = self::age($text, implode(' ', $words), $isAfterAnAge);
			if ($age !== null) {
				[$at, $dias] = [$i, $age];
			}
		}
		$titulo = $niveles;
		$sobre = $words;
		if ($sexo !== null) {
			unset($titulo[$last], $sobre[$last]);
		}
		$resto = array_filter($sobre, static fn (string $text, int $i): bool => $i !== $at
			&& preg_match(self::TOTAL, $text) !== 1
			&& preg_match(self::ONLY_AGES, $text) !== 1
			// «TOTAL DE SESIONES › Hombres» is the total's, whatever it counts.
			&& !($i === 0 && $at === null && $sexo !== null && str_starts_with($text, 'total')), ARRAY_FILTER_USE_BOTH);
		unset($titulo[$at ?? -1]);

		return [
			'titulo' => array_values($titulo),
			'edad' => $at === null ? null : $niveles[$at],
			'dias' => $dias,
			'sexo' => $sexo,
			'total' => $at === null && in_array($sexo, [null, 'todos'], true) && preg_grep(self::TOTAL, $words) !== [],
			'sobre' => array_values(array_filter($sobre, static fn (string $text): bool => preg_match(self::TOTAL, $text) !== 1)),
			'resto' => array_values($resto),
		];
	}

	/**
	 * @param array<int, Heading> $headings
	 * @return list<int>
	 */
	private static function totales(array $headings): array {
		$first = array_key_first($headings);
		if ($first === null || $headings[$first]['edad'] !== null) {
			return [];
		}
		$own = $headings[$first];
		$heading = $own['titulo'][0] ?? '';
		$isTotal = preg_match(self::TOTAL, self::words($heading)) === 1;
		$others = array_filter($headings, static fn (array $one): bool => $one['edad'] === null
			&& (($isTotal && ($one['titulo'][0] ?? '') === $heading) || ($own['sexo'] !== null && $one['sexo'] !== null && $one['sobre'] === $own['sobre'])));

		// Only the first of each sex is the row's: «Total › Hombre», after the ages or «VICTIMARIO/A», counts another thing.
		$bySex = [];
		foreach ($others as $columna => ['sexo' => $sexo, 'sobre' => $sobre]) {
			if ($sexo !== null && $sobre === $own['sobre'] && ($bySex[$sexo] ??= $columna) !== $columna) {
				unset($others[$columna]);
			}
		}

		return array_values(array_unique(array_filter([$first, ...array_values($own['total'] ? self::total($own['resto'], $headings) ?? [] : []), ...array_keys($others)])));
	}

	/**
	 * The first total of $resto, with the same one by sex.
	 *
	 * @param list<string> $resto
	 * @param array<int, Heading> $headings
	 * @return ?array{todos: int, hombres: ?int, mujeres: ?int}
	 */
	private static function total(array $resto, array $headings): ?array {
		$of = array_filter($headings, static fn (array $one): bool => $one['edad'] === null && $one['resto'] === $resto);
		$todos = array_key_first(array_filter($of, static fn (array $one): bool => $one['total']));
		if ($todos === null) {
			return null;
		}
		$bySex = ['hombres' => null, 'mujeres' => null];
		foreach ($of as $columna => $one) {
			if (isset($one['sexo']) && $one['sexo'] !== 'todos') {
				$bySex[$one['sexo']] ??= $columna;
			}
		}

		return ['todos' => $todos] + $bySex;
	}

	/**
	 * The ages of a group in the form's order; none when they are not parts of
	 * one whole: fewer than two, two that overlap, or one without a sex. A
	 * column under another heading than the first's that overlaps one before it
	 * is counted in it already («60 años», beside «60 a 64»): it is left out.
	 *
	 * @param array<int, Heading> $group
	 * @return list<array{edad: string, todos: ?int, hombres: ?int, mujeres: ?int}>
	 */
	private static function edades(array $group): array {
		$titulo = $group[array_key_first($group)]['titulo'];
		$edades = [];
		$spans = [];
		foreach ($group as $columna => ['edad' => $edad, 'dias' => $dias, 'sexo' => $sexo, 'titulo' => $own]) {
			$overlaps = array_filter($spans, static fn (array $span): bool => $span !== $dias && $dias[0] < $span[1] && $span[0] < $dias[1]) !== [];
			$key = implode('-', $dias);
			if ($overlaps && $own !== $titulo) {
				continue;
			}
			if ($overlaps || isset($edades[$key][$sexo ?? 'todos'])) {
				return [];
			}
			$edades[$key] ??= ['edad' => (string)$edad, 'todos' => null, 'hombres' => null, 'mujeres' => null];
			$edades[$key][$sexo ?? 'todos'] = $columna;
			$spans[$key] = $dias;
		}
		$isWhole = array_filter($edades, static fn (array $edad): bool => $edad['todos'] === null && ($edad['hombres'] === null || $edad['mujeres'] === null)) === [];

		return count($edades) > 1 && $isWhole ? array_values($edades) : [];
	}

	/**
	 * The days the age a text says goes from and up to; null when it says
	 * another thing («1.000 a 1.499», a weight). A number with no unit is an age
	 * only where its heading says so or the column before is one: in years,
	 * unless that heading says months alone.
	 *
	 * @return ?array{int, int}
	 */
	private static function age(string $text, string $heading, bool $isAfterAnAge): ?array {
		if (preg_match(self::AGE, $text, $is, PREG_UNMATCHED_AS_NULL) !== 1) {
			return null;
		}
		[, $sign, $from, $unit, $to, $toUnit, $more, $moreUnit, $open, $openUnit] = $is + array_fill(0, 10, null);
		$unit ??= $toUnit ?? $openUnit;
		if ($unit === null) {
			if (($sign ?? $to ?? $open) === null || (!$isAfterAnAge && preg_match(self::SAYS_AGE, $heading) !== 1)) {
				return null;
			}
			$unit = str_contains($heading, 'mes') && !str_contains($heading, 'ano') ? 'mes' : 'ano';
		}
		$start = (int)$from * self::DAYS[$unit];
		$isUnder = $sign !== null && $sign !== '>' && !str_starts_with($sign, 'mayor');

		return match (true) {
			$open !== null, $sign !== null && !$isUnder => [$start, PHP_INT_MAX],
			$to !== null => [$isUnder ? 0 : $start, (int)$to * self::DAYS[$toUnit ?? $unit] + ($more === null ? self::DAYS[$toUnit ?? $unit] : ((int)$more + 1) * self::DAYS[$moreUnit ?? 'dia'])],
			$isUnder => [0, $start + (in_array($sign, ['hasta', 'menor o igual'], true) ? self::DAYS[$unit] : 0)],
			default => [$start, $start + self::DAYS[$unit]],
		};
	}

	/** A heading with no case, accents or punctuation but the signs of a range. */
	private static function words(string $text): string {
		return trim((string)preg_replace(['/[^\p{L}\p{N}<>-]+/u', '/ *- */'], [' ', '-'], Text::fold($text)));
	}
}
