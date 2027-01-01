<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Consult;

use OCA\Estadistica\Consult\Setting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a question sets of the page it opens, read in the question alone. */
final class SettingTest extends TestCase {
	private const NOTHING = ['edades' => [], 'sexo' => null, 'anios' => [], 'desde' => null, 'hasta' => null, 'mes' => null, 'desde_enero' => false, 'compara' => false];

	/** @return iterable<string, array{string, array<string, mixed>}> */
	public static function questions(): iterable {
		$of = static fn (string $age): array => ['edades' => [$age]];
		yield 'an age' => ['Migrantes de 15 a 19 años en control', $of('15 a 19 anos')];
		yield 'an age with no unit' => ['mujeres 15-19', $of('15 a 19 anos') + ['sexo' => 'mujeres']];
		yield 'between two ages' => ['entre 12 y 13 años en salud mental', $of('12 a 13 anos')];
		yield 'an age in months' => ['niños de 7 a 11 meses', $of('7 a 11 meses')];
		yield 'an age in two units' => ['niños de 1 mes a 2 años', $of('1 mes a 2 anos')];
		yield 'the last age' => ['hombres de 80 años y más', $of('80 anos y mas') + ['sexo' => 'hombres']];
		yield 'the last age, its unit at the end' => ['80 y más años', $of('80 anos y mas')];
		yield 'under an age' => ['menores de 1 año', $of('menor de 1 ano')];
		yield 'over an age' => ['mayores de 65', $of('mayor de 65 anos')];
		yield 'fewer years than' => ['con menos de 5 años', $of('menor de 5 anos')];
		yield 'one age' => ['niños de 12 años', $of('12 anos')];
		yield 'one age with no «de»' => ['mujeres 15 años en salud mental', $of('15 anos') + ['sexo' => 'mujeres']];
		yield 'one age at the end' => ['salud mental 12 años', $of('12 anos')];
		yield 'up to an age' => ['niños hasta 9 años en control', $of('hasta 9 anos')];
		yield 'two ages' => ['de 10 a 14 años y de 15 a 19 años', ['edades' => ['10 a 14 anos', '15 a 19 anos']]];
		yield 'over an age to another is one age' => ['personas mayores de 65 a 69 años en control', $of('65 a 69 anos')];
		yield 'the same after «adultos»' => ['adultos mayores de 65 a 69 años', $of('65 a 69 anos')];
		yield 'under an age to another is one age' => ['menores de 5 a 9 años', $of('5 a 9 anos')];
		yield 'over an age to another with both units' => ['mujeres mayores de 65 años a 69 años', $of('65 a 69 anos') + ['sexo' => 'mujeres']];
		yield 'over an age to another with a dash' => ['mayores de 65-69 años', $of('65 a 69 anos')];
		yield 'over an age alone' => ['mujeres mayores de 65 años en control en salud mental', $of('mayor de 65 anos') + ['sexo' => 'mujeres']];
		yield 'an age upside down' => ['de 19 a 15 años', []];
		yield 'a time is no age' => ['controles de los últimos 12 meses, hace 2 años', []];
		yield 'the last years are no age' => ['salud mental en los últimos 5 años', []];
		yield 'in some years is no age' => ['controles en 2 años', []];
		yield 'during some years is no age' => ['controles durante 3 años', []];
		yield 'a date is no age' => ['salud mental 01-06-2026', ['anios' => [2026], 'desde_enero' => true]];
		yield 'a date is no age, its year first' => ['salud mental 2026-01-06', ['anios' => [2026], 'desde_enero' => true]];
		yield 'a day is no age' => ['salud mental 1 a 30 de junio', ['mes' => 6]];
		yield 'a código and a hoja are no age' => ['P6221600 P6 A05', []];

		yield 'both sexes are none' => ['hombres y mujeres en control', []];
		yield 'one woman' => ['mujer en control', ['sexo' => 'mujeres']];

		yield 'a year' => ['salud mental en 2023', ['anios' => [2023], 'desde_enero' => true]];
		yield 'a month of a year' => ['salud mental marzo de 2025', ['anios' => [2025], 'mes' => 3]];
		yield 'a month' => ['salud mental en diciembre', ['mes' => 12]];
		yield 'two months are none' => ['junio y diciembre de 2023', ['anios' => [2023], 'desde_enero' => true]];
		yield 'from January' => ['controles desde enero', ['desde_enero' => true]];
		yield 'from January to a month' => ['controles de enero a junio de 2025', ['anios' => [2025], 'mes' => 6, 'desde_enero' => true]];
		yield 'January' => ['controles de enero de 2025', ['anios' => [2025], 'mes' => 1]];

		$years = static fn (array $anios): array => ['anios' => $anios, 'desde_enero' => true, 'compara' => true];
		yield 'two years' => ['2025 y 2026', $years([2025, 2026])];
		yield 'three years, in any order' => ['2026, 2019 y 2023', $years([2019, 2023, 2026])];
		yield 'between two years' => ['entre 2019 y 2022', $years([2019, 2020, 2021, 2022])];
		yield 'from a year to another' => ['de 2019 a 2021', $years([2019, 2020, 2021])];
		yield 'the same with a dash' => ['2019-2021', $years([2019, 2020, 2021])];
		yield 'compared' => ['comparar 2019 y 2026', $years([2019, 2026])];
		yield 'an age and two years' => ['entre 15 y 19 años en 2019 y 2026', $of('15 a 19 anos') + $years([2019, 2026])];
		yield 'since a year' => ['desde 2019', ['desde' => 2019, 'desde_enero' => true, 'compara' => true]];
		yield 'up to a year' => ['hasta el 2022', ['hasta' => 2022, 'desde_enero' => true, 'compara' => true]];
		yield 'compared with a year' => ['compara con 2019', ['desde' => 2019, 'desde_enero' => true, 'compara' => true]];
		yield 'how it goes' => ['evolución de la población', ['desde_enero' => true, 'compara' => true]];
		yield 'how it has changed' => ['¿Cómo ha cambiado en junio?', ['mes' => 6, 'compara' => true]];
		yield 'this year is no year' => ['controles de este año', []];
		yield 'nothing' => ['depresión en control', []];
	}

	#[DataProvider('questions')]
	public function testAQuestionSetsWhatItSays(string $question, array $expected): void {
		self::assertSame(array_replace(self::NOTHING, $expected), (new Setting($question))->pide);
	}

	/** What is left is what rows are looked for by. */
	public function testAnAgeAndACompareLeaveTheQuestion(): void {
		$words = static fn (string $question): array => preg_split('/[^a-z0-9]+/', (new Setting($question))->rest, flags: PREG_SPLIT_NO_EMPTY) ?: [];

		self::assertSame(['depresion', 'en', 'control'], $words('Depresión, menores de 15 años en control'));
		self::assertSame(['mujeres', 'en', 'control'], $words('mujeres mayores de 65 a 69 años en control'));
		self::assertSame(['adultos', 'mayores', 'en', 'control'], $words('adultos mayores de 65 a 69 años en control'), 'the name of a programme stays');
		self::assertSame(['de', 'salud', 'mental'], $words('evolución de salud mental'));
	}
}
