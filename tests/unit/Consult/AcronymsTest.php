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
	public function testEveryAcronymIsWrittenByDeis(): void {
		$written = [];
		foreach ([['A'], ['BM'], ['BS'], ['D'], ['P'], ['P', '26_V1.2']] as $diccionario) {
			$hojas = DictionaryParser::parse(XlsxReader::open(XlsxFixture::official(...$diccionario)))['hojas'];
			array_walk_recursive($hojas, static function (mixed $text) use (&$written): void {
				if (is_string($text) && preg_match_all('/(?<!\p{L})\p{Lu}{2,}(?!\p{L})/u', $text, $words) > 0) {
					$written += array_flip($words[0]);
				}
			});
		}

		$acronyms = json_decode((string)file_get_contents(__DIR__ . '/../../../src/acronyms.json'), true, flags: JSON_THROW_ON_ERROR);

		self::assertContains('APS', $acronyms);
		self::assertSame([], array_values(array_diff($acronyms, array_map('strval', array_keys($written)))));
	}
}
