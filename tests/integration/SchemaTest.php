<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCP\BackgroundJob\IJobList;
use OCP\Files\IRootFolder;
use OCP\Server;

/**
 * The lookups that read a table that grows have an index behind them
 * (Version000010). What only the migrated database can show: the index
 * exists, on the columns the lookup leads with; and a column a later step
 * adds is there, and a column it widens is wide, on an install upgraded to it,
 * and what a step drops is gone.
 */
final class SchemaTest extends IntegrationTestCase {
	/** @return array<string, array{string, string, string}> table, index, its columns as pg_indexes prints them */
	public static function indexes(): array {
		return [
			'the upsert\'s arbiter (IngestStateMapper::markPending)' => ['estadistica_ingest', 'estad_ingest_key_idx', '(anio, serie)'],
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

	private const DROPPED = ['estadistica_archivo', 'estadistica_archivo_cifra', 'estadistica_question', 'estadistica_dashboard'];

	/** @return list<string> those of DROPPED the database has */
	private function tablesLeft(): array {
		return array_values(array_filter(self::DROPPED, fn (string $table): bool => $this->db()->tableExists($table)));
	}

	/** @return list<string> */
	private function dictionaryColumns(): array {
		return $this->db()->executeQuery(
			'SELECT column_name FROM information_schema.columns WHERE table_name = ?',
			[$this->prefixedTable('estadistica_dictionary')],
		)->fetchFirstColumn();
	}

	/** @return list<string> the classes of this app's queued jobs */
	private function queued(): array {
		return $this->db()->executeQuery("SELECT class FROM *PREFIX*jobs WHERE class LIKE 'OCA_Estadistica_%' ORDER BY id")->fetchFirstColumn();
	}

	/**
	 * An install updated with a row in each table, as steps 7 and 15 to 17 left
	 * them, and a queued read of the registered file: no table and no read
	 * stays, and the file is still in Files. Saved again, it queues nothing.
	 */
	public function testTheStepThatDropsTablesLeavesNeitherRowsNorQueuedReadsAndKeepsTheFile(): void {
		self::assertSame([], $this->tablesLeft(), 'a fresh install has none');
		self::assertNotContains('sheets', $this->dictionaryColumns());
		$files = Server::get(IRootFolder::class)->getUserFolder('admin');
		$name = 'unidad-' . bin2hex(random_bytes(4)) . '.csv';
		$file = $files->newFile($name, "Mes;Sector;Controles\n2026-01;Norte;7\n");
		$drop = '000022Date20261229233000';
		try {
			foreach (['000007Date20260928000000', '000015Date20261128120000', '000016Date20261129120000', '000017Date20261129180000'] as $step) {
				$this->runStep($step);
			}
			self::assertSame(self::DROPPED, $this->tablesLeft());
			$this->db()->executeStatement('ALTER TABLE *PREFIX*estadistica_dictionary ADD COLUMN sheets TEXT');
			$this->db()->executeStatement('CREATE INDEX estad_code_hoja_idx ON *PREFIX*estadistica_code (serie, hoja, anio)');
			foreach ([
				"estadistica_archivo (file_id, owner, nombre, mtime, filas, dimensiones, numericas, checked_at) VALUES (?, 'admin', 'Controles', 1, 1, '[\"Sector\"]', '[\"Controles\"]', 1)" => [$file->getId()],
				"estadistica_archivo_cifra (file_id, anio, mes, dimensiones, columna, valor) VALUES (?, 2026, 1, '{\"Sector\": \"Norte\"}', 'Controles', 7)" => [$file->getId()],
				"estadistica_question (title, spec, chart, owner, updated_at) VALUES ('Controles', '{}', 'barra', 'admin', 1)" => [],
				"estadistica_dashboard (title, layout, owner, updated_at) VALUES ('Metas', '[]', 'admin', 1)" => [],
			] as $row => $values) {
				$this->db()->executeStatement("INSERT INTO *PREFIX*$row", $values);
			}
			Server::get(IJobList::class)->add('OCA\Estadistica\BackgroundJob\ArchivoJob', 'archivo-' . $file->getId());

			$this->runStep($drop);

			self::assertSame([], $this->tablesLeft());
			self::assertNotContains('sheets', $this->dictionaryColumns());
			self::assertFalse($this->db()->executeQuery("SELECT 1 FROM pg_indexes WHERE indexname = 'estad_code_hoja_idx'")->fetchOne());
			$left = $this->queued();
			self::assertNotContains('OCA\Estadistica\BackgroundJob\ArchivoJob', $left);
			self::assertTrue($files->nodeExists($name));
			$file->putContent("Mes;Sector;Controles\n2026-01;Norte;8\n");
			self::assertSame($left, $this->queued());
		} finally {
			$file->delete();
			$this->runStep($drop);
		}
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

	/** An install upgraded past the step before gets the table of the hojas, and it takes a serie of two letters. */
	public function testTheHojasStepMakesItsTableOnAnInstallThatLacksIt(): void {
		$this->db()->executeStatement('DROP TABLE *PREFIX*estadistica_hoja');

		$this->runStep('000023Date20261231180000');

		$key = $this->db()->executeQuery('SELECT indexdef FROM pg_indexes WHERE tablename = ?', [$this->prefixedTable('estadistica_hoja')])->fetchFirstColumn();
		self::assertCount(1, $key);
		self::assertStringEndsWith('(anio, serie, hoja)', $key[0]);
		self::assertSame(2, $this->serieLength('estadistica_hoja'));
	}

	/** @dataProvider serieTables */
	public function testASerieTakesTwoLetters(string $table): void {
		self::assertSame(2, $this->serieLength($table));
	}
}
