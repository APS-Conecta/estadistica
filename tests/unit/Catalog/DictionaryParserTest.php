<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Catalog;

use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Form\FormVersions;
use OCA\Estadistica\Rem\LocalRange;
use OCA\Estadistica\Rem\ZipDirectory;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\TestCase;

/**
 * The DICCIONARIO CODIGOS rules, over XlsxFixture::dictionary(), a workbook
 * of DEIS's shape with invented labels (acceptance a2, a6). The rules
 * themselves were measured against the 2017–2026 dictionaries (design,
 * 2026-09-28), which never ship.
 */
class DictionaryParserTest extends TestCase {
	protected function tearDown(): void {
		XlsxFixture::cleanup();
		ZipFixture::cleanup();
	}

	/** @return array<string, array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<int, string>}> the fixture's entries by código */
	private static function entries(): array {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::dictionary()));

		return array_column($parsed['entries'], null, 'codigo');
	}

	/** @return array<string, array{string, ?string}> */
	public static function memberNames(): array {
		return [
			'2026' => ['Diccionarios/DICCIONARIO CODIGOS SA_26_V1.2.xlsm', 'A'],
			'2026 P' => ['Diccionarios/DICCIONARIO CODIGOS SP_26_V1.2.xlsm', 'P'],
			'2023' => ['Diccionarios/DICCIONARIO CODIGOS SA_23_V1.4.xlsm', 'A'],
			'2020, .xlsx' => ['DICCIONARIOS/SA_20_V1.2-CODIGOS.xlsx', 'A'],
			'2020 P' => ['DICCIONARIOS/SP_20_V1.0 CODIGOS.xlsm', 'P'],
			'2017' => ['DICCIONARIOS/SA-17_V1.5_CODIGOS.xlsm', 'A'],
			'SBS' => ['Diccionarios/DICCIONARIO CODIGOS SBS_26_V1.1.xlsm', 'BS'],
			'SBM' => ['Diccionarios/DICCIONARIO CODIGO SBM_23_V1.3.xlsm', 'BM'],
			'SD' => ['Diccionarios/DICCIONARIO CODIGOS SD_26_V1.0.xlsm', 'D'],
			'BM 2017' => ['DICCIONARIOS/BM-17_V1.2 CODIGOS.xlsm', 'BM'],
			'BIFF, 2016' => ['SERIE_REM_2016/DICCIONARIOS/SA_16_V1.2-CODIGOS.xls', null],
			'outside the folder' => ['SA_26_V1.2.xlsm', null],
		];
	}

	/** @dataProvider memberNames */
	public function testTheDictionaryIsFoundUnderEveryNameDeisHasUsedAndNoOther(string $name, ?string $serie): void {
		$zip = ZipDirectory::read(new LocalRange(ZipFixture::zip([$name => 'x', 'Datos/SerieA2026.csv' => 'a'])));

		foreach (FormVersions::SERIES as $asked) {
			$member = DictionaryParser::member($zip, $asked);
			self::assertSame($asked === $serie ? $name : null, $member['name'] ?? null, "Serie $asked");
		}
	}

	public function testTwoDictionariesOfOneSerieAreRefusedRatherThanGuessedBetween(): void {
		$zip = ZipDirectory::read(new LocalRange(ZipFixture::zip([
			'Diccionarios/DICCIONARIO CODIGOS SA_26_V1.2.xlsm' => 'x',
			'Diccionarios/DICCIONARIO CODIGOS SA_26_V1.3.xlsm' => 'x',
		])));

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('más de un diccionario de la Serie A');

		DictionaryParser::member($zip, 'A');
	}

	public function testEachCodigoReadsItsHojaSeccionPrestacionAndColumns(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::dictionary()));

		self::assertSame(['A03' => 'REM-A03. HOJA DE PRUEBA'], $parsed['hojas'], 'NOMBRE and Control are not hojas');
		self::assertSame(['02010420', '03500366', '06900300', '03500400'], array_column($parsed['entries'], 'codigo'), 'in the planilla\'s order');
		self::assertSame([
			'codigo' => '02010420',
			'hoja' => 'A03',
			'seccion' => 'SECCIÓN A: PRIMERA SECCIÓN',
			'prestacion' => 'Evaluación › Normal',
			'columnas' => [
				1 => 'TOTAL › Ambos sexos',
				2 => 'TOTAL › Hombres',
				3 => 'TOTAL › Mujeres',
				4 => 'POR EDAD › Menos de 1 año › Hombres',
				5 => 'POR EDAD › Menos de 1 año › Mujeres',
				6 => 'POR EDAD › 1 año › Hombres',
				7 => 'POR EDAD › 1 año › Mujeres',
			],
			// Where its figures sit, D12 to J12: the layout a planilla is read through.
			'fila' => 12,
			'celdas' => [1 => 4, 2 => 5, 3 => 6, 4 => 7, 5 => 8, 6 => 9, 7 => 10],
		], $parsed['entries'][0]);
	}

	public function testALabelMergedDownBelongsToEveryRowItSpans(): void {
		self::assertSame('Evaluación › Alterada', self::entries()['03500366']['prestacion']);
	}

	public function testAGroupRowNamesTheRowsBelowItAndATotalRowIsNotOne(): void {
		$consulta = self::entries()['06900300'];

		self::assertSame('Controles de fin de semana › Consulta', $consulta['prestacion']);
		self::assertSame([1 => 'TOTAL › Ambos sexos', 2 => 'TOTAL › Hombres'], $consulta['columnas'], 'the section\'s header still holds below the group');
	}

	public function testACodigoTypedAsANumberGetsItsLeadingZeroBack(): void {
		self::assertArrayHasKey('06900300', self::entries());
	}

	public function testACodigoListedTwiceKeepsItsFirstRow(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::dictionary()));

		self::assertSame(1, $parsed['duplicates']);
		self::assertSame('Evaluación › Normal', self::entries()['02010420']['prestacion']);
	}

	public function testANewSectionReadsItsOwnHeaderAndMarkers(): void {
		self::assertSame(
			['codigo' => '03500400', 'hoja' => 'A03', 'seccion' => 'SECCIÓN B: SEGUNDA SECCIÓN', 'prestacion' => 'Visita', 'columnas' => [1 => 'Realizadas'], 'fila' => 21, 'celdas' => [1 => 3]],
			self::entries()['03500400'],
		);
	}

	public function testAnEliminatedCodigoIsNotALabel(): void {
		self::assertArrayNotHasKey('09999999', self::entries(), 'listed under CODIGOS ELIMINADOS, with no column');
	}

	/**
	 * SA A04 §D's shape: a group row just above a section's first data row
	 * names those rows (it is not a header, having no text over the markers),
	 * a group row between blocks names the next block, and a «Total» row
	 * ends the group rather than naming what follows it.
	 */
	public function testGroupRowsAboveTheFirstRowsAndBetweenBlocksNameThemAndATotalRowEndsAGroup(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook(['A04' => [
			2 => ['B' => 'SECCIÓN D: SECCIÓN DE PRUEBA'],
			3 => ['B' => 'TIPO JORNADA', 'C' => 'TOTAL'],
			4 => ['C' => 'Ambos sexos', 'D' => 'Hombres'],
			5 => ['B' => 'Jornada continua', 'C' => 0, 'D' => 0],
			6 => ['A' => '04021101', 'B' => 'Consulta', 'C' => 'COL01', 'D' => 'COL02'],
			7 => ['B' => 'Fin de semana', 'C' => 0, 'D' => 0],
			8 => ['A' => '04021102', 'B' => 'Consulta', 'C' => 'COL01', 'D' => 'COL02'],
			9 => ['B' => 'Total', 'C' => 0],
			10 => ['A' => '04021103', 'B' => 'Otra consulta', 'C' => 'COL01'],
		]], ['A04' => ['C3:D3']])));
		$entries = array_column($parsed['entries'], null, 'codigo');

		self::assertSame('Jornada continua › Consulta', $entries['04021101']['prestacion']);
		self::assertSame([1 => 'TOTAL › Ambos sexos', 2 => 'TOTAL › Hombres'], $entries['04021101']['columnas'], 'the group row is not part of the header');
		self::assertSame('Fin de semana › Consulta', $entries['04021102']['prestacion'], 'the two consultas stay apart');
		self::assertSame('Otra consulta', $entries['04021103']['prestacion'], 'a Total row names nothing below it');
	}

	/**
	 * SP 2020's P6: after a block of rows, text over the markers' own columns
	 * is a header for the rows below it, which may have more columns.
	 */
	public function testTextOverTheMarkersColumnsIsANewHeaderForTheRowsBelow(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook(['P6' => [
			2 => ['B' => 'SECCION A.3: SECCIÓN DE PRUEBA'],
			3 => ['B' => 'CONCEPTO', 'D' => 'TOTAL'],
			4 => ['A' => 'P6230300', 'B' => 'Primera', 'D' => 'COL01'],
			5 => ['B' => 'B. OTRA PARTE'],
			6 => ['B' => 'CONCEPTO', 'D' => 'T O T A L', 'E' => 'Gestantes'],
			7 => ['A' => 'P6223090', 'B' => 'Segunda', 'D' => 'COL01', 'E' => 'COL02'],
		]])));

		self::assertSame([1 => 'TOTAL'], $parsed['entries'][0]['columnas']);
		self::assertSame([1 => 'T O T A L', 2 => 'Gestantes'], $parsed['entries'][1]['columnas']);
		self::assertSame('Segunda', $parsed['entries'][1]['prestacion'], 'the new header starts over: no group carries across it');
	}

	/**
	 * The official 2027 diccionarios (tests/fixtures/dicc27, DEIS's files
	 * unchanged, checked by SHA256SUMS).
	 *
	 * @return array<string, list<array{codigo: string, hoja: string, seccion: string, prestacion: string, fila: int}>> serie → entries
	 */
	private static function official(string ...$series): array {
		$directory = __DIR__ . '/../../fixtures/dicc27';
		$sums = [];
		foreach (file("$directory/SHA256SUMS", FILE_IGNORE_NEW_LINES) as $line) {
			[$sum, $name] = explode('  ', $line, 2);
			$sums[$name] = $sum;
		}

		$entries = [];
		foreach ($series as $serie) {
			$name = "DICCIONARIO CODIGOS S{$serie}_27_V1.0.xlsm";
			self::assertSame($sums[$name], hash_file('sha256', "$directory/$name"), "$name is DEIS's file");
			$entries[$serie] = DictionaryParser::parse(XlsxReader::open("$directory/$name"))['entries'];
		}

		return $entries;
	}

	/** @param array{hoja: string, seccion: string, prestacion: string} $entry what Consultar names a row by */
	private static function label(array $entry): string {
		return "{$entry['hoja']} | {$entry['seccion']} | {$entry['prestacion']}";
	}

	public function testTheSixIndexRowsOfA09HaveSixNames(): void {
		$entries = array_column(self::official('A')['A'], null, 'codigo');

		$names = [];
		foreach (['09611010' => 0, '09611011' => 1, '09611012' => 2, '09611013' => 0, '09611014' => 1, '09611015' => 2] as $codigo => $indice) {
			self::assertStringEndsWith("según código › $indice", $entries[$codigo]['prestacion']);
			$names[] = self::label($entries[$codigo]);
		}
		self::assertCount(6, array_unique($names));
	}

	public function testNoTwoCodigosOfAAndPShareANameAndOnlyTheIndexRowsCarryANumber(): void {
		$entries = array_merge(...array_values(self::official('A', 'P')));
		$names = array_map(self::label(...), $entries);
		$numbered = array_column(array_filter(
			$entries,
			static fn (array $entry): bool => array_filter(explode(DictionaryParser::SEPARATOR, $entry['prestacion']), is_numeric(...)) !== [],
		), 'codigo');

		self::assertSame([], array_diff_assoc($names, array_unique($names)));
		// The planilla's own index rows; a «Total» row's formula zeros are none of them.
		self::assertEqualsCanonicalizing(['09220100', '09600305', '09600100', '09611010', '09611011', '09611012', '09611013', '09611014', '09611015'], $numbered);
	}

	public function testEveryCodigoOfBmBsAndDHasAHojaAndAName(): void {
		$series = self::official('BM', 'BS', 'D');

		$hojas = [];
		foreach ($series as $serie => $entries) {
			$codigos = array_column($entries, 'codigo');
			$names = array_map(self::label(...), $entries);
			$hojas[$serie] = array_count_values(array_column($entries, 'hoja'));

			self::assertSame([], array_diff_assoc($codigos, array_unique($codigos)), "Serie $serie repeats no código");
			self::assertSame([], array_diff_assoc($names, array_unique($names)), "Serie $serie repeats no name");
			self::assertNotContains('', array_column($entries, 'prestacion'), "Serie $serie");
			self::assertNotContains('', array_column($entries, 'seccion'), "Serie $serie");
		}
		// Each hoja's rows with a código in column A and a «COL01», counted in the workbooks.
		self::assertSame(['BM' => ['BM18' => 35, 'BM18A' => 140], 'BS' => ['B' => 2905, 'B17' => 136], 'D' => ['D15' => 38, 'D16' => 15]], $hojas);
	}

	public function testAGroupDoesNotCarryOverToTheNextOne(): void {
		$series = self::official('BM', 'BS');
		$labels = static fn (string $serie, string $hoja, int $first, int $last): array => array_column(array_filter(
			$series[$serie],
			static fn (array $entry): bool => $entry['hoja'] === $hoja && $entry['fila'] >= $first && $entry['fila'] <= $last,
		), 'prestacion', 'fila');

		self::assertSame([
			34 => 'Ecografía de seguimiento DIU (Regulación de la Fertilidad) › Médico/a',
			35 => 'Ecografía de seguimiento DIU (Regulación de la Fertilidad) › Matrón/a',
			36 => 'Ecografía Transvaginal (control de Climaterio y Ginecológico) › Médico/a',
			37 => 'Ecografía Transvaginal (control de Climaterio y Ginecológico) › Matrón/a',
		], $labels('BM', 'BM18', 34, 37));
		self::assertSame([
			97 => 'IX › Orina',
			99 => 'I. a) › Ex. Radiológicos Simples',
			100 => 'I. b) › Ex. Radiológicos Complejos',
			101 => 'II. › Tomografía Axial Comp.',
			103 => 'III › Ultrasonografía › Ecotomografias ( Sin Ecografía Obstetr. Y Abdominal )',
			104 => 'III › Ultrasonografía › Ecografías Obstétricas',
			105 => 'III › Ultrasonografía › Ecotomografias abdominal',
			106 => 'IV › Resonancia Magnética',
			107 => 'Otros Exámenes de Imágenes',
			108 => 'Toma de Muestras',
			109 => 'Exámenes Anatomía Patológica',
		], $labels('BS', 'B17', 97, 111));
		// A prestación with no «COLnn» (hoja B row 1532; BM18A rows 151 and 152) names no group.
		self::assertSame([
			153 => 'NEUMOLOGÍA › 1707004 › Test de provocacion con ejercicio',
			154 => 'NEUMOLOGÍA › 1707030 › Aerosolterapia (Nebulización)',
			155 => 'NEUMOLOGÍA › 0106006 › Oxigenoterapia domiciliaria (pacientes oxígeno dependientes)',
			156 => 'NEUMOLOGÍA › 0106020 › Administración oxigeno',
			157 => 'NEUMOLOGÍA › 0106021 › Aspiración secreciones',
		], $labels('BM', 'BM18A', 153, 157));
		self::assertSame([
			1533 => '1303011 › Rehabilitación Integral de Fonoaudiólogo',
			1534 => '1308010 › Telerehabilitación: Evaluación Integral de Fonoaudiólogo',
			1535 => '1308011 › Telerehabilitación: Rehabilitación Integral de Fonoaudiólogo',
		], $labels('BS', 'B', 1533, 1535));
	}

	/** Hoja B writes no «SECCIÓN»: the row that opens a block after a «Total» row is its section. */
	public function testHojaBsBlockTitlesAreItsSections(): void {
		$rows = array_column(array_filter(self::official('BS')['BS'], static fn (array $entry): bool => $entry['hoja'] === 'B'), null, 'fila');
		$pet = 'MEDICINA NUCLEAR: A.- PROCEDIMIENTOS DIAGNOSTICOS. 11.- EXAMEN Y ESTUDIO PET-CT';

		self::assertSame('ATENCIÓN ABIERTA: CONSULTAS Y ATENCIÓN MEDICA', $rows[12]['seccion'], 'the first, right under the header');
		self::assertSame($pet, $rows[999]['seccion'], 'after a «Total» row that carries markers and no código');
		self::assertSame('OTRAS PRESTACIONES ODONTOLÓGICAS', $rows[2913]['seccion']);
		self::assertStringStartsWith('Odontología general › ', $rows[2913]['prestacion'], 'a row that names others inside a section is a group');
	}

	/** SA 2026 A21 row 143: a 0 sits in the «TOTAL» column of a data row, left of the first marker. */
	public function testANumberUnderATotalHeadingIsNotPartOfTheLabel(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook(['A21' => [
			1 => ['B' => 'SECCIÓN J: PRIMERA'],
			2 => ['B' => 'INTERVENCIONES', 'D' => 'TOTAL (Ambos sexos)', 'E' => 'Hombres'],
			3 => ['A' => '21900249', 'B' => 'Terapia', 'C' => 1, 'D' => 0, 'E' => 'COL01'],
		]])));

		self::assertSame('Terapia › 1', $parsed['entries'][0]['prestacion']);
	}

	/** One hoja, one section: a header row, then $rows. */
	private static function hoja(array $rows): array {
		return [1 => ['B' => 'SECCIÓN A: PRIMERA'], 2 => ['B' => 'PRESTACIÓN', 'D' => 'Total'], ...$rows];
	}

	/**
	 * A row with markers whose column A holds something that is not a código
	 * is counted rather than dropped unseen. A row with no código at all is
	 * DEIS's «reports nothing» row, and is not counted.
	 */
	public function testARowWhoseCodigoCannotBeReadIsCounted(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook(['A03' => self::hoja([
			3 => ['A' => '02010420', 'B' => 'Evaluación', 'D' => 'COL01'],
			4 => ['A' => '0201-0421', 'B' => 'Mal escrito', 'D' => 'COL01'],
			5 => ['B' => 'Sin código', 'D' => 'COL01'],
		])])));

		self::assertSame(['02010420'], array_column($parsed['entries'], 'codigo'));
		self::assertSame(1, $parsed['unreadable']);
	}

	/**
	 * estadistica_code.hoja holds 16 characters. A sheet named like a hoja
	 * but longer is skipped and counted, so its códigos read «sin
	 * descripción» instead of the whole dictionary failing at the INSERT.
	 */
	public function testAHojaNameTooLongToStoreIsSkippedAndCounted(): void {
		$parsed = DictionaryParser::parse(XlsxReader::open(XlsxFixture::workbook([
			'A03' => self::hoja([3 => ['A' => '02010420', 'B' => 'Evaluación', 'D' => 'COL01']]),
			'A04 versión anterior' => self::hoja([3 => ['A' => '03500366', 'B' => 'Consulta', 'D' => 'COL01']]),
		])));

		self::assertSame(['A03'], array_values(array_unique(array_column($parsed['entries'], 'hoja'))));
		self::assertSame(['A03'], array_keys($parsed['hojas']));
		self::assertSame(1, $parsed['skippedSheets']);
	}

	public function testAWorkbookWithoutCodigosIsRefusedInSpanish(): void {
		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('no tiene la forma de un DICCIONARIO CODIGOS');

		DictionaryParser::parse(XlsxReader::open(XlsxFixture::register([XlsxFixture::establishment(900001)])));
	}
}
