<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Consult;

use OCA\Estadistica\Catalog\DictionaryParser;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCA\Estadistica\Xlsx\XlsxReader;
use PHPUnit\Framework\TestCase;

/**
 * «Consultar el REM» writes DEIS's capitals in normal letters and leaves the
 * acronyms of src/acronyms.json as they are (src/form-text.js). None is
 * invented: each is in a title, a heading or a row of an official diccionario.
 */
final class AcronymsTest extends TestCase {
	/** The acronyms none of the diccionarios kept as fixtures writes → DEIS's file (serie and year) each was read in. */
	private const ELSEWHERE = [
		'ASSIST' => 'A 2017', 'AUDIT' => 'A 2017', 'AVD' => 'A 2017', 'CRAFF' => 'A 2019', 'CRAFFT' => 'A 2017', 'DIR' => 'A 2017',
		'DPP' => 'BM 2020', 'EHI' => 'A 2023', 'ELA' => 'A 2019', 'EMPA' => 'P 2019', 'GHQ' => 'A 2017', 'HC' => 'A 2017',
		'MCHAT' => 'A 2019', 'OFA' => 'A 2017', 'OTP' => 'A 2019', 'PSD' => 'A 2017', 'RF' => 'A 2023', 'SERNAM' => 'A 2017',
		'SUH' => 'A 2023', 'TRM' => 'A 2017', 'UMT' => 'A 2017', 'UV' => 'BM 2023',
	];

	public function testEveryAcronymIsWrittenByDeis(): void {
		$written = [];
		foreach ([['A'], ['BM'], ['BS'], ['D'], ['P'], ['A', 2026], ['P', 2026], ['P', 2017], ['BS', 2018], ['BS', 2021]] as $diccionario) {
			$hojas = DictionaryParser::parse(XlsxReader::open(XlsxFixture::official(...$diccionario)))['hojas'];
			array_walk_recursive($hojas, static function (mixed $text) use (&$written): void {
				if (is_string($text) && preg_match_all('/(?<!\p{L})\p{Lu}{2,}(?!\p{L})/u', $text, $words) > 0) {
					$written += array_flip($words[0]);
				}
			});
		}

		$acronyms = json_decode((string)file_get_contents(__DIR__ . '/../../../src/acronyms.json'), true, flags: JSON_THROW_ON_ERROR);

		self::assertContains('APS', $acronyms);
		self::assertSame(array_keys(self::ELSEWHERE), array_values(array_diff($acronyms, array_map('strval', array_keys($written)))));
	}
}
