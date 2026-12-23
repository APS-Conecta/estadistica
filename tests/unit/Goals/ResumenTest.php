<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Goals;

use OCA\Estadistica\Goals\GoalSeed;
use OCA\Estadistica\Goals\Resumen;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Resumen's label rule (docs/adr/0009): a past year compares only when
 * its diccionario writes the ruta's labels as the current year's does, once
 * case, accents and plurals are folded. And its meta mínima rule (Res. Exenta
 * 732), as each meta's seed writes it, over the projection to December of the
 * year before. The figures are GoalsTest's.
 */
final class ResumenTest extends TestCase {
	/** @return array<string, array{0: string, 1: string, 2: bool}> */
	public static function labels(): array {
		return [
			'the same' => ['A03 › SECCIÓN A › Evaluación › Niños de 12 a 17 meses', 'A03 › SECCIÓN A › Evaluación › Niños de 12 a 17 meses', true],
			'capitals and accents' => ['Evaluación inicial', 'EVALUACION INICIAL', true],
			'plurals, either way' => ['Controles de salud', 'Control de saludes', true],
			'another word' => ['Evaluación inicial con rezago', 'Evaluación inicial con riesgo', false],
			'a word more' => ['Evaluación inicial', 'Evaluación inicial presencial', false],
			'another age' => ['Niños de 12 a 17 meses', 'Niños de 12 a 18 meses', false],
			'another hoja' => ['A03 › Evaluación', 'A04 › Evaluación', false],
		];
	}

	#[DataProvider('labels')]
	public function testALabelIsFoldedOnlyForCaseAccentsAndPlurals(string $a, string $b, bool $same): void {
		self::assertSame($same, Resumen::sameLabel($a, $b));
		self::assertSame($same, Resumen::sameLabel($b, $a));
	}

	/**
	 * Res. Exenta 732's rules, with the figures the shipped 2027 seed writes,
	 * on each side of every threshold. Computed exactly, half up to one
	 * decimal: III's (40.1 + 65) ÷ 2 is 52.55, so 52.6.
	 *
	 * @return array<string, array{0: string, 1: float, 2: bool, 3: float}> codigo, projection, «Cumple la de 2026», minimum
	 */
	public static function rules(): array {
		return [
			'I closes 30 % of the gap' => ['I', 70.0, false, 76.0],
			'I has a floor of 60 %' => ['I', 30.0, false, 60.0],
			'I just under 90 % closes 30 %' => ['I', 89.0, false, 89.3],
			'I at 90 % or more keeps it' => ['I', 90.0, false, 90.0],
			'II from 40 % commits to 50 %' => ['II', 40.0, false, 50.0],
			'II from 40 % commits to 50 %, the 2026 one met' => ['II', 40.0, true, 50.0],
			'II just over 40 %, met' => ['II', 40.01, true, 52.0],
			'II just over 40 %, not met' => ['II', 40.01, false, 56.0],
			'II from 60 %, met: 30 % of the gap to 80' => ['II', 60.0, true, 66.0],
			'II from 60 %, not met: 40 %' => ['II', 60.0, false, 68.0],
			'II just under 80 %' => ['II', 79.0, false, 79.4],
			'II at 80 % keeps it' => ['II', 80.0, false, 80.0],
			'III closes half the gap, exactly' => ['III', 40.1, false, 52.6],
			'III at its meta nacional keeps it' => ['III', 65.0, false, 65.0],
			'IV below its meta nacional' => ['IV', 20.0, false, 23.0],
			'IV at its meta nacional' => ['IV', 26.0, false, 26.0],
			'V below its meta nacional' => ['V', 40.0, false, 45.0],
			'V at its meta nacional' => ['V', 50.0, false, 50.0],
			'VI below its meta nacional' => ['VI', 60.0, false, 66.0],
			'VI over its meta nacional keeps it' => ['VI', 75.0, false, 75.0],
			'VII is 80 %' => ['VII', 70.0, false, 80.0],
			'VII is 80 % from over it' => ['VII', 85.5, false, 80.0],
			'VIII is 100 %' => ['VIII', 40.0, false, 100.0],
		];
	}

	#[DataProvider('rules')]
	public function testEachMetaMinimaRule(string $codigo, float $projection, bool $cumplio, float $expected): void {
		[$rule, $nacional] = self::shipped($codigo);

		self::assertSame(['porcentaje' => $expected, 'base' => $rule['fija'] === null ? 2026 : null, 'motivo' => null], Resumen::minimum($rule, $nacional, $projection, 2027, $cumplio));
	}

	/** No projection, no minimum, and why, except a fixed one; a seed without the rule shows none. */
	public function testAMetaWithNoProjectionHasNoMinimum(): void {
		self::assertSame(['porcentaje' => null, 'base' => 2026, 'motivo' => 'falta la proyección a diciembre de 2026'], Resumen::minimum(...[...self::shipped('III'), null, 2027, false]));
		self::assertSame(['porcentaje' => 80.0, 'base' => null, 'motivo' => null], Resumen::minimum(...[...self::shipped('VII'), null, 2027, false]));
		self::assertNull(Resumen::minimum(null, 90.0, 50.0, 2027, false));
	}

	/** @return array{0: array<string, ?int>, 1: float} a meta's rule and meta nacional, from the shipped 2027 seed */
	private static function shipped(string $codigo): array {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../seeds/metas-2027.json'), true, 64, JSON_THROW_ON_ERROR);
		$meta = array_column(GoalSeed::parse($seed, 2026)['indicadores'], null, 'codigo')[$codigo];

		return [$meta['meta_minima'], $meta['meta_nacional']];
	}
}
