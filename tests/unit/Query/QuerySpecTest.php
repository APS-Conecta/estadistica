<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Query;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Query\QuerySpec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A consulta's door (acceptance a16): what it reads a ruta's term as, and
 * every way a term is refused in Spanish before any SQL exists. A key a term
 * does not have, and a fuente that is not REM, are GoalSeedTest's.
 */
final class QuerySpecTest extends TestCase {
	private const YEAR = 2026;

	private const PERIODO = ['desde' => '2026-01', 'hasta' => '2026-03'];

	private const CODIGOS = ['02010420'];

	private const COLUMNAS = ['col01'];

	public function testATermReadsIntoItsParts(): void {
		$spec = QuerySpec::from('rem-p', ['desde' => '2025-10', 'hasta' => '2026-09'], ['02010420', '03500366', '02010420'], ['col11', 'col08', 'col09', 'col08'], self::YEAR);

		self::assertSame(['rem-p', 'P'], [$spec->fuente, $spec->serie]);
		self::assertSame([202510, 202609, 2025, 2026], [$spec->desde, $spec->hasta, $spec->firstYear(), $spec->lastYear()], 'Meta I\'s window crosses a year');
		self::assertSame(['02010420', '03500366'], $spec->codigos, 'a código named twice is asked for once');
		self::assertSame([8, 9, 11], $spec->columnas, 'columns ascending and once, whatever order they came in');
	}

	/** @return array<string, array{mixed, mixed, mixed, string}> periodo, códigos, columnas and the refusal */
	public static function tampered(): array {
		$columns = static fn (mixed $columnas): array => [self::PERIODO, self::CODIGOS, $columnas];
		$codes = static fn (mixed $codigos): array => [self::PERIODO, $codigos, self::COLUMNAS];
		$months = static fn (mixed $periodo): array => [$periodo, self::CODIGOS, self::COLUMNAS];

		return [
			// a16: an unknown column
			'col51' => [...$columns(['col51']), '«col51» no es una columna del REM'],
			'col00' => [...$columns(['col00']), '«col00» no es una columna del REM'],
			'col8' => [...$columns(['col8']), '«col8» no es una columna del REM'],
			'a column carrying SQL' => [...$columns(['col01; DELETE FROM oc_users']), 'no es una columna del REM'],
			'a column as a number' => [...$columns([1]), '«1» no es una columna del REM'],
			'no column' => [...$columns(null), 'Elige al menos una columna'],
			'an empty column list' => [...$columns([]), 'Elige al menos una columna'],
			// the periodo
			'no periodo' => [...$months(null), 'La consulta debe decir su periodo'],
			'a key the periodo does not have' => [...$months(self::PERIODO + ['anio' => '2026']), 'periodo no admite «anio»'],
			'a month 13' => [...$months(['hasta' => '2026-13'] + self::PERIODO), 'cada uno como AAAA-MM'],
			'a date, not a month' => [...$months(['desde' => '2026-01-01'] + self::PERIODO), 'cada uno como AAAA-MM'],
			'a year before DEIS' => [...$months(['desde' => '2008-12'] + self::PERIODO), 'El año debe estar entre 2009 y 2026'],
			'a year not yet here' => [...$months(['hasta' => '2027-01'] + self::PERIODO), 'El año debe estar entre 2009 y 2026'],
			'a periodo backwards' => [...$months(['desde' => '2026-03', 'hasta' => '2026-01']), 'termina antes de empezar'],
			// what is summed
			'no código' => [...$codes([]), 'Elige al menos una prestación'],
			'a código as a number' => [...$codes([2010420]), '«2010420» no es un código de prestación'],
			'a código carrying SQL' => [...$codes(["02010420') OR ('1'='1"]), 'no es un código de prestación'],
			'códigos as an object' => [...$codes(['a' => '02010420']), 'son una lista de códigos'],
			'too many códigos' => [...$codes(array_map(static fn (int $i): string => sprintf('%08d', $i), range(1, 1001))), 'hasta 1.000 prestaciones'],
		];
	}

	#[DataProvider('tampered')]
	public function testATamperedTermIsRefusedInSpanish(mixed $periodo, mixed $codigos, mixed $columnas, string $sentence): void {
		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage($sentence);

		QuerySpec::from('rem-a', $periodo, $codigos, $columnas, self::YEAR);
	}

	public function testARefusalNeverEchoesAPageOfInputBack(): void {
		try {
			QuerySpec::from('rem-a', self::PERIODO, self::CODIGOS, [str_repeat('x', 10_000)], self::YEAR);
			self::fail('the term was read');
		} catch (RefusedException $e) {
			self::assertLessThan(200, mb_strlen($e->getMessage()));
		}
	}
}
