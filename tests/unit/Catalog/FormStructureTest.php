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
 * Each hoja as the form draws it, read from DEIS's own 2027 diccionarios, and
 * from invented hojas for what those five do not show. Rows, códigos and
 * columns are the ones a person reads in the workbook.
 */
class FormStructureTest extends TestCase {
	/** @var array<string, array{entries: list<array>, hojas: array<string, array>}> serie → what the parser read */
	private static array $read = [];

	protected function tearDown(): void {
		XlsxFixture::cleanup();
	}

	/** @return array{entries: list<array>, hojas: array<string, array>} */
	private static function official(string $serie): array {
		return self::$read[$serie] ??= DictionaryParser::parse(XlsxReader::open(XlsxFixture::official($serie)));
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
		$hoja = self::read(['A03' => [
			1 => ['B' => $typed],
			2 => ['B' => 'PRESTACIÓN', 'C' => 'Total'],
			3 => ['A' => '02010420', 'B' => 'Evaluación', 'C' => 'COL01'],
		]])['A03'];

		self::assertSame([$letra, $titulo], [$hoja['secciones'][0]['letra'], $hoja['secciones'][0]['titulo']]);
		self::assertSame('', $hoja['titulo'], 'a hoja that writes no title has none');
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

	/** A28 A.7: DEIS closed the whole sección, so it has no mark at all. */
	public function testASeccionClosedWholeKeepsItsRows(): void {
		$filas = self::filas(self::official('A')['hojas']['A28'], 'A.7');

		self::assertSame([103, 104, 105, 106, 107, 108], array_keys($filas));
		self::assertSame([true], array_values(array_unique(array_column($filas, 'cerrada'))));
		self::assertSame([['Kinesiólogo/a'], ['TOTAL']], [$filas[103]['niveles'], $filas[108]['niveles']]);
	}

	/** The labels the metas use, exactly as version 0.7.0 read them. */
	public function testTheLabelsAreTheOnesTheAppAlreadyHad(): void {
		$sums = [];
		foreach (['A', 'BM', 'BS', 'D', 'P'] as $serie) {
			$sums[$serie] = hash('sha256', (string)json_encode(self::official($serie)['entries']));
		}

		self::assertSame([
			'A' => '2bc2a9441e665a9300895c68394fdae43f72f2caa49483171abe084bbd412ff0',
			'BM' => '6ac2c123c2ec6559221447a564d1b9261d50c427dce8d7c6f6e7a4f1466480f2',
			'BS' => '04749f8f9100871299bbeec6be70339d2bdf22a907c1594f67ec276abc025bc7',
			'D' => 'a719e9132493e3a213e4ffe82e2571f3d78daefc098e0da11feadd584dde7789',
			'P' => 'eb004234631cc79821cce7ae51ee0dafd052bfbb7c249ff44a99f15149eddc68',
		], $sums);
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
		];
	}

	/** @dataProvider formulas */
	public function testAFormulaThatIsNotOnlyCellsAddedAndSubtractedHasNoTerms(string $formula, array $terms): void {
		$hojas = self::read([
			'A03' => [
				1 => ['B' => 'SECCIÓN A: PRIMERA'],
				2 => ['B' => 'PRESTACIÓN', 'C' => 'Total', 'D' => 'Hombres'],
				3 => ['A' => '02010420', 'B' => 'Evaluación', 'C' => 'COL01', 'D' => 'COL02'],
				4 => ['A' => '02010421', 'B' => 'Consulta', 'C' => 'COL01', 'D' => 'COL02'],
				5 => ['B' => 'TOTAL', 'C' => [$formula, 0]],
				9 => ['D' => 7],
			],
			'A05' => [
				1 => ['B' => 'SECCIÓN A: SEGUNDA'],
				2 => ['B' => 'PRESTACIÓN', 'C' => 'Total'],
				3 => ['A' => '05010101', 'B' => 'Ingreso', 'C' => 'COL01'],
			],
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

	public function testANoteBelowTheLastRowIsNotARow(): void {
		$filas = self::filas(self::official('P')['hojas']['P3'], 'A');

		self::assertSame(47, array_key_last($filas), 'row 48 is «(*) Incluidos en…»');
	}

	/** The labels keep a código's first row (DictionaryParserTest); its second stays in its place with none. */
	public function testACodigoListedTwiceIsItsFirstRows(): void {
		$hoja = DictionaryParser::parse(XlsxReader::open(XlsxFixture::dictionary()))['hojas']['A03'];
		$filas = self::filas($hoja, 'A');

		self::assertSame(['REM-A03. HOJA DE PRUEBA', '02010420', null], [$hoja['titulo'], $filas[12]['codigo'], $filas[17]['codigo']]);
		self::assertSame([['Controles de fin de semana', 'Repetida'], [1 => 4]], [$filas[17]['niveles'], $filas[17]['celdas']]);
	}
}
