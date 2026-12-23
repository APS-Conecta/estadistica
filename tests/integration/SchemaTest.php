<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

/**
 * The lookups that read a table that grows have an index behind them
 * (Version000010). What only the migrated database can show: the index
 * exists, on the columns the lookup leads with; and a column a later step
 * adds is there, and a column it widens is wide, on an install upgraded to it.
 */
final class SchemaTest extends IntegrationTestCase {
	/** @return array<string, array{string, string, string}> table, index, its columns as pg_indexes prints them */
	public static function indexes(): array {
		return [
			'the upsert\'s arbiter (IngestStateMapper::markPending)' => ['estadistica_ingest', 'estad_ingest_key_idx', '(anio, serie)'],
			'a hoja\'s códigos (Catalog::scope)' => ['estadistica_code', 'estad_code_hoja_idx', '(hoja, serie, anio)'],
			'the preguntas, newest first' => ['estadistica_question', 'estad_question_upd_idx', '(updated_at, id)'],
			'the tableros, newest first' => ['estadistica_dashboard', 'estad_dashboard_upd_idx', '(updated_at, id)'],
			'an Archivo de la unidad\'s cifras by mes (docs/adr/0011)' => ['estadistica_archivo_cifra', 'estad_archivo_cifra_mes_idx', '(file_id, anio, mes)'],
		];
	}

	/** @dataProvider indexes */
	public function testTheLookupHasItsIndex(string $table, string $index, string $columns): void {
		$definition = $this->db()->executeQuery(
			'SELECT indexdef FROM pg_indexes WHERE tablename = ? AND indexname = ?',
			[$this->prefixedTable($table), $index],
		)->fetchOne();

		self::assertIsString($definition, "$table has no $index");
		self::assertStringEndsWith($columns, $definition);
	}

	/** @return list<string> estadistica_archivo's columns */
	private function archivoColumns(): array {
		return $this->db()->executeQuery(
			'SELECT column_name FROM information_schema.columns WHERE table_name = ?',
			[$this->prefixedTable('estadistica_archivo')],
		)->fetchFirstColumn();
	}

	/** @return array<string, array{string, string}> a migration step, and the estadistica_archivo column it adds */
	public static function archivoSteps(): array {
		return [
			'000016 gives an Archivo its sheet' => ['000016Date20261129120000', 'hoja'],
			'000017 gives an Archivo the etag of its last read version' => ['000017Date20261129180000', 'etag'],
		];
	}

	/**
	 * A fresh install runs every step, as instance-up does; an install upgraded
	 * past the step before runs $step, which gives estadistica_archivo $column.
	 *
	 * @dataProvider archivoSteps
	 */
	public function testAnArchivoStepAddsItsColumnOnAnInstallThatLacksIt(string $step, string $column): void {
		self::assertContains($column, $this->archivoColumns());

		$this->db()->executeStatement('ALTER TABLE *PREFIX*estadistica_archivo DROP COLUMN ' . $column);
		$this->runStep($step);

		self::assertContains($column, $this->archivoColumns());
	}

	/** An install upgraded past the step before gets the columns «Configuración» types into. */
	public function testTheCommitmentsStepAddsItsColumnsOnAnInstallThatLacksThem(): void {
		$columns = fn (): array => $this->db()->executeQuery(
			'SELECT column_name FROM information_schema.columns WHERE table_name = ?',
			[$this->prefixedTable('estadistica_commitment')],
		)->fetchFirstColumn();
		$key = fn (): array => $this->db()->executeQuery(
			'SELECT indexname, indexdef FROM pg_indexes WHERE tablename = ? AND indexdef LIKE ?',
			[$this->prefixedTable('estadistica_commitment'), 'CREATE UNIQUE INDEX%'],
		)->fetch();
		$name = $key()['indexname'];
		$this->db()->executeStatement("ALTER TABLE *PREFIX*estadistica_commitment DROP CONSTRAINT $name, DROP COLUMN metas, DROP COLUMN numerador, DROP COLUMN proyeccion, DROP COLUMN cumplio");
		$this->db()->executeStatement('ALTER TABLE *PREFIX*estadistica_commitment ADD PRIMARY KEY (anio, codigo, estab)');

		$this->runStep('000020Date20261223000000');

		self::assertSame([], array_diff(['metas', 'numerador', 'proyeccion', 'cumplio'], $columns()));
		self::assertStringEndsWith('(anio, codigo, estab, metas)', $key()['indexdef']);
	}

	/** @dataProvider serieTables */
	public function testASerieTakesTwoLetters(string $table): void {
		self::assertSame(2, $this->serieLength($table));
	}
}
