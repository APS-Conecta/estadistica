<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Consult;

use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Consult\ColumnGroups;
use OCA\Estadistica\Consult\Question;
use OCA\Estadistica\Consult\RemForm;
use OCA\Estadistica\Consult\SearchIndex;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a question finds in DEIS's five forms of 2027, and by which rule. */
final class QuestionTest extends TestCase {
	private static ?array $index = null;

	/** @var array<string, array> a form's hojas, parsed once */
	private static array $official = [];

	public static function tearDownAfterClass(): void {
		self::$index = null;
		self::$official = [];
	}

	private static function official(int $anio, string $serie): array {
		return self::$official["$serie $anio"] ??= DictionaryParser::parse(XlsxReader::open(XlsxFixture::official($serie, $anio)))['hojas'];
	}

	private static function index(): array {
		return self::$index ??= SearchIndex::of(self::official(...), array_fill_keys(['A', 'BM', 'BS', 'D', 'P'], [2027]));
	}

	/** A form of one hoja, P6, whose secciones are $secciones: title → texts of its rows, in a column «Total». */
	private static function small(array $secciones, string $titulo = 'REM-P6. PROGRAMA'): array {
		$n = 1;
		$built = [];
		foreach ($secciones as $title => $rows) {
			$built[] = ['letra' => chr(64 + count($built) + 1), 'titulo' => $title, 'fila' => $n++, 'tablas' => [[
				'columnas' => [3 => ['Ambos sexos']],
				'filas' => array_map(static function (string|array $niveles) use (&$n): array {
					return ['fila' => $n, 'niveles' => (array)$niveles, 'codigo' => 'P6' . str_pad((string)$n++, 6, '0', STR_PAD_LEFT), 'cerrada' => false, 'celdas' => [1 => 3], 'totales' => []];
				}, $rows),
			]]];
		}

		return ['P6' => ['titulo' => $titulo, 'secciones' => $built]];
	}

	/** @param array<int, array> $forms year → small() */
	private static function indexOf(array $forms): array {
		krsort($forms);

		return SearchIndex::of(static fn (int $anio): array => $forms[$anio], ['P' => array_keys($forms)]);
	}

	/** ColumnGroups::marks() of a row, as RemForm::fila() asks for them. */
	private static function marks(array $index, Question $asked, int $i): array {
		$fila = $index['filas'][$i];
		$tabla = $index['tablas'][$fila['tabla']];

		return ColumnGroups::marks($tabla['columnas'], $asked->setting->pide['edades'], $asked->setting->pide['sexo'], $asked->columns($index, $i), implode(' ', [...$fila['niveles'], $index['secciones'][$tabla['seccion']]['titulo']]));
	}

	/** «P6 A.1 25» */
	private static function rowName(array $index, int $i): string {
		$fila = $index['filas'][$i];
		$seccion = $index['secciones'][$index['tablas'][$fila['tabla']]['seccion']];

		return "{$index['hojas'][$seccion['hoja']]['hoja']} {$seccion['seccion']} {$fila['fila']}";
	}

	/** @return array{bool, list<string>} whether the first opens, and every row found, best first */
	private static function found(array $index, string $question): array {
		$asked = new Question($question);
		$hits = $asked->hits($index);

		return [$asked->isClear($hits), array_map(static fn (array $hit): string => self::rowName($index, $hit['fila']), $hits)];
	}

	/** @return iterable<string, array{array}> */
	public static function trials(): iterable {
		foreach (json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/preguntas-rem.json'), true, flags: JSON_THROW_ON_ERROR) as $trial) {
			yield $trial['pregunta'] => [$trial];
		}
	}

	#[DataProvider('trials')]
	public function testATrialQuestionGivesItsRowOrItsList(array $trial): void {
		$index = self::index();
		$asked = new Question($trial['pregunta']);
		$place = $asked->place($index);
		if (isset($trial['lugar'])) {
			self::assertNotNull($place);
			self::assertSame(explode(' ', $trial['lugar'])[0], $place['hoja']);

			return;
		}
		self::assertNull($place);
		$row = $asked->codigo($index);
		$main = $asked->main($index);
		[$opens, $rows] = $row === null && $main === null ? self::found($index, $trial['pregunta']) : [true, [self::rowName($index, $row ?? $main['fila'])]];

		if (isset($trial['ninguna'])) {
			self::assertSame([], $rows);
		} elseif (isset($trial['abre'])) {
			self::assertSame([true, $trial['abre'], $trial['junto'] ?? null], [$opens, $rows[0] ?? null, isset($main['junto']) ? self::rowName($index, $main['junto']) : null]);
			$opened = $main['fila'] ?? $row ?? $asked->hits($index)[0]['fila'];
			self::assertSame($trial['pedidas'] ?? [], $asked->columns($index, $opened));
			if (($trial['pide']['edades'] ?? []) !== []) {
				$marks = self::marks($index, $asked, $opened);
				self::assertSame([$trial['marcadas'] ?? [], $trial['faltan'] ?? []], [array_merge(...$marks['cosas']), $marks['faltan']]);
			}
		} else {
			self::assertFalse($opens, 'opens ' . ($rows[0] ?? ''));
			self::assertSame($trial['lista'][0], $rows[0]);
			self::assertSame([], array_diff($trial['lista'], array_slice($rows, 0, 10)));
		}
	}

	#[DataProvider('trials')]
	public function testATrialQuestionSetsWhatItSays(array $trial): void {
		$nothing = ['edades' => [], 'sexo' => null, 'anios' => [], 'desde' => null, 'hasta' => null, 'mes' => null, 'desde_enero' => false, 'compara' => false];

		self::assertSame(array_replace($nothing, $trial['pide'] ?? []), (new Question($trial['pregunta']))->setting->pide);
	}

	/** The list is walked over the forms of 2027: each row is there, once, with the whole text of the list, and a trial question opens it. */
	public function testEachMainRowIsInTheFormAndHasATrialQuestionThatOpensIt(): void {
		$list = json_decode((string)file_get_contents(__DIR__ . '/../../../seeds/filas-principales-rem.json'), true, flags: JSON_THROW_ON_ERROR);
		self::assertSame(['en_control', 'mensuales'], array_keys($list));
		$opened = array_column(array_column(iterator_to_array(self::trials(), false), 0), 'abre');
		$names = [];
		foreach ($list as $part => $entries) {
			foreach ($entries as $entry) {
				$where = "{$entry['hoja']} {$entry['seccion']}";
				self::assertSame($part === 'en_control', $entry['hoja'][0] === 'P', $where);
				foreach ([$entry, ...array_filter([$entry['junto'] ?? null])] as $n => $one) {
					$seccion = RemForm::keyed(self::official(2027, $one['hoja'][0])[$one['hoja']])[$one['seccion']];
					self::assertSame([isset($one['codigo']) ? null : $seccion['titulo']], [$one['titulo'] ?? null], $where);
					$rows = array_filter(array_merge(...array_column($seccion['tablas'], 'filas')), static fn (array $fila): bool => $fila['codigo'] === ($one['codigo'] ?? null) && $fila['niveles'] === $one['niveles'] && ($fila['codigo'] !== null || $fila['totales'] !== []));
					self::assertCount(1, $rows, $where);
					if (isset($one['edad'])) {
						self::assertSame([], ColumnGroups::marks([], ['5 a 9 anos'], null, [], $one['edad'])['faltan'], $where);
						self::assertSame([], ColumnGroups::marks([], ['5 a 9 anos'], null, [], $seccion['titulo'])['faltan'], "$where does not say {$one['edad']}");
					}
					if ($n === 0) {
						self::assertContains("$where " . reset($rows)['fila'], $opened, 'no trial question opens it');
					}
				}
				foreach ($entry['preguntas'] as $name) {
					self::assertNotNull((new Question($name))->main(self::index()), $name);
					self::assertArrayNotHasKey($name, $names, "$name is twice");
					$names[$name] = true;
				}
			}
		}
	}

	/** @return iterable<string, array{string, ?string}> */
	public static function programmes(): iterable {
		yield 'the programme alone' => ['salud mental', 'P6 A.1 13'];
		yield 'a word of its sección' => ['hipertensión en salud cardiovascular', 'P4 A 16'];
		yield 'a word of its columns' => ['migrantes en control en salud mental', 'P6 A.1 13'];
		yield 'another programme that is one of its columns' => ['gestantes en control en salud mental', 'P6 A.1 13'];
		yield 'something more precise' => ['depresión en salud mental', null];
		yield 'two programmes' => ['hipertensión y diabetes en control', null];
		yield 'another thing of it' => ['consultas de salud mental', null];
		yield 'two things of it' => ['ingresos y egresos de salud mental', null];
		yield 'what the form has no total of' => ['consultas odontológicas', null];
		yield 'a word of its hoja alone' => ['atenciones de salud mental', null];
		yield 'an age and nothing more' => ['mayores de 65 en control', null];
		yield 'an age beside the programme' => ['menores de 15 años en control en salud mental', 'P6 A.1 13'];
		yield 'two ages, each of another row' => ['embarazadas de 15 a 19 años y de 20 a 24 años en control', 'P1 B 53'];
		yield 'two ages, one of the row beside' => ['niños de 6 meses y de 7 años en control', 'P2 A 12'];
		yield 'two ages of the row beside' => ['niños de 7 años y de 5 a 9 años en control', 'P2 A.1 45'];
		yield 'our centre before a word that joins' => ['población de nuestro centro en control en salud mental', 'P6 A.1 13'];
		yield 'our centre before a year' => ['salud mental en mi establecimiento 2025', 'P6 A.1 13'];
		yield 'our centre and an age alone' => ['mayores de 65 en control en nuestro centro', null];
		yield 'a centre with a word of its own' => ['salud mental en el centro privativo de libertad', null];
		yield 'no programme' => ['lactancia materna', null];
	}

	#[DataProvider('programmes')]
	public function testAProgrammeOpensItsMainRowAndSomethingMorePreciseDoesNot(string $question, ?string $expected): void {
		$main = (new Question($question))->main(self::index());

		self::assertSame($expected, $main === null ? null : self::rowName(self::index(), $main['fila']));
	}

	/** A later form whose row is not the one of the list gives the list. */
	public function testAMainRowTheFormInUseHasChangedIsNotGuessed(): void {
		$official = self::official(2027, 'P');
		$main = static function (string $question, string $hoja, callable $change) use ($official): ?array {
			$forms = [$hoja => $official[$hoja]];
			array_walk($forms[$hoja]['secciones'], $change);

			return (new Question($question))->main(SearchIndex::of(static fn (): array => $forms, ['P' => [2028]]));
		};
		$rows = static fn (callable $change): callable => static function (array &$seccion) use ($change): void {
			foreach ($seccion['tablas'] as &$tabla) {
				array_walk($tabla['filas'], $change);
			}
		};

		self::assertNotNull($main('salud mental', 'P6', $rows(static function (array &$fila): void {
			$fila['fila'] += 100;
		})), 'its number is nothing');
		self::assertNull($main('salud mental', 'P6', $rows(static function (array &$fila): void {
			$fila['niveles'] = $fila['codigo'] === 'P6221000' ? ['Número de personas derivadas'] : $fila['niveles'];
		})), 'another text');
		self::assertNull($main('salud mental', 'P6', $rows(static function (array &$fila): void {
			$fila['codigo'] = $fila['codigo'] === 'P6221000' ? 'P6999999' : $fila['codigo'];
		})), 'another código');
		self::assertNotNull($main('gestantes', 'P1', static function (): void {
		}));
		self::assertNull($main('gestantes', 'P1', static function (array &$seccion): void {
			$seccion['titulo'] = $seccion['letra'] === 'B' ? 'PUÉRPERAS EN CONTROL' : $seccion['titulo'];
		}), 'the letra is of another sección');
		self::assertNull($main('gestantes', 'P1', static function (array &$seccion): void {
			if ($seccion['letra'] === 'B') {
				$seccion['tablas'][] = $seccion['tablas'][0];
			}
		}), 'two rows could be it');
	}

	/** Two rows of the age asked are no answer: the total is. */
	public function testAnAgeTwoRowsHaveLeavesTheMainRow(): void {
		$hoja = self::official(2027, 'P')['P1'];
		$main = static function (array $hoja): array {
			$index = SearchIndex::of(static fn (): array => ['P1' => $hoja], ['P' => [2027]]);

			return array_map(static fn (?int $i): ?string => $i === null ? null : self::rowName($index, $i), (new Question('embarazadas de 15 a 19 años en control'))->main($index) ?? []);
		};
		self::assertSame(['fila' => 'P1 B 45', 'junto' => 'P1 B 53'], $main($hoja));

		foreach ($hoja['secciones'] as &$seccion) {
			foreach ($seccion['tablas'] as &$tabla) {
				foreach ($tabla['filas'] as &$fila) {
					$fila['niveles'] = $fila['codigo'] === 'P1040501' ? ['15 - 19 años'] : $fila['niveles'];
				}
			}
		}
		unset($seccion, $tabla, $fila);
		self::assertSame(['fila' => 'P1 B 53', 'junto' => null], $main($hoja));
	}

	public function testWordsInColumnsAreOneThingWhenAColumnHasThemAll(): void {
		$form = self::small(['UNA' => ['Epilepsia']]);
		$form['P6']['secciones'][0]['tablas'][0]['columnas'] = [3 => ['Ambos sexos'], 4 => ['Trans', 'Masculino'], 5 => ['Trans', 'Femenino'], 6 => ['Gestantes']];
		$index = self::indexOf([2027 => $form]);
		$of = static fn (string $question): array => (new Question($question))->columns($index, 0);

		self::assertSame([[4, 5]], $of('epilepsia trans'));
		self::assertSame([[4]], $of('epilepsia trans masculino'));
		self::assertSame([[6], [4, 5]], $of('embarazadas y trans con epilepsia'));
		self::assertSame([], $of('epilepsia'));
	}

	public function testEachEquivalentWordIsInTheFormWhereItsEntrySays(): void {
		$entries = json_decode((string)file_get_contents(__DIR__ . '/../../../seeds/palabras-rem.json'), true, flags: JSON_THROW_ON_ERROR)['equivalentes'];
		$seen = [];
		foreach ($entries as $entry) {
			self::assertSame(['formulario', 'palabras', 'fuente'], array_keys($entry));
			[$hoja, $seccion] = explode(' ', $entry['fuente']);
			$form = self::official(2027, $hoja[0])[$hoja];
			$text = implode(' ', Question::words(implode(' ', [$form['titulo'], RemForm::keyed($form)[$seccion]['titulo'], ...array_merge(...array_column(array_merge(...array_column(RemForm::keyed($form)[$seccion]['tablas'], 'filas')), 'niveles'))])));
			self::assertStringContainsString(' ' . implode(' ', Question::words($entry['formulario'])) . ' ', " $text ", $entry['formulario']);
			foreach ([$entry['formulario'], ...$entry['palabras']] as $way) {
				$words = implode(' ', Question::words($way));
				self::assertNotSame('', $words, $way);
				self::assertArrayNotHasKey($words, $seen, "$way is twice");
				$seen[$words] = true;
			}
		}
	}

	public function testAWordIsTheSameWithAnotherAccentPluralGenderOrEnding(): void {
		self::assertSame(Question::words('Hipertensión'), Question::words('HIPERTENSOS'));
		self::assertSame(Question::words('niñas'), Question::words('NIÑOS/AS'));
		self::assertSame(Question::words('controles'), Question::words('Control'));
		self::assertSame(['diu', ...Question::words('con cobre')], Question::words('D . I . U con Cobre'));
		self::assertSame(Question::words('Total'), Question::words('T O T A L'));
		self::assertSame(Question::words('Otros trastornos'), Question::words('Otros trastornos (no incluye TEA)'), 'what it leaves out');
		self::assertNotSame(Question::words('ingreso'), Question::words('egreso'));
	}

	/** The five places, in the order of the spec. */
	public function testARowWeighsMoreThanItsHeadingsItsSeccionItsHojaAndItsColumns(): void {
		$form = self::small(['EPILEPSIA' => ['Uno de otros'], 'OTRA' => ['Con epilepsia dos', ['Epilepsia', 'Tres de otros']]]);
		$index = self::indexOf([2027 => $form]);
		self::assertSame(['P6 B 4', 'P6 B 5', 'P6 A 2'], self::found($index, 'epilepsia')[1]);

		$form = self::small(['EPILEPSIA' => ['Uno de otros'], 'OTRA' => ['Dos de otros']], 'REM-P6. EPILEPSIA');
		$form['P6']['secciones'][1]['tablas'][0]['columnas'][3] = ['Epilepsia'];
		self::assertSame(['P6 A 2', 'P6 B 4'], self::found(self::indexOf([2027 => $form]), 'epilepsia')[1], 'the sección before the hoja');
	}

	/** «No Gestantes» is not what «gestantes» asks for. */
	public function testARowThatSaysNoIsNotWholeUnlessTheQuestionSaysIt(): void {
		$index = self::index();
		$points = static fn (string $question): array => array_column(array_map(static fn (array $hit): array => [self::rowName($index, $hit['fila']), $hit['puntos']], (new Question($question))->hits($index)), 1, 0);

		$asked = $points('ingresos de gestantes');
		self::assertSame(17, $asked['A05 R 329']);
		self::assertLessThan(17, $asked['A05 R 330']);
		self::assertSame(17, $points('ingresos de no gestantes')['A05 R 330']);

		$of = static fn (string|array $niveles): int => (new Question('asma'))->hits(self::indexOf([2027 => self::small(['UNA' => [$niveles]])]))[0]['puntos'];
		self::assertSame($of('Asma'), $of('Asma (no incluye leve)'), 'what it leaves out');
		self::assertLessThan($of(['Asma', 'Total']), $of(['No asma', 'Total']), 'a total says what is above it');
	}

	public function testItOpensOnlyWhenClearlyBetter(): void {
		$of = static fn (array $secciones): array => self::found(self::indexOf([2027 => self::small($secciones)]), 'epilepsia en control');

		self::assertSame([true, ['P6 A 2']], $of(['UNA' => ['Epilepsia', 'Asma']]));
		self::assertSame([false, ['P6 A 2', 'P6 A 3']], $of(['UNA' => ['Epilepsia', 'Con epilepsia leve']]), 'another says it too');
		self::assertSame([true, ['P6 A 2', 'P6 B 4']], $of(['UNA' => ['Epilepsia'], 'EPILEPSIA' => ['Otra cosa']]), 'another is only under that title');
		self::assertSame([true, ['P6 A 2', 'P6 A 3']], $of(['EPILEPSIA' => ['Total', 'Otra cosa']]), 'the total of what is asked');
		self::assertSame([false, ['P6 A 2', 'P6 B 4']], $of(['EPILEPSIA' => ['Total'], 'CON EPILEPSIA' => ['Total']]), 'another is worth as much');
	}

	/** In the columns alone it is a part of a row. */
	public function testAWordOnlyInItsColumnsOpensNoRow(): void {
		$form = self::small(['UNA' => ['Epilepsia']]);
		$form['P6']['secciones'][0]['tablas'][0]['columnas'][3] = ['Migrantes'];

		self::assertSame([false, ['P6 A 2']], self::found(self::indexOf([2027 => $form]), 'migrantes con epilepsia'));
	}

	public function testWordsInControlPreferSeriePAndControlesTheMonthlyOnes(): void {
		$p = self::small(['UNA' => ['Epilepsia, ingresos y consultas']]);
		$a = ['A05' => self::small(['UNA' => ['Epilepsia, ingresos y consultas']], 'REM-A05. PROGRAMA')['P6']];
		$index = SearchIndex::of(static fn (int $anio, string $serie): array => $serie === 'P' ? $p : $a, ['A' => [2027], 'P' => [2027]]);

		self::assertSame([true, ['P6 A 2', 'A05 A 2']], self::found($index, 'epilepsia en control'));
		self::assertSame([true, ['P6 A 2', 'A05 A 2']], self::found($index, 'epilepsia bajo control'));
		self::assertSame([true, ['P6 A 2', 'A05 A 2']], self::found($index, 'población con epilepsia'));
		self::assertSame([true, ['A05 A 2', 'P6 A 2']], self::found($index, 'controles de epilepsia'));
		self::assertSame([true, ['A05 A 2', 'P6 A 2']], self::found($index, 'ingresos epilepsia'));
		self::assertSame([true, ['A05 A 2', 'P6 A 2']], self::found($index, 'consultas epilepsia'));
		self::assertSame([false, ['A05 A 2', 'P6 A 2']], self::found($index, 'epilepsia'), 'neither: the order of the forms');
	}

	public function testARowNeedsHalfTheWordsAndTwoAtLeast(): void {
		$index = self::indexOf([2027 => self::small(['UNA' => ['Zapato ortopédico', 'Zapato azul grande']])]);

		self::assertSame(['P6 A 3'], self::found($index, 'zapatos azules')[1]);
		self::assertSame(['P6 A 3'], self::found($index, 'zapatos azules rojos')[1]);
		self::assertSame([], self::found($index, 'zapatos rojos')[1]);
		self::assertSame([], self::found($index, 'zapatos verdes azules rojos de charol')[1]);
		self::assertSame([], self::found($index, '¿Cuántos hubo en 2026?')[1], 'no word to look for');
		self::assertSame([], self::found($index, '')[1]);
	}

	/** A later form without the row, or with another text at its código, leaves it to the last one that had it. */
	public function testARowOnlyAnEarlierFormHadIsFoundOnceInItsLastYear(): void {
		$index = self::indexOf([
			2024 => self::small(['UNA' => ['Epilepsia', 'Asma', 'Escorbuto']]),
			2025 => self::small(['UNA' => ['Epilepsia', 'Asma', 'Escorbuto']]),
			2027 => self::small(['UNA' => ['Epilepsia', 'Diabetes']]),
		]);

		$rows = static fn (string $question): array => array_map(static fn (array $hit): array => [$index['filas'][$hit['fila']]['anio'], $index['filas'][$hit['fila']]['anterior']], (new Question($question))->hits($index));
		self::assertSame([[2027, false]], $rows('epilepsia'));
		self::assertSame([[2025, true]], $rows('asma'));
		self::assertSame([[2025, true]], $rows('escorbuto'));
		self::assertSame([], $rows('escorbuto leve rojo'), 'an earlier one needs every word');
		self::assertTrue(self::found($index, 'escorbuto')[0]);
	}

	public function testARowInUseGoesBeforeAnEarlierOneWorthMore(): void {
		$index = self::indexOf([2025 => self::small(['UNA' => ['Otra', 'Epilepsia']]), 2027 => self::small(['EPILEPSIA' => ['Con crisis']])]);

		self::assertSame([true, ['P6 A 2', 'P6 A 3']], self::found($index, 'epilepsia'));
	}

	/** @return iterable<string, array{string, ?array{string, ?string}}> */
	public static function places(): iterable {
		yield 'a hoja' => ['P6', ['P6', null]];
		yield 'small letters and a zero' => ['hoja p06', ['P6', null]];
		yield 'without its zero' => ['a5', ['A05', null]];
		yield 'a letra with a dot' => ['P6 A.1', ['P6', 'A.1']];
		yield 'a letra without it' => ['p6 sección a1', ['P6', 'A.1']];
		yield 'the serie' => ['REM A05 N', ['A05', 'N']];
		yield 'a hoja with a letter' => ['A19a', ['A19a', null]];
		yield 'no such sección' => ['P6 sección Z', null];
		yield 'more words' => ['P6 depresión', null];
		yield 'a word' => ['a', null];
	}

	#[DataProvider('places')]
	public function testAHojaOrASeccionIsAPlace(string $question, ?array $expected): void {
		$place = (new Question($question))->place(self::index());

		self::assertSame($expected, $place === null ? null : [$place['hoja'], $place['seccion']]);
	}

	public function testACodigoIsItsRowInAnyCase(): void {
		self::assertSame('P6 A.1 25', self::rowName(self::index(), (int)(new Question(' p6221600 '))->codigo(self::index())));
		self::assertNull((new Question('P9999999'))->codigo(self::index()));
	}
}
