<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Catalog;

use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\TestCase;

/**
 * Each hoja as the form draws it, read from DEIS's own 2027 diccionarios, from
 * three earlier ones that contradict themselves, and from invented hojas for
 * what none of them shows. Rows, códigos and
 * columns are the ones a person reads in the workbook.
 */
class FormStructureTest extends TestCase {
	/** @var array<string, array{entries: list<array>, hojas: array<string, array>}> serie and year → what the parser read */
	private static array $read = [];

	protected function tearDown(): void {
		XlsxFixture::cleanup();
	}

	/** @return array{entries: list<array>, hojas: array<string, array>} */
	private static function official(string $serie, int $anio = 2027): array {
		return self::$read["$serie $anio"] ??= DictionaryParser::parse(XlsxReader::open(XlsxFixture::official($serie, $anio)));
	}

	/** @return array<int, array> every row of the hoja, by row number */
	private static function rows(array $hoja): array {
		return array_column(array_merge(...array_column(array_merge(...array_column($hoja['secciones'], 'tablas')), 'filas')), null, 'fila');
	}

	/** @return array<int, array> the rows of one sección, by row number */
	private static function filas(array $hoja, string $letra): array {
		foreach ($hoja['secciones'] as $seccion) {
			if ($seccion['letra'] === $letra) {
				return array_column(array_merge(...array_column($seccion['tablas'], 'filas')), null, 'fila');
			}
		}
		self::fail("No sección $letra");
	}

	/** @return array<string, array> the hojas of an invented Serie A diccionario */
	private static function read(array $sheets, array $merges = []): array {
		return DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook($sheets, $merges)))['hojas'];
	}

	/**
	 * @param array<int, array<string, string|int|array{string, int}>> $cells more cells of A03, or others in their place
	 * @return array<string, array> two invented hojas, A03 and A05, with a sección A of one código each
	 */
	private static function invented(array $cells): array {
		return self::read([
			'A03' => array_replace_recursive([
				1 => ['B' => 'SECCIÓN A: PRIMERA'],
				2 => ['B' => 'PRESTACIÓN', 'C' => 'Total'],
				3 => ['A' => '02010420', 'B' => 'Evaluación', 'C' => 'COL01'],
			], $cells),
			'A05' => [
				1 => ['B' => 'SECCIÓN A: SEGUNDA'],
				2 => ['B' => 'PRESTACIÓN', 'C' => 'Total'],
				3 => ['A' => '05010101', 'B' => 'Ingreso', 'C' => 'COL01'],
			],
		]);
	}

	/** @return array<string, array{string, int, string, string}> */
	public static function series(): array {
		return [
			'A' => ['A', 27, 'A01', 'REM-A01. CONTROLES DE SALUD'],
			'BM' => ['BM', 2, 'BM18A', 'REM-18A - LIBRO DE PRESTACIONES DE APOYO DIAGNOSTICO y TERAPÉUTICO'],
			'BS' => ['BS', 2, 'B', 'REM-B: ATENCIONES Y ACTIVIDADES DE APOYO DIAGNÓSTICO Y TERAPÉUTICO'],
			'D' => ['D', 2, 'D16', 'REM-D.16. Programa de Alimentación Complementaria del Adulto Mayor'],
			'P' => ['P', 11, 'P3', 'REM-P3. POBLACIÓN EN CONTROL OTROS PROGRAMAS'],
		];
	}

	/** @dataProvider series */
	public function testEveryHojaHasItsTitleAndEveryCodigoIsInOneSeccionInTheFormsOrder(string $serie, int $count, string $hoja, string $title): void {
		['entries' => $entries, 'hojas' => $hojas] = self::official($serie);

		self::assertCount($count, $hojas);
		self::assertNotContains('', array_column($hojas, 'titulo'));
		self::assertStringStartsWith($title, $hojas[$hoja]['titulo']);

		$labelled = array_column($entries, 'codigo');
		$drawn = [];
		foreach ($hojas as $name => $drawnHoja) {
			$rows = [];
			foreach ($drawnHoja['secciones'] as $seccion) {
				foreach (array_merge(...array_column($seccion['tablas'], 'filas')) as $fila) {
					$rows[] = $fila['fila'];
					$drawn[] = $fila['codigo'];
				}
			}
			$inOrder = array_unique($rows);
			sort($inOrder);
			self::assertSame($inOrder, $rows, "$name keeps the form's order");
		}
		self::assertSame($labelled, array_values(array_intersect($drawn, $labelled)));
	}

	public function testASeccionHasItsLetterItsTitleAndItsRow(): void {
		$secciones = array_map(
			static fn (array $seccion): array => [$seccion['letra'], $seccion['titulo'], $seccion['fila']],
			self::official('P')['hojas']['P6']['secciones'],
		);

		self::assertSame(['A.1', 'POBLACIÓN EN CONTROL EN APS AL CORTE', 9], $secciones[0]);
		self::assertSame(['A.1', 'A.2', 'A.3', 'B.1', 'B.2'], array_column($secciones, 0));
	}

	/** Hoja B writes no «SECCIÓN …»: its block titles are its secciones, and none is given a letter. */
	public function testAHojaWithNoLettersHasSeccionesWithNone(): void {
		$secciones = self::official('BS')['hojas']['B']['secciones'];

		self::assertSame([''], array_values(array_unique(array_column($secciones, 'letra'))));
		self::assertSame('ATENCIÓN ABIERTA: CONSULTAS Y ATENCIÓN MEDICA', $secciones[0]['titulo']);
	}

	/** @return array<string, array{string, string, string}> «SECCIÓN …» as DEIS has typed it since 2017 → letter, title */
	public static function sectionTitles(): array {
		return [
			'colon' => ['SECCIÓN A.1: PRIMERA', 'A.1', 'PRIMERA'],
			'no accent, no point' => ['SECCION B2: PRIMERA', 'B2', 'PRIMERA'],
			'three levels' => ['SECCIÓN C.2.1: PRIMERA', 'C.2.1', 'PRIMERA'],
			'point' => ['SECCIÓN G. PRIMERA', 'G', 'PRIMERA'],
			'dash' => ['SECCIÓN K.- PRIMERA', 'K', 'PRIMERA'],
			'space' => ['SECCIÓN E PRIMERA', 'E', 'PRIMERA'],
			'colon before the letter' => ['SECCIÓN:G.2 PRIMERA', 'G.2', 'PRIMERA'],
			'point and colon apart' => ['SECCIÓN C.2 .: PRIMERA', 'C.2', 'PRIMERA'],
			'no letter' => ['SECCIÓN PRIMERA', '', 'SECCIÓN PRIMERA'],
		];
	}

	/** @dataProvider sectionTitles */
	public function testTheLetterIsReadInEveryWayDeisHasTypedIt(string $typed, string $letra, string $titulo): void {
		$hoja = self::invented([1 => ['B' => $typed]])['A03'];

		self::assertSame([$letra, $titulo], [$hoja['secciones'][0]['letra'], $hoja['secciones'][0]['titulo']]);
		self::assertSame('', $hoja['titulo'], 'a hoja that writes no title has none');
	}

	/** P6 of 2017 to 2024 writes B.1 after the name of the part it opens. A sección a note mentions is not one, and the labels keep the sección they had. */
	public function testASeccionWrittenAfterOtherTextStartsThere(): void {
		['entries' => $entries, 'hojas' => ['P6' => $hoja]] = DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook(['P6' => [
			1 => ['B' => 'SECCIÓN A.3: PRIMERA'],
			2 => ['B' => 'CONCEPTO', 'C' => 'Total'],
			3 => ['A' => 'P6000001', 'B' => 'Uno', 'C' => 'COL01'],
			4 => ['B' => 'B. ATENCIÓN DE ESPECIALIDADES SECCION B.1: POBLACIÓN EN CONTROL EN ESPECIALIDAD AL CORTE'],
			5 => ['B' => 'CONCEPTO', 'C' => 'Total'],
			6 => ['A' => 'P6000002', 'B' => 'Dos', 'C' => 'COL01'],
			7 => ['B' => '*No incluidos en REM A26 sección D.'],
		]])));

		self::assertSame(
			[['A.3', 'PRIMERA', 1, ['P6000001']], ['B.1', 'POBLACIÓN EN CONTROL EN ESPECIALIDAD AL CORTE', 4, ['P6000002']]],
			array_map(
				static fn (array $seccion): array => [
					$seccion['letra'], $seccion['titulo'], $seccion['fila'],
					array_column(array_merge(...array_column($seccion['tablas'], 'filas')), 'codigo'),
				],
				$hoja['secciones'],
			),
		);
		self::assertSame(['SECCIÓN A.3: PRIMERA', 'SECCIÓN A.3: PRIMERA'], array_column($entries, 'seccion'));
	}

	public function testAColumnHasItsHeadingByLevels(): void {
		$columnas = self::official('P')['hojas']['P3']['secciones'][0]['tablas'][0]['columnas'];

		self::assertSame(['TOTAL', 'Ambos sexos'], $columnas[4]);
		self::assertSame(['RANGO ETARIO Y SEXO', '0 a 4 años', 'Hombres'], $columnas[7]);
	}

	public function testAClosedRowStaysInItsPlaceAndNamesNothingBelow(): void {
		$p3 = self::filas(self::official('P')['hojas']['P3'], 'A');
		self::assertSame([null, true, ['Asperger'], []], [$p3[27]['codigo'], $p3[27]['cerrada'], $p3[27]['niveles'], $p3[27]['totales']]);
		self::assertSame(['P3170100', false, ['Glaucoma']], [$p3[28]['codigo'], $p3[28]['cerrada'], $p3[28]['niveles']]);

		$p6 = self::filas(self::official('P')['hojas']['P6'], 'A.1');
		$factores = 'FACTORES DE RIESGO Y CONDICIONANTES DE LA SALUD MENTAL';
		self::assertSame([null, false, [$factores]], [$p6[14]['codigo'], $p6[14]['cerrada'], $p6[14]['niveles']]);
		self::assertSame([null, true, [$factores, 'Abuso sexual']], [$p6[21]['codigo'], $p6[21]['cerrada'], $p6[21]['niveles']]);
		self::assertSame(['P6230800', [$factores, 'Suicidio', 'Ideación']], [$p6[22]['codigo'], $p6[22]['niveles']]);
	}

	/** A09 D of 2021: a código DEIS lists with no «COLnn» has no figures, and is no heading of the ones below it. */
	public function testARowWithACodigoAndNoMarkKeepsItAndNamesNothingBelow(): void {
		$rows = [
			1 => ['B' => 'SECCIÓN A: PRIMERA'],
			2 => ['B' => 'ESPECIALIDAD', 'C' => 'Total'],
			3 => ['A' => '09300500', 'B' => 'Operatoria'],
			4 => ['A' => '09300600', 'B' => 'Endodoncia', 'C' => 'COL01'],
			5 => ['A' => '09300700', 'B' => 'Rehabilitación oral'],
			6 => ['A' => '09300800', 'B' => 'Cirugía bucal', 'C' => 'COL01'],
			7 => ['B' => 'TOTAL', 'C' => ['SUM(C3:C6)', 0]],
		];

		$filas = self::filas(self::read(['A09' => $rows])['A09'], 'A');

		self::assertSame(['09300500', '09300600', '09300700', '09300800', null], array_column($filas, 'codigo'));
		self::assertSame([['Operatoria'], ['Endodoncia'], ['Rehabilitación oral'], ['Cirugía bucal'], ['TOTAL']], array_column($filas, 'niveles'));
		self::assertSame([], $filas[7]['totales'][3], 'its figures have no column to be read from');
	}

	/** A26 H: DEIS left the marks of «Vacunación» when it closed it, and «TOTAL» adds the códigos around it. */
	public function testAClosedRowThatKeepsItsMarksHasNoFigures(): void {
		$filas = self::filas(self::official('A')['hojas']['A26'], 'H');

		self::assertSame([['Vacunación'], true, []], [$filas[121]['niveles'], $filas[121]['cerrada'], $filas[121]['celdas']]);
		self::assertSame([['26411018', 1, 1], ['26411019', 1, 1], ['26411020', 1, 1], ['26411021', 1, 1]], $filas[122]['totales'][3]);
	}

	/** A28 A.7: DEIS closed the whole sección, so it has no mark at all. */
	public function testASeccionClosedWholeKeepsItsRows(): void {
		$filas = self::filas(self::official('A')['hojas']['A28'], 'A.7');

		self::assertSame([103, 104, 105, 106, 107, 108], array_keys($filas));
		self::assertSame([true], array_values(array_unique(array_column($filas, 'cerrada'))));
		self::assertSame([['Kinesiólogo/a'], ['TOTAL']], [$filas[103]['niveles'], $filas[108]['niveles']]);
	}

	/** @return array<string, string> serie → the sum of one part of what its 2027 diccionario gives */
	private static function sums(string $part): array {
		$sums = [];
		foreach (['A', 'BM', 'BS', 'D', 'P'] as $serie) {
			$sums[$serie] = hash('sha256', (string)json_encode(self::official($serie)[$part]));
		}

		return $sums;
	}

	/** The labels the metas use, exactly as version 0.7.0 read them. */
	public function testTheLabelsAreTheOnesTheAppAlreadyHad(): void {
		self::assertSame([
			'A' => '2bc2a9441e665a9300895c68394fdae43f72f2caa49483171abe084bbd412ff0',
			'BM' => '6ac2c123c2ec6559221447a564d1b9261d50c427dce8d7c6f6e7a4f1466480f2',
			'BS' => '04749f8f9100871299bbeec6be70339d2bdf22a907c1594f67ec276abc025bc7',
			'D' => 'a719e9132493e3a213e4ffe82e2571f3d78daefc098e0da11feadd584dde7789',
			'P' => 'eb004234631cc79821cce7ae51ee0dafd052bfbb7c249ff44a99f15149eddc68',
		], self::sums('entries'));
	}

	/** #286: 2027's five contradict themselves nowhere, so each hoja is the one #285 read. */
	public function testWhatIsLeftOutOfAFaultyDiccionarioChangesNoHojaOf2027(): void {
		self::assertSame([
			'A' => 'cafa371e99550615a0eb3874e388dc82973a1fcd36ea70fec0a313884db0e944',
			'BM' => '44b3997c07c7f7c33768b4d85077b9ba0d3345f61abb2bb55ac9053cd7eb4d45',
			'BS' => '3122c95789683c23488523a4f32ca8425d85e40c72907ceaf656ec7ab5581877',
			'D' => 'cd0462917f4f55999a0148ebd43d52c61f409bfbd7fd621d2e870897b87d9f08',
			'P' => '88f4a672775a36e2406076d953d36f9626e8ba536781f1470315492dc1a8c960',
		], self::sums('hojas'));
	}

	/** Serie BS of 2018 writes its marks «Col1», «Col 35» and «col99»; its B17 writes none at all. */
	public function testAMarkIsReadHoweverDeisTypedIt(): void {
		['entries' => $entries, 'hojas' => $hojas] = self::official('BS', 2018);

		self::assertSame(['B17', 'B'], array_keys($hojas));
		self::assertCount(2699, $entries);
		self::assertSame([range(1, 36)], array_values(array_unique(array_map(static fn (array $entry): array => array_keys($entry['celdas']), $entries), SORT_REGULAR)));
		self::assertSame(
			['01010001', ['0101101', 'Consulta o control médico integral en atención primaria'], 4],
			[self::rows($hojas['B'])[5]['codigo'], self::rows($hojas['B'])[5]['niveles'], self::rows($hojas['B'])[5]['celdas'][1]],
		);

		self::assertCount(93, $hojas['B']['secciones']);
		self::assertNotContains([], array_column($hojas['B']['secciones'], 'tablas'), 'the códigos «CREADOS 2018» at its foot are no sección');

		$b17 = self::rows($hojas['B17']);
		self::assertCount(380, array_filter(array_column($b17, 'codigo')));
		self::assertSame([[]], array_values(array_unique(array_column($b17, 'celdas'), SORT_REGULAR)));
		self::assertSame(['99000010', 'CONSULTAS Y ATENCION MEDICA', '0101101'], [$b17[11]['codigo'], ...array_slice($b17[11]['niveles'], 0, 2)]);
	}

	/**
	 * From row 1426 on, hoja B of 2021 writes «COL01» 29 columns right of the
	 * first heading, so its marks run past the last one: the figures of those
	 * rows have no name, and the total below them says nothing.
	 */
	public function testARowWhoseMarksRunPastTheLastHeadingNamesNoColumn(): void {
		['entries' => $entries, 'hojas' => $hojas] = self::official('BS', 2021);
		$filas = self::rows($hojas['B']);

		self::assertSame(['01011317', ['Estimulación repetitiva'], range(4, 39)], [$filas[1423]['codigo'], $filas[1423]['niveles'], array_values($filas[1423]['celdas'])]);
		self::assertSame(['01011318', ['1302001', 'Absceso y/o hematomas, oído externo, trat. quir.'], []], [$filas[1426]['codigo'], $filas[1426]['niveles'], $filas[1426]['celdas']]);
		self::assertSame([79, ['TOTAL'], []], [count($filas[1352]['totales'][4]), $filas[1502]['niveles'], $filas[1502]['totales']]);

		$columns = array_count_values(array_map(static fn (array $entry): int => count($entry['columnas']), array_filter($entries, static fn (array $entry): bool => $entry['hoja'] === 'B')));
		self::assertEquals([36 => 1285, 0 => 1388], $columns);
		$label = array_column($entries, null, 'codigo')['01011318'];
		self::assertSame(['1302001 › Absceso y/o hematomas, oído externo, trat. quir.', []], [$label['prestacion'], $label['celdas']], 'the código keeps its own label');
	}

	/** Hoja A25 of 2026 writes «COL04» and «COL05» twice in rows 12 to 17: neither place is the column's. */
	public function testAColumnARowNamesTwiceIsLeftOutOfThatRow(): void {
		['entries' => $entries, 'hojas' => $hojas] = self::official('A', 2026);
		$filas = self::rows($hojas['A25']);
		$others = [1, 2, 3, ...range(6, 25)];

		$codigos = [];
		foreach (range(12, 17) as $row) {
			self::assertSame($others, array_keys($filas[$row]['celdas']), "row $row");
			$codigos[] = $filas[$row]['codigo'];
		}
		self::assertSame(['25100100', '25100300', '25100500', null, '25502201', '25502202'], $codigos);

		$labels = array_column($entries, null, 'codigo');
		self::assertSame($others, array_keys($labels['25100100']['columnas']));
		self::assertSame('RANGO ETARIO Y SEXO › 20-24 años › Hombres', $labels['25100100']['columnas'][6]);
	}

	/** @return array<string, array{array<string, string>, array<string, string>, array<int, int>}> headings, marks → the columns kept */
	public static function shifts(): array {
		return [
			'most of them past the last heading' => [['C' => 'Total', 'D' => 'Hombres'], ['D' => 'COL01', 'E' => 'COL02', 'F' => 'COL03'], []],
			'half of them past it' => [['C' => 'Total'], ['C' => 'COL01', 'D' => 'COL02'], [1 => 3, 2 => 4]],
			'a column with no heading between two' => [['C' => 'Total', 'F' => 'Hombres'], ['C' => 'COL01', 'D' => 'COL02', 'E' => 'COL03', 'F' => 'COL04'], [1 => 3, 2 => 4, 3 => 5, 4 => 6]],
			'a table with no heading over its figures' => [[], ['C' => 'COL01', 'D' => 'COL02', 'E' => 'COL03'], [1 => 3, 2 => 4, 3 => 5]],
		];
	}

	/** @dataProvider shifts */
	public function testARowIsShiftedWhenMostOfItsMarksRunPastTheLastHeading(array $headings, array $marks, array $celdas): void {
		$hoja = self::read(['A03' => [
			1 => ['B' => 'SECCIÓN A: PRIMERA'],
			2 => ['B' => 'PRESTACIÓN'] + $headings,
			3 => ['A' => '02010420', 'B' => 'Evaluación'] + $marks,
		]])['A03'];

		self::assertSame(['02010420', $celdas], [self::rows($hoja)[3]['codigo'], self::rows($hoja)[3]['celdas']]);
	}

	/**
	 * Hoja B of 2017 and 2019 has no mark at all. A row with a código is a
	 * prestación, whatever its text starts with («Sección de nervio…»), and the
	 * códigos listed at the foot with no text are no rows.
	 */
	public function testAHojaWithNoMarkKeepsItsRowsAndNoColumns(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook([
			'B' => [
				1 => ['B' => 'REM-B: ATENCIONES'],
				2 => ['B' => 'CODIGO', 'C' => 'PRESTACION', 'D' => 'TOTAL', 'E' => 'MAI'],
				3 => ['B' => 'CIRUGÍA'],
				4 => ['A' => '01010001', 'B' => '1103001', 'C' => 'Injerto de nervio', 'D' => 0],
				5 => ['A' => '01010002', 'B' => 'Sección de nervio', 'D' => 0],
				6 => ['B' => 'TOTAL', 'D' => ['SUM(D4:D5)', 0]],
				7 => ['B' => 'TRAUMATOLOGÍA'],
				8 => ['A' => '01010003', 'B' => '2104001', 'C' => 'Artrodesis', 'D' => 0],
				10 => ['A' => 'CODIGOS ELIMINADOS'],
				11 => ['A' => '01010689'],
			],
			'B17' => [
				1 => ['B' => 'SECCIÓN A: PRIMERA'],
				2 => ['B' => 'PRESTACIÓN', 'C' => 'Total'],
				3 => ['A' => '17010101', 'B' => 'Consulta', 'C' => 'COL01'],
				4 => ['A' => '17010102', 'B' => 'Sección de nervio'],
			],
		])));
		$secciones = $parsed['hojas']['B']['secciones'];

		self::assertSame(['CIRUGÍA', 'TRAUMATOLOGÍA'], array_column($secciones, 'titulo'));
		self::assertSame([
			4 => ['01010001', ['1103001', 'Injerto de nervio']],
			5 => ['01010002', ['Sección de nervio']],
			6 => [null, ['TOTAL']],
			8 => ['01010003', ['2104001', 'Artrodesis']],
		], array_map(static fn (array $fila): array => [$fila['codigo'], $fila['niveles']], self::rows($parsed['hojas']['B'])));
		self::assertSame([[]], array_values(array_unique(array_column(self::rows($parsed['hojas']['B']), 'celdas'), SORT_REGULAR)));
		self::assertSame([], array_merge(...array_column($secciones[0]['tablas'], 'columnas')));
		self::assertSame(['17010101', '17010102'], array_column(self::filas($parsed['hojas']['B17'], 'A'), 'codigo'), 'nor is it a sección where the others have marks');
		self::assertSame(['17010101'], array_column($parsed['entries'], 'codigo'), 'the metas get no label from it');
	}

	/** P4 of 2019 writes a check over a column: what a formula writes is no heading, merged or not. */
	public function testAFormulaInTheHeaderIsNoHeading(): void {
		$hoja = self::read(['A03' => [
			1 => ['B' => 'SECCIÓN A: PRIMERA'],
			2 => ['B' => 'PRESTACIÓN', 'C' => 'Total', 'D' => ['IF(C4>0,"Error","")', 'Error']],
			3 => ['D' => 'Hombres', 'E' => 'Mujeres'],
			4 => ['A' => '02010420', 'B' => 'Evaluación', 'C' => 'COL01', 'D' => 'COL02', 'E' => 'COL03'],
		]], ['A03' => ['D2:E2']])['A03'];

		self::assertSame([3 => ['Total'], 4 => ['Hombres'], 5 => ['Mujeres']], $hoja['secciones'][0]['tablas'][0]['columnas']);
	}

	/** «COL02» twice in row 4 names no figure, so the total that adds it is blank, and never a part of itself. */
	public function testATotalOverAMarkThatNamesNoColumnHasNoTerms(): void {
		$filas = self::rows(self::invented([
			2 => ['D' => 'Hombres', 'E' => 'Mujeres'],
			3 => ['D' => 'COL02', 'E' => 'COL03'],
			4 => ['A' => '02010421', 'B' => 'Consulta', 'C' => 'COL01', 'D' => 'COL02', 'E' => 'COL02'],
			5 => ['B' => 'TOTAL', 'C' => ['SUM(C3:C4)', 0], 'D' => ['SUM(D3:D4)', 0]],
		])['A03']);

		self::assertSame([1 => 3], $filas[4]['celdas']);
		self::assertSame([3 => [['02010420', 1, 1], ['02010421', 1, 1]], 4 => []], $filas[5]['totales']);
	}

	/** A09 A «TOTAL» adds rows 18 to 20 alone: E21 is SUM(E18:E20). */
	public function testATotalIsWhatItsFormulaSaysAndNoMore(): void {
		$total = self::filas(self::official('A')['hojas']['A09'], 'A')[21];

		self::assertSame([['09611010', 1, 1], ['09611011', 1, 1], ['09611012', 1, 1]], $total['totales'][5]);
	}

	/** A06 A.1: G22 is SUM(G12:G21), and D22 is SUM(E22+F22), each of them a sum of the ages. */
	public function testATotalOfColumnsResolvesToTheirCodigos(): void {
		$total = self::filas(self::official('A')['hojas']['A06'], 'A.1')[22];
		$codigos = ['06020201', '06020208', '06020202', '06020602', '06020206', '06200400', '06904900', '06200500', '06200501', '06905912'];

		self::assertSame(['Controles Salud Mental', 'TOTAL'], $total['niveles']);
		self::assertSame(array_map(static fn (string $codigo): array => [$codigo, 4, 1], $codigos), $total['totales'][7]);
		self::assertEqualsCanonicalizing($codigos, array_values(array_unique(array_column($total['totales'][4], 0))));
	}

	/** P5 A: G21 is +G15+G20, the two subtotals. */
	public function testATotalOfTotalsResolvesToTheirCodigos(): void {
		$filas = self::filas(self::official('P')['hojas']['P5'], 'A');

		self::assertSame(['TOTAL PERSONAS MAYORES EN CONTROL'], $filas[21]['niveles']);
		self::assertSame(
			array_map(static fn (string $codigo): array => [$codigo, 4, 1], ['P5180100', 'P5180200', 'P5300510', 'P5300100', 'P5300200', 'P5300520', 'P5300530']),
			$filas[21]['totales'][7],
		);
	}

	/**
	 * D15 E adds what other secciones distribute (H87 is D13+D18), and takes it
	 * from a balance the diccionario gives no código (O87 is G87-N87).
	 */
	public function testATotalOverAFigureWithNoCodigoHasNoTerms(): void {
		$purita = self::filas(self::official('D')['hojas']['D15'], 'E')[87];

		self::assertSame([['15080014', 1, 1], ['15080016', 1, 1]], $purita['totales'][8]);
		self::assertSame([], $purita['totales'][7], 'Total Disponible');
		self::assertSame([], $purita['totales'][15], 'Saldo mes siguiente');
	}

	/** In a table with no código a blank cell is a figure nobody names (D15 E «Merma»), and so is a mark with no código (B17 A «OTRA EDUCACIÓN DE GRUPO»). */
	public function testATotalOverABlankCellOfATableWithNoCodigoOrAMarkWithNoneHasNoTerms(): void {
		$distribution = self::filas(self::official('D')['hojas']['D15'], 'E');
		foreach ([92, 93, 94] as $row) {
			self::assertSame([[], []], [$distribution[$row]['totales'][14], $distribution[$row]['totales'][15]], "row $row");
		}

		self::assertSame([], self::filas(self::official('BS')['hojas']['B17'], 'A')[53]['totales'][4]);
	}

	public function testATotalWithNoFormulaStaysTheLastRow(): void {
		$filas = self::filas(self::invented([4 => ['B' => 'TOTAL']])['A03'], 'A');

		self::assertSame([3, 4], array_keys($filas));
		self::assertSame([['TOTAL'], []], [$filas[4]['niveles'], $filas[4]['totales']]);
	}

	/** The workbook writes its own checks right of the marks, and between them where no heading names a column. */
	public function testAFormulaOutsideTheTablesColumnsIsNotATotal(): void {
		$right = self::invented([2 => ['E' => 'Control'], 4 => ['B' => 'TOTAL', 'C' => ['SUM(C3:C3)', 0], 'E' => ['C3-C3', 0]]]);
		self::assertSame([3 => [['02010420', 1, 1]]], self::filas($right['A03'], 'A')[4]['totales']);

		$between = self::invented([
			2 => ['E' => 'Hombres'],
			3 => ['E' => 'COL02'],
			4 => ['B' => 'TOTAL', 'C' => ['SUM(C3:C3)', 0], 'D' => ['C3-E3', 0], 'E' => ['SUM(E3:E3)', 0]],
		]);
		self::assertSame([3 => [['02010420', 1, 1]], 5 => [['02010420', 2, 1]]], self::filas($between['A03'], 'A')[4]['totales']);
	}

	/** @return array<string, array{string, list<array{string, int, int}>}> the formula of a total → its terms */
	public static function formulas(): array {
		return [
			'a range' => ['SUM(C3:C4)', [['02010420', 1, 1], ['02010421', 1, 1]]],
			'a difference' => ['C3-C4', [['02010420', 1, 1], ['02010421', 1, -1]]],
			'a sum taken away' => ['C3-SUM(C4,D4)', [['02010420', 1, 1], ['02010421', 1, -1], ['02010421', 2, -1]]],
			'signs inside signs' => ['-(C3-(C4-D4))', [['02010420', 1, -1], ['02010421', 1, 1], ['02010421', 2, -1]]],
			'spaces and an empty argument' => ['SUM( C3 , ,++C4 )', [['02010420', 1, 1], ['02010421', 1, 1]]],
			'the closed list' => ['A05!C3+C3', [['05010101', 1, 1], ['02010420', 1, 1]]],
			'a product' => ['C3*2', []],
			'a number added' => ['C3+1', []],
			'a condition' => ['IF(C3>0,C4,0)', []],
			'text' => ['C3&C4', []],
			'a cell lost' => ['SUM(#REF!)', []],
			'another workbook' => ['[1]A05!C3', []],
			'a hoja that is not there' => ['Z99!C3', []],
			'itself' => ['C3+C5', []],
			'a range with no end' => ['SUM(C3:XFD1048576)', []],
			'a number typed in' => ['C3+D9', []],
			'as many cells and terms as are followed' => ['SUM(A05!C3:C1000001)', [['05010101', 1, 1]]],
			'one more' => ['SUM(A05!C3:C1000002)', []],
		];
	}

	/** @dataProvider formulas */
	public function testAFormulaThatIsNotOnlyCellsAddedAndSubtractedHasNoTerms(string $formula, array $terms): void {
		$hojas = self::invented([
			2 => ['D' => 'Hombres'],
			3 => ['D' => 'COL02'],
			4 => ['A' => '02010421', 'B' => 'Consulta', 'C' => 'COL01', 'D' => 'COL02'],
			5 => ['B' => 'TOTAL', 'C' => [$formula, 0]],
			9 => ['D' => 7],
		]);

		self::assertSame([3 => $terms], self::filas($hojas['A03'], 'A')[5]['totales']);
	}

	/** A03 B.1 of 2027 writes a total with no name; the workbook's checks at its foot are not one. */
	public function testATotalWithNoNameIsARowAndTheChecksBelowTheHojaAreNot(): void {
		$hoja = self::official('A')['hojas']['A03'];
		$unnamed = [];
		foreach ($hoja['secciones'] as $seccion) {
			foreach (array_merge(...array_column($seccion['tablas'], 'filas')) as $fila) {
				if ($fila['niveles'] === []) {
					$unnamed[$fila['fila']] = $fila['totales'];
				}
			}
		}

		self::assertSame([79], array_keys($unnamed));
		self::assertCount(4, $unnamed[79][3]);
	}

	/** What the form writes above its next sección is a row; a note, which holds a «*», is not. */
	public function testAHeadingAboveTheNextSeccionIsARowAndANoteIsNot(): void {
		['P1' => $p1, 'P3' => $p3, 'P6' => $p6] = self::official('P')['hojas'];

		foreach ([[$p6, 70, 'B. ATENCION DE ESPECIALIDADES'], [$p1, 139, 'NIVEL SECUNDARIO']] as [$hoja, $row, $text]) {
			$filas = self::rows($hoja);
			self::assertArrayHasKey($row, $filas, $text);
			self::assertSame([[$text], null, false], [$filas[$row]['niveles'], $filas[$row]['codigo'], $filas[$row]['cerrada']]);
			self::assertGreaterThan($row, max(array_column($hoja['secciones'], 'fila')));
		}
		self::assertSame(47, array_key_last(self::filas($p3, 'A')), 'row 48 is «(*) Incluidos en…»');
		self::assertArrayNotHasKey(92, self::rows($p1), '«* MRS: Menopause Rating Scale»');
		self::assertSame([], array_intersect([43, 81], array_keys(self::rows(self::official('D')['hojas']['D15']))), '«Nota: (*) Información referencial…»');
	}

	/** A01 of 2022 has a note with its «*» inside, above a sección; other hojas write «datos» and «CREADOS 2018» at their foot. */
	public function testANoteIsKnownByItsAsteriskAndNothingBelowTheLastSeccionIsARow(): void {
		$filas = self::rows(self::invented([
			4 => ['B' => 'En Total* se registra el número de controles grupales'],
			5 => ['B' => 'NIVEL SECUNDARIO'],
			6 => ['B' => 'SECCIÓN B: SEGUNDA'],
			7 => ['B' => 'PRESTACIÓN', 'C' => 'Total'],
			8 => ['A' => '02010421', 'B' => 'Consulta', 'C' => 'COL01'],
			9 => ['B' => 'datos'],
			10 => ['B' => 'CREADOS 2018'],
		])['A03']);

		self::assertSame([3, 5, 8], array_keys($filas));
		self::assertSame(['NIVEL SECUNDARIO'], $filas[5]['niveles']);
	}

	/** The labels keep a código's first row (DictionaryParserTest); its second stays in its place with none. */
	public function testACodigoListedTwiceIsItsFirstRows(): void {
		$hoja = DictionaryParser::parse(XlsxReader::open(XlsxFixture::dictionary()))['hojas']['A03'];
		$filas = self::filas($hoja, 'A');

		self::assertSame(['REM-A03. HOJA DE PRUEBA', '02010420', null], [$hoja['titulo'], $filas[12]['codigo'], $filas[17]['codigo']]);
		self::assertSame([['Controles de fin de semana', 'Repetida'], [1 => 4]], [$filas[17]['niveles'], $filas[17]['celdas']]);
	}
}
