<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Controller\RemController;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\Server;

/**
 * The form's own total rows in GET rem/seccion: DEIS publishes no figure for
 * them, and each one is its formula's over our figures of that date. Every sum
 * below was made by hand from the rows written beside it.
 */
final class RemTotalsTest extends RemTestCase {
	/** Serie $serie of 2026 with DEIS's form of $anio. */
	private static function loadOfficial(string $serie, int $anio, string ...$rows): void {
		self::load(2026, $serie, (string)file_get_contents(XlsxFixture::official($serie, $anio)), ...$rows);
	}

	/** @return list<list<string>> the texts of the rows a total adds, or with $taken takes away */
	private static function names(array $total, bool $taken = false): array {
		return array_column(array_filter($total['suma'], static fn (array $one): bool => $one['resta'] === $taken), 'niveles');
	}

	/** @return array<string, bool> sección → con_cifras, of a hoja of 2026 */
	private static function conCifras(string $serie, string $hoja): array {
		$series = array_column(Server::get(RemController::class)->hojas(2026)->getData()['series'], 'hojas', 'serie');

		return array_column(array_column($series[$serie], 'secciones', 'hoja')[$hoja], 'con_cifras', 'seccion');
	}

	/** Row 21 adds two subtotals, each of them the ages of its rows; column C («Ambos sexos») adds both sexes. */
	public function testATotalOfTotalsIsTheSumOfTheCellsItsFormulaNames(): void {
		self::loadP(
			self::deis(6, 'P5180100', [1 => '7', 2 => '3', 3 => '4', 4 => '3', 5 => '4']),
			self::deis(6, 'P5300200', [1 => '7', 2 => '5', 3 => '2', 5 => '2', 6 => '5']),
		);

		$seccion = self::seccion('A', 'P5');

		$total = self::fila($seccion, 21);
		self::assertSame([['TOTAL PERSONAS MAYORES EN CONTROL'], null, true, false], [$total['niveles'], $total['codigo'], $total['total'], $total['encabezado']]);
		self::assertSame([4, 5, 6, 7, 8, 9, 10], array_slice($total['celdas'], 0, 7));
		self::assertSame([14.0, 8.0, 6.0, 3.0, 6.0, 5.0, null], self::figures($seccion, 21, '2026-06', 7));
		self::assertSame([[], []], [$total['suma'], $total['ilegibles']], 'it adds every row of its table');
		self::assertSame([7.0, 3.0, 4.0], self::figures($seccion, 15, '2026-06'));
		self::assertSame([['Autovalente sin riesgo'], ['Autovalente con riesgo'], ['Riesgo de dependencia']], self::names(self::fila($seccion, 15)));
	}

	public function testATotalOfATableIsTheSumOfItsRows(): void {
		self::loadP(self::deis(6, 'P1020100', [1 => '5']), self::deis(6, 'P1040501', [1 => '7', 2 => '2']));

		self::assertSame([12.0, 2.0, null], self::figures(self::seccion('B', 'P1'), 53, '2026-06'));
	}

	/** Row 22 of A06 A.1 adds rows 12 to 21, not «Intervención Psicosocial Grupal» below it. */
	public function testATotalLeavesOutTheRowsItsFormulaDoesNotName(): void {
		self::loadOfficial('A', 2026,
			self::deis(3, '06020201', [1 => '4', 2 => '3', 3 => '1', 4 => '3', 5 => '1']),
			self::deis(3, '06905912', [1 => '2', 2 => '2', 4 => '2']),
			self::deis(3, '06902700', [1 => '50', 2 => '50', 4 => '50']),
		);

		$seccion = self::seccion('A.1', 'A06', 'A');

		self::assertSame([6.0, 5.0, 1.0, 5.0, 1.0, null], self::figures($seccion, 22, '2026-03', 6));
		$names = self::names(self::fila($seccion, 22));
		self::assertCount(10, $names);
		self::assertSame([['Controles Salud Mental', 'Médico/a'], ['Controles Salud Mental', 'Técnico Rehabilitación Alcohol y Drogas']], [$names[0], end($names)]);
	}

	/** A09 A «TOTAL» is the three results of the oral mucosa exam alone, new in the form of 2027. */
	public function testATotalNamesTheRowsItAddsWhenTheyAreNotEveryRowOfItsTable(): void {
		self::loadOfficial('A', 2027,
			self::deis(3, '09611010', [1 => '4', 2 => '1', 3 => '3']),
			self::deis(3, '09611012', [1 => '2', 3 => '2']),
			self::deis(3, '09400081', [1 => '50', 2 => '20', 3 => '30']),
		);

		$seccion = self::seccion('A', 'A09', 'A');

		self::assertSame([6.0, 1.0, 5.0], self::figures($seccion, 21, '2026-03'));
		$exam = 'Resultado tamizaje Examen de mucosa oral según código';
		self::assertSame([
			['hoja' => 'A09', 'seccion' => 'A', 'fila' => 18, 'niveles' => [$exam, '0'], 'resta' => false, 'columnas' => range(5, 51)],
			['hoja' => 'A09', 'seccion' => 'A', 'fila' => 19, 'niveles' => [$exam, '1'], 'resta' => false, 'columnas' => range(5, 51)],
			['hoja' => 'A09', 'seccion' => 'A', 'fila' => 20, 'niveles' => [$exam, '2'], 'resta' => false, 'columnas' => range(5, 51)],
		], self::fila($seccion, 21)['suma']);
	}

	/** P5 A.1 «TOTAL (EFAM)» is of its three rows but for the ages 60 to 64 (columns 7 and 8), where it adds the first alone. */
	public function testATotalThatAddsFewerRowsInSomeColumnSaysInWhichItAddsEach(): void {
		self::loadP(self::deis(6, 'P5300570', [1 => '4', 4 => '3']), self::deis(6, 'P5300580', [1 => '2', 4 => '2']));

		$seccion = self::seccion('A.1', 'P5');

		$total = self::fila($seccion, 29);
		self::assertSame([['TOTAL (EFAM)'], range(4, 28)], [$total['niveles'], $total['celdas']]);
		$butThatAge = [4, 5, 6, ...range(9, 28)];
		self::assertSame(
			[[26, false, range(4, 28)], [27, false, $butThatAge], [28, false, $butThatAge]],
			array_map(static fn (array $one): array => [$one['fila'], $one['resta'], $one['columnas']], $total['suma']),
		);
		self::assertSame(3.0, self::figures($seccion, 29, '2026-06', 4)[3], 'the first row\'s alone');
	}

	/** One 0 among blanks is a figure, all blank is sin informar, and each date is its own. */
	public function testATotalOfBlanksIsSinInformarAndOfAZeroIsZeroAtEachDate(): void {
		self::loadP(
			self::deis(6, 'P1020100', [1 => '0', 3 => '1']),
			self::deis(12, 'P1020200', [1 => '8', 2 => '3']),
		);

		$seccion = self::seccion('B', 'P1');

		self::assertSame([[0.0, null, 1.0], [8.0, 3.0, null]], [self::figures($seccion, 53, '2026-06'), self::figures($seccion, 53, '2026-12')]);
		self::assertSame([null, null, null], self::figures(self::seccion('A', 'P5'), 21, '2026-06'), 'no row of P5 is reported');
	}

	/** No total of DEIS's Serie D keeps a subtraction the app can read (the test below), so these hojas are invented. */
	private static function loadStock(string ...$rows): void {
		self::load(2026, 'D', (string)file_get_contents(XlsxFixture::workbook([
			'D15' => [
				1 => ['B' => 'SECCIÓN A: MOVIMIENTO'],
				2 => ['B' => 'PRODUCTO', 'C' => 'Kilos'],
				3 => ['A' => '15000010', 'B' => 'Recibido', 'C' => 'COL01'],
				4 => ['A' => '15000020', 'B' => 'Entregado', 'C' => 'COL01'],
				5 => ['B' => 'Saldo', 'C' => ['C3-C4', 0]],
				6 => ['B' => 'TOTAL'],
			],
			'D16' => [
				1 => ['B' => 'SECCIÓN A: OTRO PROGRAMA'],
				2 => ['B' => 'PRODUCTO', 'C' => 'Kilos'],
				3 => ['A' => '16000010', 'B' => 'Recibido', 'C' => 'COL01'],
				4 => ['B' => 'TOTAL', 'C' => ['D15!C3+C3', 0]],
				5 => ['B' => 'SECCIÓN B: UNA FILA SIN COL01'],
				6 => ['B' => 'PRODUCTO', 'C' => 'Total', 'D' => 'Kilos'],
				7 => ['A' => '16000020', 'B' => 'Recibido', 'D' => 'COL02'],
				8 => ['A' => '16000030', 'B' => 'Entregado', 'C' => 'COL01', 'D' => 'COL02'],
				9 => ['B' => 'TOTAL', 'C' => ['D15!C3+C8', 0], 'D' => ['D7+D8', 0]],
			],
		])), ...$rows);
	}

	public function testASubtractionGivesTheDifferenceAndSaysWhatItTakesAway(): void {
		self::loadStock(
			self::deis(2, '15000010', [1 => '10.3']),
			self::deis(2, '15000020', [1 => '4.1']),
			self::deis(3, '15000020', [1 => '4']),
		);

		$seccion = self::seccion('A', 'D15', 'D');

		self::assertSame([[6.2], [-4.0]], [self::figures($seccion, 5, '2026-02'), self::figures($seccion, 5, '2026-03')]);
		self::assertSame([[['Recibido']], [['Entregado']]], [self::names(self::fila($seccion, 5)), array_values(self::names(self::fila($seccion, 5), true))]);
	}

	public function testATotalOverAnotherHojaReadsItAndNamesItsRowsWithTheirHoja(): void {
		self::loadStock(self::deis(2, '15000010', [1 => '10.3']));

		$seccion = self::seccion('A', 'D16', 'D');

		self::assertSame([10.3], self::figures($seccion, 4, '2026-02'));
		self::assertSame([['D15', 'A', 3], ['D16', 'A', 3]], array_map(static fn (array $one): array => [$one['hoja'], $one['seccion'], $one['fila']], self::fila($seccion, 4)['suma']));
		self::assertSame(['2026-02', true], [$seccion['fecha'], self::conCifras('D', 'D16')['A']], 'its one figure is the total\'s');
	}

	/** A «TOTAL» for which DEIS's file writes no formula is a total and not a heading. */
	public function testATotalWithNoFormulaIsBlank(): void {
		self::loadStock(self::deis(2, '15000010', [1 => '10.3']));

		self::assertSame(
			['fila' => 6, 'niveles' => ['TOTAL'], 'codigo' => null, 'encabezado' => false, 'cerrada' => false, 'total' => true, 'sin_columna' => false, 'ilegibles' => [], 'suma' => [], 'celdas' => [], 'no_suman' => [], 'cifras' => [[]]],
			self::fila(self::seccion('A', 'D15', 'D'), 6),
		);
	}

	/**
	 * D15 E of 2027 has no código: its rows add what secciones A and C hand out, and take it from a balance DEIS's file
	 * names nowhere (columns 7, 14 and 15).
	 */
	public function testATotalThatNeedsACellTheAppCannotReadStaysBlankAndSaysWhere(): void {
		self::loadOfficial('D', 2027, self::deis(4, '15080014', [1 => '2.5', 5 => '2.5']));

		$seccion = self::seccion('E', 'D15', 'D');

		$purita = self::fila($seccion, 87);
		self::assertSame([true, [8, 9, 10], [7, 14, 15]], [$purita['total'], $purita['celdas'], $purita['ilegibles']]);
		self::assertSame([2.5, null, 2.5], self::figures($seccion, 87, '2026-04'));
		self::assertSame(['A', 'A', 'C', 'C'], array_column($purita['suma'], 'seccion'));
		self::assertSame('2026-04', $seccion['fecha']);
		self::assertSame(['A' => true, 'B' => false, 'C' => false, 'D' => false, 'E' => true], self::conCifras('D', 'D15'));
	}

	/**
	 * A21 J of 2026 numbers the cells of its first row from COL02: a figure in COL01 has no column, so the column
	 * «TOTAL (Ambos sexos)» (3), where that row has no cell, would leave it out.
	 */
	public function testATotalOverARowWithAnUnnamedColumnIsBlankWhereThatRowHasNoCell(): void {
		self::loadOfficial('A', 2026,
			self::deis(3, '21900249', [1 => '5', 2 => '5']),
			self::deis(3, '21900250', [1 => '3', 2 => '3']),
		);

		$seccion = self::seccion('J', 'A21', 'A');

		$total = self::fila($seccion, 152);
		self::assertSame([[3], range(4, 11)], [$total['ilegibles'], $total['celdas']]);
		self::assertSame([8.0], self::figures($seccion, 152, '2026-03', 1));
	}

	public function testAFigureOnlyABlankColumnOfATotalWouldHaveGivesTheSeccionNone(): void {
		self::loadStock(self::deis(2, '15000010', [1 => '10.3']));

		$seccion = self::seccion('B', 'D16', 'D');

		$total = self::fila($seccion, 9);
		self::assertSame([[3], [4]], [$total['ilegibles'], $total['celdas']]);
		self::assertNull($seccion['fecha']);
		self::assertFalse(self::conCifras('D', 'D16')['B']);
	}

	/** Figures no total of the sección adds do not give it one. */
	public function testASeccionOfTotalsWithNoneOfTheirCellsHasNoFigure(): void {
		self::loadOfficial('D', 2027, self::deis(4, '15080014', [5 => '2.5']));

		self::assertNull(self::seccion('E', 'D15', 'D')['fecha']);
		self::assertFalse(self::conCifras('D', 'D15')['E']);
	}
}
