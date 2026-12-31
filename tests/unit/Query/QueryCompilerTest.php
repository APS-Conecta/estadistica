<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Unit\Query;

use OCA\Estadistica\Query\QueryCompiler;
use OCA\Estadistica\Query\QuerySpec;
use OCA\Estadistica\Service\YearWindow;
use PHPUnit\Framework\TestCase;

/**
 * Exact SQL (acceptance a16): the establishment's series over its rows as the
 * planillas overlay them (docs/adr/0010, docs/adr/0014), month by month, in a
 * statement that carries no value from the spec, only placeholders.
 */
final class QueryCompilerTest extends TestCase {
	private const YEAR = 2026;

	/** The fabricated local establishment (fixtures run 900001 and up). */
	private const ESTAB = 900001;

	/** Meta I's shape: an October-to-September window, two columns. */
	private static function spec(string $fuente = 'rem-a', string $desde = '2025-10', string $hasta = '2026-09', array $codigos = ['02010420', '03500366']): QuerySpec {
		return QuerySpec::from($fuente, ['desde' => $desde, 'hasta' => $hasta], $codigos, ['col08', 'col09'], self::YEAR);
	}

	public function testTheSeriesIsOneEstablishmentsOverItsPlanillasByMonth(): void {
		self::assertSame(
			[
				'sql' => 'SELECT r.anio, r.mes, sum(CASE WHEN COALESCE(r.col08, r.col09) IS NOT NULL THEN COALESCE(r.col08, 0) + COALESCE(r.col09, 0) END) AS valor'
					. ' FROM ' . QueryCompiler::local() . ' r WHERE r.serie = ? AND r.anio BETWEEN ? AND ? AND r.anio * 100 + r.mes BETWEEN ? AND ?'
					. ' AND r.codigo = ANY(CAST(? AS text[])) AND r.estab = ?' . QueryCompiler::DESDE . ' GROUP BY r.anio, r.mes ORDER BY r.anio, r.mes',
				'params' => ['A', 2025, 2026, 202510, 202609, '{"02010420","03500366"}', self::ESTAB, YearWindow::EARLIEST],
			],
			QueryCompiler::compile(self::spec(), self::ESTAB),
		);
	}

	/** a16: the SQL is the same whatever the values, and none of them is in it. */
	public function testTheSqlCarriesNoValueFromTheSpec(): void {
		$one = QueryCompiler::compile(self::spec(), self::ESTAB);
		$other = QueryCompiler::compile(self::spec('rem-p', '2012-02', '2013-07', ['P1206010', 'A0200002', 'x.y-z']), 900002);

		self::assertSame($one['sql'], $other['sql']);
		self::assertSame(['P', 2012, 2013, 201202, 201307, '{"P1206010","A0200002","x.y-z"}', 900002, YearWindow::EARLIEST], $other['params']);
		self::assertStringNotContainsString("'", $one['sql'], 'no string literal at all');
		foreach (['2025', '2026', '202510', '02010420', '03500366', (string)self::ESTAB] as $value) {
			self::assertStringNotContainsString($value, $one['sql']);
		}
	}

	/** A month whose chosen cells are all blank sums to NULL: it is no point, never 0. */
	public function testAMonthWithNothingReportedIsNoPoint(): void {
		self::assertSame(
			[['mes' => '2025-10', 'valor' => 12.5], ['mes' => '2026-01', 'valor' => 0.0]],
			QueryCompiler::points([
				['anio' => 2025, 'mes' => 10, 'valor' => '12.500000'],
				['anio' => '2025', 'mes' => '11', 'valor' => null],
				['anio' => '2026', 'mes' => '1', 'valor' => '0'],
			]),
		);
	}
}
