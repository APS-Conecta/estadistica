<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Service\Archivos;
use OCA\Estadistica\Service\Sources;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Server;

/**
 * The Archivos de la unidad against the instance's real Files and PostgreSQL
 * (docs/adr/0011): a CSV registered by path becomes a fuente that GET fuentes
 * lists (Sources), its cifras are stored in the long table, and a file of the
 * wrong shape or over a limit is refused whole with nothing stored. The
 * figures sit in 2096: that year belongs to this test.
 *
 * The user is `admin`, the only account compose.dev.yaml creates.
 */
final class ArchivosTest extends IntegrationTestCase {
	private const UID = 'admin';

	private const FOLDER = 'estadistica-archivos-test';

	/** A unit's table in Excel es-CL's dialect: a daily date, an Excel date, Chilean and plain separators, blanks. */
	private const CONTROLES = "\u{FEFF}Mes;Sector;Controles;Inasistencias\r\n"
		. "15-01-2096;Norte;1.234,5;\r\n"
		. "2096-01;\"Sur; costa\";1234.5;3\r\n"
		. "\r\n"
		. "71630;Norte;7;2\r\n"
		. "2096-03;Norte;;\r\n";

	private Folder $folder;

	protected function setUp(): void {
		parent::setUp();
		$this->folder = Server::get(IRootFolder::class)->getUserFolder(self::UID)->newFolder(self::FOLDER);
	}

	protected function tearDown(): void {
		foreach ($this->archivos()->status() as $archivo) {
			$this->archivos()->remove($archivo['id']);
		}
		$this->folder->delete();
		parent::tearDown();
	}

	private function archivos(): Archivos {
		return $this->archivosFor(self::UID);
	}

	/** $content saved in the test folder as $name, at $mtime. */
	private function save(string $name, string $content, int $mtime = 1790000000): File {
		$file = $this->folder->newFile($name, $content);
		$file->touch($mtime);

		return $file;
	}

	/** @return list<array{int, int, string, string, string}> the stored cifras of $file: anio, mes, dimensions, column, value */
	private function cifras(File $file): array {
		return array_map(
			static fn (array $row): array => [(int)$row['anio'], (int)$row['mes'], (string)$row['dimensiones'], (string)$row['columna'], (string)$row['valor']],
			$this->db()->executeQuery(
				'SELECT anio, mes, dimensiones, columna, valor FROM *PREFIX*estadistica_archivo_cifra WHERE file_id = ? ORDER BY anio, mes, columna, dimensiones',
				[$file->getId()],
			)->fetchAll(),
		);
	}

	/** @return array<string, array<string, mixed>> GET fuentes, by id */
	private static function fuentes(): array {
		return array_column(Server::get(Sources::class)->all(), null, 'id');
	}

	public function testARegisteredCsvIsAFuenteThatGetFuentesListsWithItsColumns(): void {
		$file = $this->save('controles.csv', self::CONTROLES);

		$this->archivos()->register('/' . self::FOLDER . '/controles.csv', 'Controles por sector');

		$id = 'archivo-' . $file->getId();
		self::assertSame([
			'id' => $id,
			'nombre' => 'Controles por sector',
			'origen' => 'archivo de la unidad, guardado el 21-09-2026',
			'fecha_corte' => '2096-02',
			'filas' => 4,
			'estado' => 'ok',
			'anios' => [],
			'tipo' => 'archivo',
			'archivo' => ['rechazo' => null, 'dimensiones' => ['Sector'], 'numericas' => ['Controles', 'Inasistencias']],
		], self::fuentes()[$id] ?? null);
		self::assertSame('sistema', self::fuentes()['rem-a']['tipo']);
		self::assertSame(
			['dimensiones' => ['Sector' => ['Norte', 'Sur; costa']]],
			Server::get(Sources::class)->one($id, null)['catalogo'],
		);
	}

	public function testADailyDateCountsInItsMonthABlankIsSinInformarAndBothSeparatorsRead(): void {
		$file = $this->save('controles.csv', self::CONTROLES);

		$this->archivos()->register('/' . self::FOLDER . '/controles.csv', 'Controles por sector');

		self::assertSame([
			[2096, 1, '{"Sector":"Norte"}', 'Controles', '1234.500000'],
			[2096, 1, '{"Sector":"Sur; costa"}', 'Controles', '1234.500000'],
			[2096, 1, '{"Sector":"Sur; costa"}', 'Inasistencias', '3.000000'],
			[2096, 2, '{"Sector":"Norte"}', 'Controles', '7.000000'],
			[2096, 2, '{"Sector":"Norte"}', 'Inasistencias', '2.000000'],
		], $this->cifras($file));
	}

	/** @return array<string, array{string, string}> a file's content, and the reason it is refused whole */
	public static function refusals(): array {
		$wide = implode(';', ['mes', ...array_map(static fn (int $i): string => "c$i", range(1, 50))]);

		return [
			'an empty file' => ['', 'El archivo no tiene una columna «mes», «periodo» ni «fecha» en su primera fila. Nada se guardó.'],
			'no month column' => ["Sector;Controles\nNorte;4\n", 'El archivo no tiene una columna «mes», «periodo» ni «fecha» en su primera fila. Nada se guardó.'],
			'two month columns' => ["Mes;Fecha;Controles\n2096-01;2096-01;4\n", 'El archivo tiene más de una columna de mes: «Mes» y «Fecha». Deje una sola. Nada se guardó.'],
			'a row with no readable month' => ["Mes;Controles\n2096-01;4\nmarzo;5\n", 'Fila 3, columna «Mes»: «marzo» no es un mes como 2096-03, una fecha como 15-03-2096 ni una fecha de Excel. Nada se guardó.'],
			'a month past 2099' => ["Mes;Controles\n2096-01;4\n202601;5\n", 'Fila 3, columna «Mes»: «202601» no es un mes como 2096-03, una fecha como 15-03-2096 ni una fecha de Excel. Nada se guardó.'],
			'text in a number column' => ["Mes;Controles\n2096-01;4\n2096-02;diez\n2096-03;6\n", 'Fila 3, columna «Controles»: «diez» es texto en una columna de números, que lleva solo números o celdas en blanco. Nada se guardó.'],
			'a column with no name' => ["Mes;;Controles\n2096-01;a;4\n", 'La columna 2 de la primera fila no tiene nombre. Nada se guardó.'],
			'two columns of one name' => ["Mes;Controles;controles\n2096-01;4;5\n", 'Dos columnas se llaman «controles». Nada se guardó.'],
			'a row of another width' => ["Mes;Sector;Controles\n2096-01;Norte\n", 'Fila 2: trae 2 columnas, y la primera fila 3. Nada se guardó.'],
			'over 50 columns' => ["$wide\n", 'El archivo tiene 51 columnas: el máximo es 50. Nada se guardó.'],
			'a number of 15 integer digits' => ["Mes;Controles\n2096-01;4\n2096-02;123.456.789.012.345\n", 'Fila 3, columna «Controles»: «123.456.789.012.345» tiene más de 14 dígitos enteros: el máximo es 14. Nada se guardó.'],
			'a number column named in 256 characters' => ['Mes;' . str_repeat('c', 256) . "\n2096-01;4\n", 'El nombre de la columna «' . str_repeat('c', 40) . '» tiene más de 255 caracteres: el máximo es 255. Nada se guardó.'],
			'over 1,000,000 rows' => ["Mes;Controles\n" . str_repeat("2096-01;1\n", 1000001), 'El archivo tiene más de 1.000.000 filas: el máximo es 1.000.000. Nada se guardó.'],
		];
	}

	/** @dataProvider refusals */
	public function testAFileOfTheWrongShapeIsRefusedWholeAndNothingIsStored(string $content, string $reason): void {
		$file = $this->save('mal.csv', $content);

		try {
			$this->archivos()->register('/' . self::FOLDER . '/mal.csv', 'Mal');
			self::fail('the file was registered');
		} catch (RefusedException $e) {
			self::assertSame($reason, $e->getMessage());
		}

		self::assertSame([], $this->archivos()->status());
		self::assertSame([], $this->cifras($file));
	}

	public function testAFileOver50MbIsRefusedWholeAndNothingIsStored(): void {
		$content = "Mes;Controles\n" . str_repeat("2096-01;1\n", (int)ceil(50 * 1024 * 1024 / 10));
		$file = $this->save('grande.csv', $content);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('El archivo pesa más de 50 MB: el máximo es 50 MB. Nada se guardó.');

		try {
			$this->archivos()->register('/' . self::FOLDER . '/grande.csv', 'Grande');
		} finally {
			self::assertSame([], $this->archivos()->status());
			self::assertSame([], $this->cifras($file));
		}
	}

	public function testAMovedAndRenamedFileKeepsItsFuente(): void {
		$file = $this->save('controles.csv', self::CONTROLES);
		$this->archivos()->register('/' . self::FOLDER . '/controles.csv', 'Controles por sector');

		$this->folder->newFolder('2096');
		$file->move($this->folder->getPath() . '/2096/controles enero.csv');

		$id = 'archivo-' . $file->getId();
		self::assertSame('Controles por sector', self::fuentes()[$id]['nombre'] ?? null);
		self::assertSame(['/' . self::FOLDER . '/2096/controles enero.csv'], array_column($this->archivos()->status(), 'path'));

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('Ese archivo ya es la fuente «Controles por sector».');
		$this->archivos()->register('/' . self::FOLDER . '/2096/controles enero.csv', 'Otra vez');
	}

	public function testARemovedFuenteTakesItsCifrasWithIt(): void {
		$file = $this->save('controles.csv', self::CONTROLES);
		$this->archivos()->register('/' . self::FOLDER . '/controles.csv', 'Controles por sector');

		$this->archivos()->remove('archivo-' . $file->getId());

		self::assertArrayNotHasKey('archivo-' . $file->getId(), self::fuentes());
		self::assertSame([], $this->cifras($file));
		self::assertTrue($file->getStorage()->file_exists($file->getInternalPath()), 'the file itself stays in Files');
	}

	/** @return array<string, array{string, string, string}> a path, a name, and why registering them is refused */
	public static function badRequests(): array {
		return [
			'no such file' => ['/' . self::FOLDER . '/no existe.csv', 'Controles', 'No se encontró ese archivo en sus archivos de Nextcloud.'],
			'a folder' => ['/' . self::FOLDER, 'Controles', 'Eso es una carpeta: elija el archivo CSV.'],
			'no name' => ['/' . self::FOLDER . '/controles.csv', '  ', 'Dele a la fuente un nombre de hasta 100 caracteres.'],
		];
	}

	/** @dataProvider badRequests */
	public function testARegistrationWithoutAFileOrANameIsRefused(string $path, string $nombre, string $reason): void {
		$this->save('controles.csv', self::CONTROLES);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage($reason);

		$this->archivos()->register($path, $nombre);
	}
}
