<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use APS\Common\Text;
use SensitiveParameter;

/**
 * What a question sets of the page it opens, by fixed rules (docs/adr/0016):
 * ages, a sex, years, a month, the months from January and whether years are
 * compared. It is read in the question alone: whether the form has the age or
 * the centre a figure of the year is seen later, and said.
 *
 * @psalm-type Pedido = array{edades: list<string>, sexo: ?string, anios: list<int>, desde: ?int, hasta: ?int, mes: ?int, desde_enero: bool, compara: bool}
 */
final class Setting {
	private const UNIT = 'anos?|mes(?:es)?|dias?';

	/**
	 * An age, as the form's own (ColumnGroups): «15 a 19 años», «entre 12 y 13», «80 y más», «menores de 5», «de 12 años»,
	 * «12 años», «hasta 9 años». One number alone needs its unit and, but for years, a «de»: «los últimos 12 meses» is a
	 * time, and so are «hace 2 años» and «1 a 30 de junio». «01-06-2026» is a date. «Mayores de 65 a 69 años» is one age,
	 * and after «adultos» its «mayores» stays, as it names a programme.
	 */
	private const AGE = '/\b(?:'
		. '(?:(?<entre>entre )|(?<!\badulto |\badultos )(?:menor|mayor)(?:es)? (?:de )?|de )?(?<!\d-)(?<from>\d{1,3})(?: (?<fromUnit>' . self::UNIT . '))?(?: ?- ?| al? | hasta |(?(entre) y |(?!)))(?<to>\d{1,3})\b(?!-\d)(?: (?<toUnit>' . self::UNIT . '))?'
		. '|(?:de )?(?<open>\d{1,3})(?: (?<openUnit>' . self::UNIT . '))? [yo] mas\b(?: (?<moreUnit>' . self::UNIT . '))?'
		. '|(?<sign>menor|mayor)(?:es)?(?: de| a)? (?<limit>\d{1,3})\b(?!(?: (?:' . self::UNIT . '))?(?: ?- ?| al? | hasta )\d{1,3}\b)(?: (?<limitUnit>' . self::UNIT . '))?'
		. '|(?<than>menos|mas) de (?<count>\d{1,3}) (?<countUnit>' . self::UNIT . ')'
		. '|(?:de|con|tienen?) (?<one>\d{1,3}) (?<oneUnit>' . self::UNIT . ')'
		. '|(?<!\bhace |\bultimos |\ben |\bdurante )(?<upTo>hasta )?(?<years>\d{1,3}) (?<yearsUnit>anos?)'
		. ')\b(?! de (?:' . self::MONTH . ')\b)/';

	/** The twelve, in their order. */
	public const MONTH = 'enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre';

	private const YEAR = '20[1-9]\d';

	private const COMPARES = '/\b(compara\w*|evolucion|cambiado)\b/';

	/** @var Pedido */
	public readonly array $pide;

	/** The question, folded, without its ages and its «compara». */
	public readonly string $rest;

	public function __construct(#[SensitiveParameter] string $question) {
		$text = (string)preg_replace(['/[–—]/u', '/[^a-z0-9-]+/'], ['-', ' '], Text::fold($question));
		$edades = [];
		$left = (string)preg_replace_callback(self::AGE, static function (array $is) use (&$edades): string {
			$age = self::age($is);
			if ($age === null) {
				return $is[0];
			}
			$edades[] = $age;

			return ' ';
		}, $text, flags: PREG_UNMATCHED_AS_NULL);
		$isMen = preg_match('/\bhombres?\b/', $left) === 1;
		$isWomen = preg_match('/\bmujer(es)?\b/', $left) === 1;
		['mes' => $mes, 'desde_enero' => $isSince] = self::month($left);
		$years = self::years($left);
		$compara = $years['desde'] !== null || $years['hasta'] !== null || count($years['anios']) > 1 || preg_match(self::COMPARES, $left) === 1;

		$this->rest = (string)preg_replace(self::COMPARES, ' ', $left);
		$this->pide = [
			'edades' => array_values(array_unique($edades)),
			'sexo' => $isMen === $isWomen ? null : ($isMen ? 'hombres' : 'mujeres'),
			...$years,
			'mes' => $mes,
			// What a year did is what its months add up to.
			'desde_enero' => $isSince || ($mes === null && ($compara || $years['anios'] !== [])),
			'compara' => $compara,
		];
	}

	/**
	 * An age in the words of AGE's own canon, which ColumnGroups reads: «15 a
	 * 19 anos», «80 anos y mas», «menor de 5 anos», «hasta 9 anos», «1 ano»;
	 * null when it goes backwards.
	 *
	 * @param array<array-key, ?string> $is
	 */
	private static function age(#[SensitiveParameter] array $is): ?string {
		$of = static fn (string $n, ?string $unit): string => (int)$n . ' ' . match ($unit[0] ?? 'a') {
			'm' => $n === '1' ? 'mes' : 'meses',
			'd' => $n === '1' ? 'dia' : 'dias',
			default => $n === '1' ? 'ano' : 'anos',
		};
		if ($is['from'] !== null) {
			[$unit, $toUnit] = [$is['fromUnit'] ?? $is['toUnit'], $is['toUnit'] ?? $is['fromUnit']];
			$isSame = ($unit[0] ?? 'a') === ($toUnit[0] ?? 'a');

			return match (true) {
				!$isSame => $of($is['from'], $unit) . ' a ' . $of((string)$is['to'], $toUnit),
				(int)$is['from'] < (int)$is['to'] => (int)$is['from'] . ' a ' . $of((string)$is['to'], $unit),
				default => null,
			};
		}

		return match (true) {
			$is['open'] !== null => $of($is['open'], $is['openUnit'] ?? $is['moreUnit']) . ' y mas',
			$is['sign'] !== null => $is['sign'] . ' de ' . $of((string)$is['limit'], $is['limitUnit']),
			$is['than'] !== null => ($is['than'] === 'menos' ? 'menor' : 'mayor') . ' de ' . $of((string)$is['count'], $is['countUnit']),
			$is['years'] !== null => (string)$is['upTo'] . $of($is['years'], $is['yearsUnit']),
			default => $of((string)$is['one'], $is['oneUnit']),
		};
	}

	/**
	 * The month named, when it is one alone; «de enero a junio» is June, from
	 * January.
	 *
	 * @return array{mes: ?int, desde_enero: bool}
	 */
	private static function month(#[SensitiveParameter] string $text): array {
		$of = static fn (string $name): int => (int)array_search($name, explode('|', self::MONTH), true) + 1;
		if (preg_match('/\benero (?:al?|hasta) (' . self::MONTH . ')\b/', $text, $is) === 1) {
			return ['mes' => $of($is[1]), 'desde_enero' => true];
		}
		if (preg_match('/\bdesde enero\b/', $text) === 1) {
			return ['mes' => null, 'desde_enero' => true];
		}
		preg_match_all('/\b(?:' . self::MONTH . ')\b/', $text, $found);
		$named = array_unique($found[0]);

		return ['mes' => count($named) === 1 ? $of($named[0]) : null, 'desde_enero' => false];
	}

	/**
	 * The years named, with those between two when it says so; or the first or
	 * the last one of an open end.
	 *
	 * @return array{anios: list<int>, desde: ?int, hasta: ?int}
	 */
	private static function years(#[SensitiveParameter] string $text): array {
		preg_match_all('/\b' . self::YEAR . '\b/', $text, $found);
		$years = array_values(array_unique(array_map(intval(...), $found[0])));
		sort($years);
		$isRange = preg_match('/\b(entre|desde(?! enero)|hasta)\b|\b' . self::YEAR . '(?: ?- ?| al? )' . self::YEAR . '\b/', $text) === 1;
		if (count($years) === 2 && $isRange) {
			return ['anios' => range($years[0], $years[1]), 'desde' => null, 'hasta' => null];
		}
		if (count($years) === 1) {
			$ends = preg_match('/\b(desde|hasta) (?:el )?(?:ano )?' . self::YEAR . '\b/', $text, $is) === 1 ? $is[1] : null;
			$ends ??= preg_match(self::COMPARES, $text) === 1 ? 'desde' : null;
			if ($ends !== null) {
				return ['anios' => [], 'desde' => $ends === 'desde' ? $years[0] : null, 'hasta' => $ends === 'hasta' ? $years[0] : null];
			}
		}

		return ['anios' => $years, 'desde' => null, 'hasta' => null];
	}
}
