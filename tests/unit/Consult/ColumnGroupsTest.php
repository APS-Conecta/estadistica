<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Consult;

use OCA\Estadistica\Consult\ColumnGroups;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What each column of a row is, by headings DEIS writes in its forms of 2017 to 2027. */
final class ColumnGroupsTest extends TestCase {
	/**
	 * @param string ...$headings in the form's order, levels split by « › »
	 * @return array{string, list<string>, string} its totales, each grupo in words, and otras, by the columns' order from 1
	 */
	private static function read(string ...$headings): array {
		$columnas = array_map(static fn (string $one): array => explode(' › ', $one), array_filter(['', ...$headings]));
		['totales' => $totales, 'grupos' => $grupos, 'otras' => $otras] = ColumnGroups::of($columnas);
		$say = static fn (?array $one): string => implode('/', array_map(static fn (?int $n): string => (string)$n, array_intersect_key($one ?? [], ['todos' => 0, 'hombres' => 0, 'mujeres' => 0])));

		return [
			implode(' ', $totales),
			array_map(static fn (array $grupo): string => sprintf('%s [%s] %s', implode(' › ', $grupo['niveles']), $say($grupo['total']), implode(' ', array_map($say, $grupo['edades']))), $grupos),
			implode(' ', $otras),
		];
	}

	/** @return array<string, array{list<string>, array{string, list<string>, string}}> */
	public static function headings(): array {
		return [
			'ages by sex, each sex with its total' => [
				['T O T A L › Ambos sexos', 'T O T A L › Hombres', 'T O T A L › Mujeres', 'RANGO ETARIO Y SEXO › 0 a 4 años › Hombres', 'RANGO ETARIO Y SEXO › 0 a 4 años › Mujeres', 'RANGO ETARIO Y SEXO › 80 y más años › Hombres', 'RANGO ETARIO Y SEXO › 80 y más años › Mujeres', 'Gestantes', 'Madre de Hijo menor de 5 años'],
				['1 2 3', ['RANGO ETARIO Y SEXO [/2/3] /4/5 /6/7'], '8 9'],
			],
			'the sexes in columns of their own' => [
				['Total (Ambos sexos)', 'Sexo › Hombres', 'Sexo › Mujeres', 'Por edad › Menor de 1 año', 'Por edad › 1 a 4 años', 'Por edad › 5 años y más'],
				['1 2 3', ['Por edad [1//] 4// 5// 6//'], ''],
			],
			'a total of no sex' => [
				['TOTAL', 'GRUPOS DE EDAD (en años) › 10 - 14 › HOMBRES', 'GRUPOS DE EDAD (en años) › 10 - 14 › MUJERES', 'GRUPOS DE EDAD (en años) › 15-19 › HOMBRES', 'GRUPOS DE EDAD (en años) › 15-19 › MUJERES'],
				['1', ['GRUPOS DE EDAD (en años) [/1/1] /2/3 /4/5'], ''],
			],
			'no total' => [
				['GRUPO DE EDAD › Menor de 15 años', 'GRUPO DE EDAD › 15 y más años', 'Beneficiarios'],
				['', ['GRUPO DE EDAD [] 1// 2//'], '3'],
			],
			'ages with no heading, in months and then in years' => [
				['TOTAL', 'De 1 mes a 2 meses 29 días', '3 a 11 meses', '12 a 23 meses', '2 - 4', '5 - 9'],
				['1', [' [1//] 2// 3// 4// 5// 6//'], ''],
			],
			'an age written inside another, by its words or by its place' => [
				['TOTAL', 'Rango etario › 55 a 59 años', 'Rango etario › 60 a 64 años', '60 años (incluido en grupos de 60-64 años)', '60 años'],
				['1', ['Rango etario [1//] 2// 3//'], '4 5'],
			],
			'ages that overlap under one heading' => [
				['TOTAL', 'GRUPO DE EDAD (en años) › Menor de 45 años', 'GRUPO DE EDAD (en años) › 55 a 60 años', 'GRUPO DE EDAD (en años) › 60 a 64 años'],
				['1', [], '2 3 4'],
			],
			'an age with one sex alone' => [
				['TOTAL', 'POR EDAD › 15 a 19 años › Hombres', 'POR EDAD › 15 a 19 años › Mujeres', 'POR EDAD › 20 a 24 años › Hombres'],
				['1', [], '2 3 4'],
			],
			'the ages of two things, each with its total or none' => [
				['CONSULTAS › Total', 'CONSULTAS › Menores de 15 años', 'CONSULTAS › 15 años y más', 'ALTAS › Menores de 15 años', 'ALTAS › 15 años y más'],
				['1', ['CONSULTAS [1//] 2// 3//', 'ALTAS [] 4// 5//'], ''],
			],
			'what each age counts, below it' => [
				['TOTAL › Procesados', 'TOTAL › Reactivos', 'RANGO ETARIO › Menos de 12 meses › Procesados', 'RANGO ETARIO › Menos de 12 meses › Reactivos', 'RANGO ETARIO › 1 - 4 años › Procesados', 'RANGO ETARIO › 1 - 4 años › Reactivos'],
				['1 2', ['RANGO ETARIO › Procesados [1//] 3// 5//', 'RANGO ETARIO › Reactivos [2//] 4// 6//'], ''],
			],
			'numbers that are no age' => [
				['TOTAL', 'PESO AL NACER › Menos de 500', 'PESO AL NACER › 500 a 999', 'Espera › 0-20 Min', 'Espera › 21-40 Min', 'Trimestre 1', 'Trimestre 2'],
				['1', [], '2 3 4 5 6 7'],
			],
			'the sexes of some of the people counted' => [
				['TOTAL › Ambos sexos', 'TOTAL › Hombres', 'TOTAL › Mujeres', 'Pueblos Originarios › Hombres', 'Pueblos Originarios › Mujeres', 'TRANS › Masculino', 'TRANS › Femenino'],
				['1 2 3', [], '4 5 6 7'],
			],
			'another total by sex, of some of the people counted' => [
				['TOTAL › Ambos Sexos', 'TOTAL › Hombres', 'TOTAL › Mujeres', '0 - 4 años › Hombres', '0 - 4 años › Mujeres', '5 - 9 años › Hombres', '5 - 9 años › Mujeres', 'VICTIMARIO/A › Familiar', 'Total › Hombre', 'Total › Mujer'],
				['1 2 3', [' [/2/3] /4/5 /6/7'], '8 9 10'],
			],
			'the sexes written again before other ages' => [
				[
					'Ambos sexos', 'Hombres', 'Mujeres',
					'Con entrega anticoncepción emergencia › 10 - 14 años › Hombres', 'Con entrega anticoncepción emergencia › 10 - 14 años › Mujeres', 'Con entrega anticoncepción emergencia › 15 - 19 años › Hombres', 'Con entrega anticoncepción emergencia › 15 - 19 años › Mujeres',
					'Ambos sexos', 'Hombres', 'Mujeres',
					'Sin entrega anticoncepción emergencia › 10 - 14 años › Hombres', 'Sin entrega anticoncepción emergencia › 10 - 14 años › Mujeres', 'Sin entrega anticoncepción emergencia › 15 - 19 años › Hombres', 'Sin entrega anticoncepción emergencia › 15 - 19 años › Mujeres',
				],
				['1 2 3', ['Con entrega anticoncepción emergencia [] /4/5 /6/7', 'Sin entrega anticoncepción emergencia [] /11/12 /13/14'], '8 9 10'],
			],
			'one column' => [['N° de personas'], ['1', [], '']],
			'none' => [[], ['', [], '']],
		];
	}

	/**
	 * @dataProvider headings
	 * @param list<string> $headings
	 * @param array{string, list<string>, string} $expected
	 */
	public function testAColumnIsATotalAnAgeOrOneOfTheRest(array $headings, array $expected): void {
		self::assertSame($expected, self::read(...$headings));
	}

	private const MENTAL = ['T O T A L › Ambos sexos', 'T O T A L › Hombres', 'T O T A L › Mujeres', 'RANGO ETARIO Y SEXO › 0 a 4 años › Hombres', 'RANGO ETARIO Y SEXO › 0 a 4 años › Mujeres', 'RANGO ETARIO Y SEXO › 15 a 19 años › Hombres', 'RANGO ETARIO Y SEXO › 15 a 19 años › Mujeres', 'RANGO ETARIO Y SEXO › 80 y más años › Hombres', 'RANGO ETARIO Y SEXO › 80 y más años › Mujeres', 'Gestantes', 'Madre de Hijo menor de 5 años', 'Migrantes › Hombres', 'Migrantes › Mujeres'];

	private const GESTANTES = ['TOTAL', 'RANGO ETARIO › Menor de 14 años', 'RANGO ETARIO › 14 años', 'RANGO ETARIO › 15 - 19 años', 'Migrantes › Menor de 20 años', 'Migrantes › 20 y más años'];

	private const DENTAL = ['TOTAL › Ambos Sexos', 'TOTAL › Hombres', 'TOTAL › Mujeres', 'RANGO ETARIO Y SEXO › 8-9 años › Hombres', 'RANGO ETARIO Y SEXO › 8-9 años › Mujeres', '12 años (incluido en el grupo de 10-14 años)', 'Migrantes'];

	/** @return iterable<string, array{list<string>, array, string, list<string>, list<string>}> headings; ages, sex and other things; cosas, as «6 7»; faltan; and the ages there are */
	public static function asked(): iterable {
		$ages = ['0 a 4 años', '15 a 19 años', '80 y más años'];
		yield 'an age' => [self::MENTAL, [['15 a 19 anos'], null, []], '6 7', [], []];
		yield 'an age and a sex' => [self::MENTAL, [['15 a 19 anos'], 'mujeres', []], '7', [], []];
		yield 'the last age' => [self::MENTAL, [['80 anos y mas'], null, []], '8 9', [], []];
		yield 'the same days in other words' => [self::MENTAL, [['menor de 5 anos'], null, []], '4 5', [], []];
		yield 'two ages' => [self::MENTAL, [['0 a 4 anos', '15 a 19 anos'], 'hombres', []], '4 6', [], []];
		yield 'an age there is not' => [self::MENTAL, [['12 a 13 anos'], null, []], '', ['12 a 13 anos'], $ages];
		yield 'an age that is two of the form' => [self::MENTAL, [['0 a 19 anos'], null, []], '', ['0 a 19 anos'], $ages];
		yield 'one there is and one there is not' => [self::MENTAL, [['15 a 19 anos', '12 anos'], null, []], '6 7', ['12 anos'], $ages];
		yield 'a sex' => [self::MENTAL, [[], 'mujeres', []], '3', [], []];
		yield 'a thing' => [self::MENTAL, [[], null, [[12, 13]]], '12 13', [], []];
		yield 'a thing by sex' => [self::MENTAL, [[], 'hombres', [[12, 13]]], '12', [], []];
		yield 'an age and a thing in other columns' => [self::MENTAL, [['15 a 19 anos'], null, [[12, 13]]], '6 7 | 12 13', [], []];
		yield 'the same of a sex' => [self::MENTAL, [['15 a 19 anos'], 'mujeres', [[12, 13]]], '7 | 13', [], []];
		yield 'a thing with no sex' => [self::MENTAL, [[], 'mujeres', [[10]]], '10 | 3', [], []];
		yield 'an age with a sex and a thing with none' => [self::MENTAL, [['15 a 19 anos'], 'mujeres', [[10]]], '7 | 10', [], []];
		yield 'an age there is not and a thing' => [self::MENTAL, [['12 a 13 anos'], null, [[12, 13]]], '12 13', ['12 a 13 anos'], $ages];
		yield 'an age in the words of the thing' => [self::MENTAL, [['menor de 5 anos'], null, [[11]]], '11', [], []];
		yield 'an age of the migrants alone' => [self::GESTANTES, [['menor de 20 anos'], null, []], '', ['menor de 20 anos'], ['Menor de 14 años', '14 años', '15 - 19 años']];
		yield 'the same, of them' => [self::GESTANTES, [['menor de 20 anos'], null, [[5, 6]]], '5', [], []];
		yield 'an age counted in another' => [self::DENTAL, [['12 anos'], null, []], '6', [], []];
		yield 'a row of no sex' => [self::GESTANTES, [[], 'hombres', []], '', ['hombres'], []];
		yield 'a row of no age' => [['TOTAL', 'Migrantes'], [['15 a 19 anos'], null, []], '', ['15 a 19 anos'], []];
		yield 'nothing' => [self::MENTAL, [[], null, []], '', [], []];
	}

	#[DataProvider('asked')]
	public function testWhatIsAskedOfARowIsItsOwnColumns(array $columnas, array $asked, string $cosas, array $faltan, array $edades): void {
		$columnas = array_map(static fn (string $one): array => explode(' › ', $one), array_filter(['', ...$columnas]));
		$marks = ColumnGroups::marks($columnas, ...[...$asked, 'Personas en control']);

		self::assertSame([$cosas, $faltan, $edades], [implode(' | ', array_map(static fn (array $one): string => implode(' ', $one), $marks['cosas'])), $marks['faltan'], $marks['edades']]);
	}

	/** «Familia con niños/as de 0 a 9 años», «MUJERES CON MAMOGRAFÍA»: the whole row is of them. */
	public function testAnAgeOrASexTheRowItselfSaysIsNotAsked(): void {
		$of = static fn (array $edades, ?string $sexo, string $own): array => ColumnGroups::marks([1 => ['TOTAL'], 2 => ['Migrantes']], $edades, $sexo, [], $own)['faltan'];

		self::assertSame([], $of(['0 a 9 anos'], null, 'Familia con niños/as de 0 a 9 años con problemas'));
		self::assertSame(['5 a 9 anos'], $of(['5 a 9 anos'], null, 'Familia con niños/as de 15 a 9 años'));
		self::assertSame([], $of(['menor de 15 anos'], null, 'Menos de 15 años'), 'in other words');
		$title = 'PARA NIÑOS AS DE 5 AÑOS A 9 AÑOS 11 MESES';
		self::assertSame([], $of(['5 a 9 anos'], null, $title), 'the same days');
		self::assertSame(['7 anos', '9 anos', '11 meses'], $of(['7 anos', '9 anos', '11 meses'], null, $title), 'a part of it is another age');
		self::assertSame(['59 meses'], $of(['59 meses'], null, 'PARA NIÑOS MENOR DE UN MES- 59 MESES'), 'the end of an age is not one');
		self::assertSame([], $of([], 'mujeres', 'MUJERES CON MAMOGRAFÍA VIGENTE'));
		self::assertSame(['hombres'], $of([], 'hombres', 'MUJERES CON MAMOGRAFÍA VIGENTE'));
	}
}
