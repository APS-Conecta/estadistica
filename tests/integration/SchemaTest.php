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
 * adds is there, and a column it widens is wide, on an install upgraded to it.
 */
final class SchemaTest extends IntegrationTestCase {
	/** @return array<string, array{string, string, string}> table, index, its columns as pg_indexes prints them */
	public static function indexes(): array {
		return [
			'the upsert\'s arbiter (IngestStateMapper::markPending)' => ['estadistica_ingest', 'estad_ingest_key_idx', '(anio, serie)'],
			'a hoja\'s códigos (Catalog::scope)' => ['estadistica_code', 'estad_code_hoja_idx', '(serie, hoja, anio)'],
			'the preguntas, newest first' => ['estadistica_question', 'estad_question_upd_idx', '(updated_at, id)'],
			'the tableros, newest first' => ['estadistica_dashboard', 'estad_dashboard_upd_idx', '(updated_at, id)'],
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

	/** @return list<string> the classes of this app's queued jobs */
	private function queued(): array {
		return $this->db()->executeQuery("SELECT class FROM *PREFIX*jobs WHERE class LIKE 'OCA_Estadistica_%' ORDER BY id")->fetchFirstColumn();
	}

	/**
	 * An install updated with a unit's file registered, as steps 15 to 17 left
	 * it: neither table nor queued read stays, and the file is still in Files.
	 * A CSV saved from then on queues nothing.
	 */
	public function testTheStepThatDropsTheUnitFilesLeavesNothingBehindButTheFile(): void {
		$tables = fn (): array => $this->db()->executeQuery(
			'SELECT table_name FROM information_schema.tables WHERE table_name IN (?, ?)',
			[$this->prefixedTable('estadistica_archivo'), $this->prefixedTable('estadistica_archivo_cifra')],
		)->fetchFirstColumn();
		self::assertSame([], $tables(), 'a fresh install has neither');
		$files = Server::get(IRootFolder::class)->getUserFolder('admin');
		$name = 'unidad-' . bin2hex(random_bytes(4)) . '.csv';
		$file = $files->newFile($name, "Mes;Sector;Controles\n2026-01;Norte;7\n");
		try {
			foreach (['000015Date20261128120000', '000016Date20261129120000', '000017Date20261129180000'] as $step) {
				$this->runStep($step);
			}
			self::assertCount(2, $tables());
			$this->db()->executeStatement(
				'INSERT INTO *PREFIX*estadistica_archivo_cifra (file_id, anio, mes, dimensiones, columna, valor) VALUES (?, 2026, 1, ?, ?, 7)',
				[$file->getId(), '{"Sector": "Norte"}', 'Controles'],
			);
			Server::get(IJobList::class)->add('OCA\Estadistica\BackgroundJob\ArchivoJob', $file->getId());

			$this->runStep('000022Date20261229233000');

			self::assertSame([], $tables());
			$left = $this->queued();
			self::assertNotContains('OCA\Estadistica\BackgroundJob\ArchivoJob', $left);
			self::assertTrue($files->nodeExists($name));
			$file->putContent("Mes;Sector;Controles\n2026-01;Norte;8\n");
			self::assertSame($left, $this->queued());
		} finally {
			$file->delete();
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

	/** @dataProvider serieTables */
	public function testASerieTakesTwoLetters(string $table): void {
		self::assertSame(2, $this->serieLength($table));
	}
}
