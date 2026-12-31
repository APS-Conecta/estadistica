<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Xlsx;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Tests\Unit\Rem\ZipFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/** The stdlib workbook reader, over generated workbooks. */
class XlsxReaderTest extends TestCase {
	private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

	protected function tearDown(): void {
		XlsxFixture::cleanup();
		ZipFixture::cleanup();
	}

	/**
	 * A one-sheet workbook of these raw parts: for the cell forms a writer
	 * chooses (inline strings, formulas, errors, rich text).
	 *
	 * @param array<string, string> $extra
	 */
	private static function raw(string $sheetData, string $strings = '', string $target = 'worksheets/sheet1.xml', array $extra = []): string {
		return XlsxFixture::raw([
			'xl/workbook.xml' => '<workbook xmlns="' . self::MAIN . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Hoja" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="x" Target="' . $target . '"/></Relationships>',
			'xl/worksheets/sheet1.xml' => '<worksheet xmlns="' . self::MAIN . '"><sheetData>' . $sheetData . '</sheetData></worksheet>',
			...($strings === '' ? [] : ['xl/sharedStrings.xml' => '<sst xmlns="' . self::MAIN . '">' . $strings . '</sst>']),
			...$extra,
		]);
	}

	/** @return array<int, array<int, string>> */
	private static function rows(string $path, string $sheet = 'Hoja'): array {
		return iterator_to_array(XlsxReader::open($path)->rows($sheet));
	}

	public function testSheetsComeInWorkbookOrder(): void {
		$xlsx = XlsxReader::open(XlsxFixture::workbook(['Zeta' => [1 => ['A' => 'z']], 'Alfa' => [1 => ['A' => 'a']]]));

		self::assertSame(['Zeta', 'Alfa'], $xlsx->sheets());
	}

	public function testEveryCellFormReadsAsItsText(): void {
		$path = self::raw(
			'<row r="3">'
			. '<c r="A3" t="s"><v>0</v></c>'
			. '<c r="B3"><v>200658</v></c>'
			. '<c r="C3" t="inlineStr"><is><t>en línea</t></is></c>'
			. '<c r="D3" t="str"><f>A1&amp;B1</f><v>fórmula</v></c>'
			. '<c r="E3" t="b"><v>1</v></c>'
			. '<c r="F3"><v>-20.219150979999998</v></c>'
			. '</row>',
			'<si><t>compartida</t></si>',
		);

		self::assertSame(
			[3 => [1 => 'compartida', 2 => '200658', 3 => 'en línea', 4 => 'fórmula', 5 => '1', 6 => '-20.219150979999998']],
			self::rows($path),
		);
	}

	public function testRichTextJoinsItsRunsAndLeavesOutThePhoneticGuide(): void {
		$path = self::raw(
			'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>',
			'<si><r><t>Menor </t></r><r><t>de 15 años</t></r><rPh sb="0" eb="1"><t>guía</t></rPh></si><si/>',
		);

		self::assertSame([1 => [1 => 'Menor de 15 años', 2 => '']], self::rows($path));
	}

	public function testAnErrorCellAndAnEmptyCellReadAsNothing(): void {
		$path = self::raw('<row r="1"><c r="A1" t="e"><v>#VALUE!</v></c><c r="B1" s="4"/><c r="C1"><v>7</v></c></row><row r="2"/>');

		self::assertSame([1 => [3 => '7']], self::rows($path));
	}

	public function testACellWithoutAReferenceTakesTheNextColumnAndARowWithoutOneTheNextRow(): void {
		$path = self::raw('<row r="4"><c r="C4"><v>1</v></c><c><v>2</v></c></row><row><c><v>3</v></c></row>');

		self::assertSame([4 => [3 => '1', 4 => '2'], 5 => [1 => '3']], self::rows($path));
	}

	public function testMergedRangesAreRowsAndColumns(): void {
		$xlsx = XlsxReader::open(XlsxFixture::workbook(['Hoja' => [9 => ['B' => 'MÉTODOS']]], ['Hoja' => ['B9:C10', 'E9:Q9', 'AA3:AB4']]));

		self::assertSame([[9, 2, 10, 3], [9, 5, 9, 17], [3, 27, 4, 28]], $xlsx->merges('Hoja'));
	}

	/** @return array<string, array{string, bool}> a fill as Excel writes it, and whether it is grey */
	public static function fills(): array {
		return [
			'white made darker' => ['<patternFill patternType="solid"><fgColor theme="0" tint="-0.249977111117893"/><bgColor indexed="64"/></patternFill>', true],
			'the other background made darker' => ['<patternFill patternType="solid"><fgColor theme="2" tint="-9.9978637043366805E-2"/></patternFill>', true],
			'a grey written whole' => ['<patternFill patternType="solid"><fgColor rgb="FFBFBFBF"/></patternFill>', true],
			'white' => ['<patternFill patternType="solid"><fgColor theme="0"/></patternFill>', false],
			'white written whole' => ['<patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/></patternFill>', false],
			'yellow' => ['<patternFill patternType="solid"><fgColor rgb="FFFFFFCC"/></patternFill>', false],
			'an accent made darker' => ['<patternFill patternType="solid"><fgColor theme="4" tint="-0.249977111117893"/></patternFill>', false],
			'a colour of the old palette' => ['<patternFill patternType="solid"><fgColor indexed="22"/></patternFill>', false],
			'no fill' => ['<patternFill patternType="none"/>', false],
		];
	}

	/** @dataProvider fills */
	public function testACellFilledWithGreyIsShaded(string $fill, bool $isGrey): void {
		$path = self::raw(
			'<row r="3"><c r="B3" s="1" t="inlineStr"><is><t>Asperger</t></is></c><c s="1"/><c s="0"/><c/></row>',
			extra: ['xl/styles.xml' => '<styleSheet xmlns="' . self::MAIN . '"><fills count="2"><fill><patternFill patternType="none"/></fill><fill>' . $fill . '</fill></fills><cellXfs count="2"><xf fillId="0"/><xf fillId="1"/></cellXfs></styleSheet>'],
		);

		self::assertSame($isGrey ? [3 => [2 => true, 3 => true]] : [], XlsxReader::open($path)->shaded('Hoja'));
	}

	public function testAWorkbookWithNoStylesShadesNothing(): void {
		self::assertSame([], XlsxReader::open(self::raw('<row r="1"><c r="A1" s="1"><v>5</v></c></row>'))->shaded('Hoja'));
	}

	public function testAnAbsoluteTargetIsFound(): void {
		self::assertSame([1 => [1 => '5']], self::rows(self::raw('<row r="1"><c r="A1"><v>5</v></c></row>', target: '/xl/worksheets/sheet1.xml')));
	}

	public function testAnEntityIsNeverExpanded(): void {
		$secret = (string)tempnam(sys_get_temp_dir(), 'estadistica-secret-');
		file_put_contents($secret, 'SECRETO');
		try {
			$path = XlsxFixture::raw([
				'xl/workbook.xml' => '<workbook xmlns="' . self::MAIN . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Hoja" sheetId="1" r:id="rId1"/></sheets></workbook>',
				'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="x" Target="worksheets/sheet1.xml"/></Relationships>',
				'xl/worksheets/sheet1.xml' => '<worksheet xmlns="' . self::MAIN . '"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c></row></sheetData></worksheet>',
				'xl/sharedStrings.xml' => '<?xml version="1.0"?><!DOCTYPE sst [<!ENTITY x SYSTEM "file://' . $secret . '">]><sst xmlns="' . self::MAIN . '"><si><t>a&x;b</t></si></sst>',
			]);

			// Parsed, and the entity left unexpanded: not the file's content.
			self::assertSame([1 => [1 => 'ab']], self::rows($path));
		} finally {
			unlink($secret);
		}
	}

	/** @return array<string, array{string}> */
	public static function notAWorkbook(): array {
		return [
			'a text file' => ['text'],
			'a zip without a workbook' => ['zip'],
		];
	}

	/** @dataProvider notAWorkbook */
	public function testSomethingThatIsNotAWorkbookIsRefusedInSpanish(string $kind): void {
		$path = $kind === 'text' ? ZipFixture::file('esto no es una planilla') : ZipFixture::zip(['SerieA2099.csv' => ZipFixture::header()]);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('no es una planilla Excel');

		XlsxReader::open($path);
	}

	/** @return array<string, array{string, float}> a part of the workbook, and the share of its size its zip declares */
	public static function partsPastTheirSize(): array {
		return [
			'the sheet' => ['xl/worksheets/sheet2.xml', 0.5],
			'the shared strings' => ['xl/sharedStrings.xml', 0.5],
			'the workbook part, declared empty' => ['xl/workbook.xml', 0],
			'a sheet nobody reads' => ['xl/worksheets/sheet1.xml', 0.5],
		];
	}

	/** @dataProvider partsPastTheirSize */
	public function testAPartThatInflatesPastItsDeclaredSizeIsRefused(string $part, float $share): void {
		$path = XlsxFixture::declaring(self::twoSheets(), $part, $share);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('El archivo no es una planilla Excel (.xlsx).');
		XlsxReader::open($path);
	}

	public function testASheetUnderAPasswordIsRefused(): void {
		$path = self::twoSheets();
		$zip = new ZipArchive();
		$zip->open($path);
		self::assertTrue($zip->setEncryptionName('xl/worksheets/sheet2.xml', ZipArchive::EM_AES_256, 'clave'));
		$zip->close();

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('El archivo no es una planilla Excel (.xlsx).');
		self::rows($path, 'Controles');
	}

	private static function twoSheets(): string {
		return XlsxFixture::workbook(['Portada' => [1 => ['A' => 'Mes']], 'Controles' => [1 => ['A' => 'Mes', 'B' => 'Sector'], 2 => ['A' => 71604, 'B' => 'Norte']]]);
	}

	/** twoSheets(), its second sheet padded until the parts inflate to $bytes. */
	private static function inflatingTo(int $bytes): string {
		$path = self::twoSheets();
		$sheet = (string)tempnam(sys_get_temp_dir(), 'estadistica-sheet-');
		$zip = new ZipArchive();
		$zip->open($path);
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$bytes -= $zip->statIndex($i)['size'];
		}
		[$head, $rows] = explode('<sheetData>', (string)$zip->getFromName('xl/worksheets/sheet2.xml'));
		$target = fopen($sheet, 'wb');
		fwrite($target, $head . '<sheetData>');
		for (; $bytes > 0; $bytes -= $pad) {
			$pad = min($bytes, 1024 * 1024);
			fwrite($target, str_pad('<row/>', $pad));
		}
		fwrite($target, $rows);
		fclose($target);
		$zip->addFile($sheet, 'xl/worksheets/sheet2.xml');
		$zip->close();
		unlink($sheet);

		return $path;
	}

	public function testAWorkbookThatInflatesTo256MbIsReadInLittleMemory(): void {
		$path = self::inflatingTo(256 * 1024 * 1024);
		memory_reset_peak_usage();
		$before = memory_get_usage();
		$read = 0;
		foreach (XlsxReader::open($path)->rows('Controles') as $row) {
			$read += count($row);
		}

		self::assertSame(4, $read);
		self::assertLessThan(16 * 1024 * 1024, memory_get_peak_usage() - $before);
	}

	public function testAWorkbookThatInflatesPast256MbIsRefused(): void {
		$path = self::inflatingTo(256 * 1024 * 1024 + 1);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('La planilla es demasiado grande para leerla (más de 256 MB descomprimida).');
		XlsxReader::open($path);
	}

	public function testAMissingSheetIsRefusedInSpanish(): void {
		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('no trae la hoja «P1»');

		iterator_to_array(XlsxReader::open(XlsxFixture::workbook(['A01' => [1 => ['A' => 'x']]]))->rows('P1'));
	}
}
