<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use APS\Common\Text;
use SensitiveParameter;

/**
 * A question in plain words, read by fixed rules (docs/adr/0016): the same one
 * gives the same rows, and nothing here guesses. What it sets of the page (an
 * age, a sex, years) is Setting's; what is left finds rows.
 *
 * One that names a programme of the list of main rows has the row of it
 * (main()), or the one beside it that has the age asked, before any other is
 * looked for.
 *
 * Every word of the question is looked for in each row: in its text, in the
 * headings above it, in its sección's title, in its hoja's and in its columns',
 * and counts what the first of them that has it is worth. The weights are the
 * constants below, and nothing else decides:
 *
 * 1. a row with more of the words goes before one with fewer;
 * 2. then the serie the question prefers;
 * 3. then one of the form in use before one only an earlier form had;
 * 4. then the one worth more, and last the order of the forms.
 *
 * @psalm-import-type Indice from SearchIndex
 * @psalm-type Hit = array{fila: int, palabras: int, preferida: bool, vigente: bool, puntos: int, peor: int}
 */
final class Question {
	/** What a word is worth by the place where a row has it. */
	private const PLACES = ['fila' => 5, 'encabezados' => 4, 'seccion' => 3, 'hoja' => 2, 'columnas' => 1];

	/**
	 * What a row is worth besides when it says nothing the question does not ask: «Hipertensión arterial», or the «Total»
	 * of a sección that says it. It is more than any place, and with it «Total» is found by what it is the total of. A row
	 * with a «no» the question has not says the opposite, and gets none.
	 */
	private const WHOLE = 8;

	/** How much more than the next one a row has to be worth to open at once. */
	private const CLEAR = 4;

	/** What a row says it leaves out, which is not of the row: «(no incluye asma)». */
	private const LEFT_OUT = '/\((no incluye|excluye)[^)]*\)?/';

	/** The most characters a question has. */
	public const MAX_LENGTH = 200;

	/** «En control» asks for a Serie P's corte; «controles», for what a monthly serie counts. */
	private const STOCK = '/\b(en|bajo) control\b|\bpoblacion\b/';
	private const FLOW = '/\b(controles|ingresos?|egresos?|consultas?)\b/';

	/** Words of every hoja, or for people in general: they are worth their place, and alone find no row. */
	private const GENERAL = 'cantidad control existencia numero paciente persona poblacion programa subtotal total usuario';

	/** Words that ask, join or say when or now, whose age or which sex: none is looked for. */
	private const FILLER = 'a al ante as actual actualmente bajo cambiado cambio como comparar compara con cual cuales cuando cuanta cuantas cuanto cuantos dame de del desde donde e edad edades el en entre es esta este esto evolucion fue fueron ha hace hacemos hasta hay hemos hicieron hicimos hizo hoja hombre hombres hoy hubo la las lo los mas me mi mis mostrar muestrame mujer mujeres necesito no nos nuestra nuestras nuestro nuestros o para por porcentaje que quiero quisiera realizamos realizaron rem saber se seccion segun ser serie sexo si sin sobre son su sus tenemos tiene tienen todas todo todos tuvimos ultima ultimas ultimo ultimos un una unas uno unos y ya '
		. 'ano anos dia dias mes meses semestre enero febrero marzo abril mayo junio julio agosto septiembre octubre noviembre diciembre';

	/** Words that only say «by age»: «grupos de edad», «rango etario». */
	private const BY_AGE = '/\b(?:(?:grupo|rango|tramo) (?:de edad|etario)|(?:grupos|rangos|tramos) (?:de edad|etarios))\b/';

	/** Our own centre, when no word of its own follows: «en nuestro centro», and not «en el centro privativo de libertad». */
	private const OUR_CENTRE = '/\b(?:de|del|el|en|este|mi|nuestro) (?:centro|cesfam|establecimiento)\b(?=[^a-z0-9]*(?:$|(?:\d+|%s)\b))/';

	private const LIST = __DIR__ . '/../../seeds/palabras-rem.json';

	private const MAIN = __DIR__ . '/../../seeds/filas-principales-rem.json';

	/** Folded, with one space between words. */
	private string $text;

	/** @var list<list<string>> each word asked, as the ways to say it: one alone, or one of the list's */
	private array $asked;

	/** @var list<list<string>> those of $asked that say more than GENERAL; all of them when none does */
	private array $needed;

	/** Whether it has a «no», which is no word to look for and turns a row's text round. */
	private bool $saysNo;

	/** @var array<array-key, true> the numbers asked: no row is found by one, and one that says it says nothing else */
	private array $numbers;

	public readonly Setting $setting;

	public function __construct(#[SensitiveParameter] string $question) {
		$this->text = trim((string)preg_replace('/[^a-z0-9]+/', ' ', Text::fold($question)));
		$this->saysNo = self::saysNo($question);
		$this->setting = new Setting($question);
		$said = self::asked($question);
		$this->numbers = array_fill_keys(array_filter($said, self::isNumber(...)), true);
		$words = array_values(array_unique(self::asked($this->setting->rest)));
		// «Mayores de 65 en control» names people by their age alone.
		if (array_diff_key(array_flip($words), self::general()) === []) {
			$words = array_values(array_unique($said));
		}
		$left = ' ' . implode(' ', array_filter($words, static fn (string $word): bool => !self::isNumber($word))) . ' ';
		$this->asked = [];
		foreach (self::equivalents() as $ways) {
			foreach ($ways as $way) {
				if (str_contains($left, " $way ")) {
					$left = str_replace(" $way ", ' ', $left);
					$this->asked[] = $ways;
					break;
				}
			}
		}
		foreach (array_filter(explode(' ', $left)) as $word) {
			$this->asked[] = [$word];
		}
		$general = self::general();
		$this->needed = array_values(array_filter($this->asked, static fn (array $ways): bool => !isset($general[$ways[0]]))) ?: $this->asked;
	}

	/**
	 * The words of a question to look for, without those of BY_AGE and
	 * OUR_CENTRE.
	 *
	 * @return list<string>
	 */
	private static function asked(#[SensitiveParameter] string $question): array {
		return self::words((string)preg_replace([self::BY_AGE, sprintf(self::OUR_CENTRE, str_replace(' ', '|', self::FILLER))], ' ', Text::fold($question)));
	}

	/**
	 * The words of a text as they are compared: no case or accents, no plural,
	 * gender or «-ión», and none of FILLER or LEFT_OUT.
	 *
	 * @return list<string>
	 */
	public static function words(#[SensitiveParameter] string $text): array {
		static $filler = null;
		$filler ??= array_flip(explode(' ', self::FILLER));
		$text = (string)preg_replace([self::LEFT_OUT, '#(?<=[a-z]{3}) ?/ ?(as|os|es|a|o|on)\b#'], ' ', Text::fold($text));
		// «D . I . U» and «T O T A L» are a word each.
		$text = (string)preg_replace_callback('/\b[a-z]( ?\. ?[a-z]\b)+|^([a-z] ){2,}[a-z]\b/', static fn (array $word): string => (string)preg_replace('/[^a-z]/', '', $word[0]), $text);
		preg_match_all('/[a-z0-9]+/', $text, $found);
		$words = array_filter($found[0], static fn (string $word): bool => !isset($filler[$word]) && (strlen($word) > 1 || ctype_digit($word)));

		return array_values(array_map(self::root(...), $words));
	}

	/** «Hipertensos» and «hipertensión» are one word, and so are «niños» and «niñas». */
	private static function root(#[SensitiveParameter] string $word): string {
		if (self::isNumber($word)) {
			return $word;
		}
		$root = (string)preg_replace('/(?<=[a-z]{3})ion(es)?$/', '', $word);

		return $root !== $word ? $root : (string)preg_replace(['/(?<=[a-z]{3})(es|s)$/', '/(?<=[a-z]{3})[aeo]$/'], '', $word);
	}

	private static function saysNo(#[SensitiveParameter] string $text): bool {
		return preg_match('/\bno\b/', (string)preg_replace(self::LEFT_OUT, ' ', Text::fold($text))) === 1;
	}

	private static function isNumber(#[SensitiveParameter] string $word): bool {
		return ctype_digit($word);
	}

	/** @return array<string, int> */
	private static function general(): array {
		static $general = null;

		return $general ??= array_flip(self::words(self::GENERAL));
	}

	/** @return list<non-empty-list<string>> each entry of the list, as words(): the form's, then the others */
	private static function equivalents(): array {
		static $ways = null;

		return $ways ??= array_map(
			static fn (array $entry): array => array_map(static fn (string $way): string => implode(' ', self::words($way)), [$entry['formulario'], ...$entry['palabras']]),
			json_decode((string)file_get_contents(self::LIST), true, flags: JSON_THROW_ON_ERROR)['equivalentes'],
		);
	}

	/**
	 * The hoja or the sección the question names and nothing else: «P6», «hoja
	 * A05 sección N», «P6 A.1».
	 *
	 * @param Indice $index
	 * @return ?array{serie: string, hoja: string, seccion: ?string, anio: int}
	 */
	public function place(array $index): ?array {
		$words = array_values(array_diff(explode(' ', $this->text), ['hoja', 'rem', 'serie', 'seccion']));
		for ($n = 1; $n <= count($words); $n++) {
			$hoja = $index['lugares'][self::name(implode('', array_slice($words, 0, $n)))] ?? null;
			$letra = self::name(implode('', array_slice($words, $n)));
			if ($hoja !== null && $letra === '') {
				return ['serie' => $hoja['serie'], 'hoja' => $hoja['hoja'], 'seccion' => null, 'anio' => $hoja['anio']];
			}
			if (isset($hoja['secciones'][$letra])) {
				[$seccion, $anio] = $hoja['secciones'][$letra];

				return ['serie' => $hoja['serie'], 'hoja' => $hoja['hoja'], 'seccion' => $seccion, 'anio' => $anio];
			}
		}

		return null;
	}

	/** A hoja's or a letra's name as a person types it: «a5» is A05, and «a1» A.1. */
	public static function name(#[SensitiveParameter] string $name): string {
		return (string)preg_replace(['/[^a-z0-9]+/', '/^([a-z]+)0+(?=\d)/'], ['', '$1'], Text::fold($name));
	}

	/**
	 * The row whose código is the question, in the form in use before an earlier
	 * one.
	 *
	 * @param Indice $index
	 */
	public function codigo(array $index): ?int {
		$codigo = strtoupper(str_replace(' ', '', $this->text));
		foreach ($index['filas'] as $i => $fila) {
			if ($fila['codigo'] === $codigo) {
				return $i;
			}
		}

		return null;
	}

	/**
	 * The main row of the programme the question names, and the one that goes
	 * beside it. The question asks for the same of controles, ingresos, egresos
	 * and consultas as the list's entry, and the words it has besides are all in
	 * the row, above it or in its columns: «depresión en salud mental» is another
	 * thing. An age the row has no column of may be another row's (ofItsAges()).
	 * Null when no entry is so, or two are, or the form in use has not the
	 * row as the list has it.
	 *
	 * @param Indice $index
	 * @return ?array{fila: int, junto: ?int}
	 */
	public function main(array $index): ?array {
		$found = [];
		foreach (self::mainRows() as ['asked' => $asked, 'fila' => $entry, 'junto' => $beside]) {
			if ($this->flow() !== $asked->flow() || array_filter($asked->needed, fn (array $ways): bool => !in_array($ways, $this->asked, true)) !== []) {
				continue;
			}
			$row = self::rowOf($entry, $index);
			if ($row === null) {
				continue;
			}
			$besides = array_filter($this->needed, static fn (array $ways): bool => !in_array($ways, $asked->needed, true));
			$places = array_diff_key(self::places($index, $row), ['hoja' => '']);
			if (array_filter($besides, static fn (array $ways): bool => !self::isSaid($ways, implode($places))) === []) {
				$found[$row] = [$beside === null ? null : self::rowOf($beside, $index), $beside['edad'] ?? ''];
			}
		}

		return count($found) === 1 ? $this->ofItsAges($index, (int)array_key_first($found), ...reset($found)) : null;
	}

	/**
	 * The main row and the one beside it or, when it has no column of an age
	 * asked, the row that has them all, with the main one beside it: the one of
	 * the list, by its columns or the age its entry states, or else the only row
	 * of the same sección whose text is that age.
	 *
	 * @param Indice $index
	 * @param ?int $beside the row of the list, which states $edad
	 * @return array{fila: int, junto: ?int}
	 */
	private function ofItsAges(array $index, int $row, ?int $beside, string $edad): array {
		$edades = $this->setting->pide['edades'];
		$has = fn (int $i, string $own): bool => ColumnGroups::marks($index['tablas'][$index['filas'][$i]['tabla']]['columnas'], $edades, null, $this->columns($index, $i), $own)['faltan'] === [];
		$seccion = static fn (int $i): int => $index['tablas'][$index['filas'][$i]['tabla']]['seccion'];
		if ($has($row, implode(' ', [...$index['filas'][$row]['niveles'], $index['secciones'][$seccion($row)]['titulo']]))) {
			return ['fila' => $row, 'junto' => $beside];
		}
		if ($beside !== null && $has($beside, $edad)) {
			return ['fila' => $beside, 'junto' => $row];
		}
		$found = [];
		foreach ($index['filas'] as $i => ['niveles' => $niveles]) {
			$text = (string)end($niveles);
			if ($seccion($i) === $seccion($row) && ColumnGroups::isAge($text) && ColumnGroups::marks([], $edades, null, [], $text)['faltan'] === []) {
				$found[] = $i;
			}
		}

		return count($found) === 1 ? ['fila' => $found[0], 'junto' => $row] : ['fila' => $row, 'junto' => $beside];
	}

	/** @return list<array{asked: self, fila: array, junto: ?array}> one for each name of a programme */
	private static function mainRows(): array {
		static $rows = null;
		if ($rows === null) {
			$rows = [];
			foreach (array_merge(...array_values(json_decode((string)file_get_contents(self::MAIN), true, flags: JSON_THROW_ON_ERROR))) as $entry) {
				foreach ($entry['preguntas'] as $name) {
					$rows[] = ['asked' => new self($name), 'fila' => $entry, 'junto' => $entry['junto'] ?? null];
				}
			}
		}

		return $rows;
	}

	/**
	 * The row of the form in use that an entry of the list is: by its código and
	 * its text or, for a total with none, by its sección and its text, if there
	 * is only one. Never by its number.
	 *
	 * @param array{hoja: string, seccion: string, titulo?: string, codigo?: string, niveles: list<string>, ...} $entry
	 * @param Indice $index
	 */
	private static function rowOf(array $entry, array $index): ?int {
		$found = array_keys(array_filter($index['filas'], static function (array $fila) use ($entry, $index): bool {
			if ($fila['anterior'] || $fila['codigo'] !== ($entry['codigo'] ?? null) || !Comparison::isSameText($fila, $entry)) {
				return false;
			}
			$seccion = $index['secciones'][$index['tablas'][$fila['tabla']]['seccion']];

			return isset($entry['codigo'])
				|| ($index['hojas'][$seccion['hoja']]['hoja'] === $entry['hoja'] && $seccion['seccion'] === $entry['seccion'] && self::words($seccion['titulo']) === self::words((string)($entry['titulo'] ?? '')));
		}));

		return count($found) === 1 ? $found[0] : null;
	}

	/** @return list<string> which of FLOW's the question has, in the singular */
	private function flow(): array {
		preg_match_all(self::FLOW, $this->text, $found);
		$flow = array_values(array_unique(array_map(static fn (string $word): string => rtrim($word, 's'), $found[0])));
		sort($flow);

		return $flow;
	}

	/**
	 * The columns with the words of the question that a row has nowhere else:
	 * «migrantes». Those with all of them or, when none has, those of each word.
	 *
	 * @param Indice $index
	 * @return list<list<int>> the columns of each thing asked
	 */
	public function columns(array $index, int $row): array {
		$own = implode(array_diff_key(self::places($index, $row), ['columnas' => '']));
		$headings = array_map(static fn (array $niveles): string => ' ' . implode(' ', self::words(implode(' ', $niveles))) . ' ', $index['tablas'][$index['filas'][$row]['tabla']]['columnas']);
		$things = [];
		foreach ($this->needed as $ways) {
			$columns = self::isSaid($ways, $own) ? [] : array_keys(array_filter($headings, static fn (string $heading): bool => self::isSaid($ways, $heading)));
			if ($columns !== [] && !in_array($columns, $things, true)) {
				$things[] = $columns;
			}
		}
		$all = $things === [] ? [] : array_values(array_intersect(...$things));

		return $all === [] ? $things : [$all];
	}

	/** @param list<string> $ways */
	private static function isSaid(array $ways, string $text): bool {
		return array_filter($ways, static fn (string $way): bool => str_contains($text, " $way ")) !== [];
	}

	/**
	 * @param Indice $index
	 * @return array<key-of<self::PLACES>, string> the words of each place of a row, with a space on either side
	 */
	private static function places(array $index, int $row): array {
		$fila = $index['filas'][$row];
		$tabla = $index['tablas'][$fila['tabla']];
		$seccion = $index['secciones'][$tabla['seccion']];

		return ['fila' => $fila['palabras'], 'encabezados' => $fila['encabezados'], 'seccion' => $seccion['palabras'], 'hoja' => $index['hojas'][$seccion['hoja']]['palabras'], 'columnas' => $tabla['palabras']];
	}

	/**
	 * The rows that have half the words or more, and two at least if the question
	 * has two; best first. One only an earlier form had has to have them all.
	 *
	 * @param Indice $index
	 * @return list<Hit>
	 */
	public function hits(array $index): array {
		$isStock = preg_match(self::STOCK, $this->text) === 1;
		$prefers = $isStock === (preg_match(self::FLOW, $this->text) === 1) ? null : $isStock;
		$hits = [];
		foreach ($this->needed === [] ? [] : $index['filas'] as $i => $fila) {
			$hit = $this->hit(self::places($index, $i), $fila['niveles'], !$fila['anterior']);
			if ($hit !== null) {
				$serie = $index['hojas'][$index['secciones'][$index['tablas'][$fila['tabla']]['seccion']]['hoja']]['serie'];
				$hits[] = ['fila' => $i, 'vigente' => !$fila['anterior'], 'preferida' => $prefers !== null && ($serie === 'P') === $prefers] + $hit;
			}
		}
		usort($hits, static fn (array $a, array $b): int => [$b['palabras'], $b['preferida'], $b['vigente'], $b['puntos'], $a['fila']] <=> [$a['palabras'], $a['preferida'], $a['vigente'], $a['puntos'], $b['fila']]);

		return $hits;
	}

	/**
	 * @param array<key-of<self::PLACES>, string> $places the words of each, with a space on either side
	 * @param list<string> $niveles the row's text, the last, and its headings
	 * @return ?array{palabras: int, puntos: int, peor: int}
	 */
	private function hit(array $places, array $niveles, bool $isInUse): ?array {
		$words = 0;
		$points = 0;
		$least = self::PLACES['fila'];
		$said = [];
		foreach ($this->asked as $ways) {
			$worth = 0;
			foreach ($ways as $way) {
				foreach (self::PLACES as $place => $weight) {
					if (str_contains($places[$place], " $way ")) {
						$worth = max($worth, $weight);
						$said[] = $way;
						break;
					}
				}
			}
			$points += $worth;
			if (in_array($ways, $this->needed, true)) {
				$words += $worth > 0 ? 1 : 0;
				$least = min($least, $worth);
			}
		}
		$all = count($this->needed);
		if ($words < ($isInUse ? min($all, max(2, $all / 2)) : $all)) {
			return null;
		}
		$known = array_fill_keys(explode(' ', implode(' ', $said)), true) + self::general() + $this->numbers;
		// A row of general words alone says what is above it.
		$isGeneral = array_diff_key(array_flip(explode(' ', trim($places['fila']))), self::general()) === [];
		$own = $isGeneral ? $places['fila'] . $places['encabezados'] : $places['fila'];
		$isWhole = $least > 0 && trim($places['fila']) !== '' && array_diff_key(array_flip(explode(' ', trim((string)preg_replace('/ +/', ' ', $own)))), $known) === []
			&& ($this->saysNo || !self::saysNo(implode(' ', $isGeneral ? $niveles : array_slice($niveles, -1))));

		return ['palabras' => $words, 'puntos' => $points + ($isWhole ? self::WHOLE : 0), 'peor' => $least];
	}

	/**
	 * Whether the first of hits() is clearly better than the rest: it has every
	 * word, none of them in its columns alone, and no other that rules 1 to 3 leave beside it has them all in its
	 * own text and headings, or is worth almost as much. When in doubt it is not.
	 *
	 * @param list<Hit> $hits
	 */
	public function isClear(array $hits): bool {
		$best = array_shift($hits);
		if ($best === null || $best['palabras'] < count($this->needed) || $best['peor'] <= self::PLACES['columnas']) {
			return false;
		}
		foreach ($hits as $hit) {
			$isRival = $hit['palabras'] === $best['palabras'] && $hit['preferida'] === $best['preferida'] && $hit['vigente'] === $best['vigente'];
			if ($isRival && ($hit['peor'] >= self::PLACES['encabezados'] || $hit['puntos'] > $best['puntos'] - self::CLEAR)) {
				return false;
			}
		}

		return true;
	}
}
