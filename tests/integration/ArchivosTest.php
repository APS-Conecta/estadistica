<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Tests\Integration;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\BackgroundJob\ArchivoJob;
use OCA\Estadistica\BackgroundJob\RemJob;
use OCA\Estadistica\Controller\ApiController;
use OCA\Estadistica\Domain\Establishment;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Goals\Goals;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Query\QuerySpec;
use OCA\Estadistica\Rem\DeisRepository;
use OCA\Estadistica\Service\Archivos;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Tests\Unit\Xlsx\XlsxFixture;
use OCP\AppFramework\Http;
use OCP\BackgroundJob\IJobList;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Server;
use ReflectionMethod;
use ZipArchive;

/**
 * The Archivos de la unidad against the instance's real Files and PostgreSQL
 * (docs/adr/0011): a CSV registered by path becomes a fuente that GET fuentes
 * lists (Sources), its cifras are stored in the long table, and a file of the
 * wrong shape or over a limit is refused whole with nothing stored. The
 * figures sit in 2096: that year belongs to this test. A consulta's periodo
 * ends by the current year, so the file it asks sits in 2025: its cifras are
 * its own file's, whatever year they hold.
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

	/**
	 * CONTROLES as a workbook's second sheet: its dates as Excel's day counts (71604 is 15-01-2096, 71630.75 an
	 * evening of 10-02-2096), its numbers as Excel saves them, two of them formula cells, and its blank row left out.
	 * The first sheet is another table: 1.234 is one point two three four, as Excel saves it.
	 */
	private const WORKBOOK = [
		'Portada' => [1 => ['A' => 'Mes', 'B' => 'Altas'], 2 => ['A' => '2096-05', 'B' => 1.234]],
		'Controles' => [
			1 => ['A' => 'Mes', 'B' => 'Sector', 'C' => 'Controles', 'D' => 'Inasistencias'],
			2 => ['A' => 71604, 'B' => 'Norte', 'C' => 1234.5],
			3 => ['A' => '2096-01', 'B' => 'Sur; costa', 'C' => ['C2', 1234.5], 'D' => 3],
			5 => ['A' => 71630.75, 'B' => 'Norte', 'C' => 7, 'D' => ['D3-1', 2]],
			6 => ['A' => '2096-03', 'B' => 'Norte'],
		],
	];

	/**
	 * The file a consulta asks (2025; a blank cell is no cifra), and what it
	 * holds for Programa «Cardio», Controles + Inasistencias, summed by hand:
	 * 2025-01 Norte 10 + 1 = 11, Sur 7 + 2 = 9; 2025-02 Norte 3, Sur 4.
	 */
	private const PROGRAMAS = "Mes;Sector;Programa;Controles;Inasistencias\n"
		. "2025-01;Norte;Cardio;10;1\n"
		. "2025-01;Norte;Resp;5;\n"
		. "2025-01;Sur;Cardio;7;2\n"
		. "15-02-2025;Norte;Cardio;3;\n"
		. "2025-02;Sur;Cardio;;4\n"
		. "2025-02;Sur;Resp;20;1\n";

	private Folder $folder;

	/** @var list<int> the preguntas a test saved, deleted after it */
	private array $preguntas = [];

	protected function setUp(): void {
		parent::setUp();
		$this->folder = Server::get(IRootFolder::class)->getUserFolder(self::UID)->newFolder(self::FOLDER);
	}

	protected function tearDown(): void {
		foreach ($this->archivos()->status() as $archivo) {
			$this->archivos()->remove($archivo['id']);
		}
		foreach ($this->preguntas as $pregunta) {
			$this->savedFor(self::UID)->deleteQuestion($pregunta);
		}
		Server::get(IJobList::class)->remove(ArchivoJob::class);
		$this->folder->delete();
		XlsxFixture::cleanup();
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

	/** CONTROLES saved and registered as «Controles por sector»; its fuente id. */
	private function controles(): string {
		$id = 'archivo-' . $this->save('controles.csv', self::CONTROLES)->getId();
		$this->archivos()->register('/' . self::FOLDER . '/controles.csv', 'Controles por sector');

		return $id;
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
			'archivo' => ['rechazo' => null, 'rechazado_el' => null, 'dimensiones' => ['Sector'], 'numericas' => ['Controles', 'Inasistencias']],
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

	/** Registering $file (sheet $hoja of an XLSX) is refused with $reason, and nothing is stored. */
	private function assertRefusedWhole(File $file, string $hoja, string $reason): void {
		try {
			$this->archivos()->register('/' . self::FOLDER . '/' . $file->getName(), 'Mal', $hoja);
			self::fail('the file was registered');
		} catch (RefusedException $e) {
			self::assertSame($reason, $e->getMessage());
		}

		self::assertSame([], $this->archivos()->status());
		self::assertSame([], $this->cifras($file));
	}

	/** $sheets saved in the test folder as the workbook $name. */
	private function saveWorkbook(string $name, array $sheets): File {
		return $this->save($name, (string)file_get_contents(XlsxFixture::workbook($sheets)));
	}

	/** @return list<?string> the sheet each registered file was read from */
	private function hojas(): array {
		return $this->db()->executeQuery('SELECT hoja FROM *PREFIX*estadistica_archivo ORDER BY file_id')->fetchFirstColumn();
	}

	public function testAnXlsxRegistersByItsChosenSheetAndReadsTheCifrasOfTheEquivalentCsv(): void {
		$csv = $this->save('controles.csv', self::CONTROLES);
		$this->archivos()->register('/' . self::FOLDER . '/controles.csv', 'Controles en CSV');
		$xlsx = $this->saveWorkbook('controles.xlsx', self::WORKBOOK);

		self::assertSame(['Portada', 'Controles'], $this->archivos()->sheets('/' . self::FOLDER . '/controles.xlsx'));
		$this->archivos()->register('/' . self::FOLDER . '/controles.xlsx', 'Controles en Excel', 'Controles');

		self::assertNotSame([], $this->cifras($csv));
		self::assertSame($this->cifras($csv), $this->cifras($xlsx));
		self::assertSame([null, 'Controles'], $this->hojas());
		$fuente = self::fuentes()['archivo-' . $xlsx->getId()] ?? [];
		self::assertSame(['2096-02', 4], [$fuente['fecha_corte'] ?? null, $fuente['filas'] ?? null]);
	}

	public function testAnXlsxTextCellIsReadAsTheEquivalentCsvCell(): void {
		$file = $this->saveWorkbook('sectores.xlsx', ['Hoja1' => [
			1 => ['A' => 'Mes', 'B' => 'Sector', 'C' => 'Controles'],
			2 => ['A' => '2096-01', 'B' => 'Norte', 'C' => '1.234'],
			3 => ['A' => '2096-01', 'B' => '1.5', 'C' => '1.234'],
		]]);

		$this->archivos()->register('/' . self::FOLDER . '/sectores.xlsx', 'Sectores', 'Hoja1');

		self::assertSame([
			[2096, 1, '{"Sector":"1.5"}', 'Controles', '1234.000000'],
			[2096, 1, '{"Sector":"Norte"}', 'Controles', '1234.000000'],
		], $this->cifras($file));
	}

	public function testTheSheetsOfAFileOver50MbAreRefused(): void {
		$this->save('grande.xlsx', str_repeat('x', 50 * 1024 * 1024 + 1));

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('El archivo pesa más de 50 MB: el máximo es 50 MB. Nada se guardó.');

		$this->archivos()->sheets('/' . self::FOLDER . '/grande.xlsx');
	}

	public function testAnXlsxRegisteredWithNoSheetChosenReadsItsFirst(): void {
		$file = $this->saveWorkbook('controles.xlsx', self::WORKBOOK);

		$this->archivos()->register('/' . self::FOLDER . '/controles.xlsx', 'Altas', '');

		self::assertSame([[2096, 5, '{}', 'Altas', '1.234000']], $this->cifras($file));
		self::assertSame(['Portada'], $this->hojas());
	}

	/** @return array<string, array{string, array<string, array<int, array<string, string|int>>>, string}> a sheet, a workbook, and why registering that sheet is refused */
	public static function refusedSheets(): array {
		return [
			'a sheet the workbook lacks' => ['Datos', self::WORKBOOK, 'El archivo no tiene una hoja «Datos». Nada se guardó.'],
			'text in a number column, counted by the sheet\'s rows' => ['Hoja1', ['Hoja1' => [1 => ['A' => 'Mes', 'B' => 'Controles'], 2 => ['A' => '2096-01', 'B' => 4], 4 => ['A' => '2096-02', 'B' => 'diez'], 5 => ['A' => '2096-03', 'B' => 6]]], 'Fila 4, columna «Controles»: «diez» es texto en una columna de números, que lleva solo números o celdas en blanco. Nada se guardó.'],
			'a RUT' => ['Hoja1', ['Hoja1' => [1 => ['A' => 'Mes', 'B' => 'Sector', 'C' => 'Controles'], 2 => ['A' => '2096-01', 'B' => '12.345.678-5', 'C' => 4]]], 'Fila 2, columna «Sector»: lleva un RUT. Estadística no guarda datos de personas. Nada se guardó.'],
		];
	}

	/**
	 * @dataProvider refusedSheets
	 * @param array<string, array<int, array<string, string|int>>> $sheets
	 */
	public function testAnXlsxSheetIsRefusedWholeWithItsReason(string $hoja, array $sheets, string $reason): void {
		$this->assertRefusedWhole($this->saveWorkbook('mal.xlsx', $sheets), $hoja, $reason);
	}

	/** @return array<string, array{string, float}> a part of the workbook, and the share of its size its zip declares */
	public static function partsPastTheirSize(): array {
		return [
			'the sheet' => ['xl/worksheets/sheet2.xml', 0.5],
			'the shared strings' => ['xl/sharedStrings.xml', 0.5],
			'the workbook part, declared empty' => ['xl/workbook.xml', 0],
			'a sheet nobody chose' => ['xl/worksheets/sheet1.xml', 0.5],
		];
	}

	/** @dataProvider partsPastTheirSize */
	public function testAnXlsxWhosePartInflatesPastItsDeclaredSizeIsRefusedWhole(string $part, float $share): void {
		$file = $this->save('mal.xlsx', (string)file_get_contents(XlsxFixture::declaring(XlsxFixture::workbook(self::WORKBOOK), $part, $share)));

		$this->assertRefusedWhole($file, 'Controles', 'El archivo no es una planilla Excel (.xlsx).');

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('El archivo no es una planilla Excel (.xlsx).');
		$this->archivos()->sheets('/' . self::FOLDER . '/mal.xlsx');
	}

	public function testAnXlsxWhoseSheetIsUnderAPasswordIsRefusedWhole(): void {
		$path = XlsxFixture::workbook(self::WORKBOOK);
		$zip = new ZipArchive();
		$zip->open($path);
		self::assertTrue($zip->setEncryptionName('xl/worksheets/sheet2.xml', ZipArchive::EM_AES_256, 'clave'));
		$zip->close();

		$this->assertRefusedWhole($this->save('mal.xlsx', (string)file_get_contents($path)), 'Controles', 'El archivo no es una planilla Excel (.xlsx).');
	}

	/** WORKBOOK, its «Controles» sheet padded until the parts inflate to $bytes. */
	private function inflatingTo(int $bytes): string {
		$path = XlsxFixture::workbook(self::WORKBOOK);
		$sheet = (string)tempnam(sys_get_temp_dir(), 'estadistica-sheet-');
		$zip = new ZipArchive();
		$zip->open($path);
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$bytes -= $zip->statIndex($i)['size'];
		}
		[$head, $rows] = explode('<sheetData>', (string)$zip->getFromName('xl/worksheets/sheet2.xml'));
		$target = fopen($sheet, 'wb');
		fwrite($target, $head . '<sheetData>');
		for (; $bytes > 0; $bytes -= $pad) {
			$pad = min($bytes, 1024 * 1024);
			fwrite($target, str_pad('<row/>', $pad));
		}
		fwrite($target, $rows);
		fclose($target);
		$zip->addFile($sheet, 'xl/worksheets/sheet2.xml');
		$zip->close();
		unlink($sheet);

		return (string)file_get_contents($path);
	}

	public function testAnXlsxThatInflatesTo256MbIsReadInLittleMemory(): void {
		$file = $this->save('controles.xlsx', $this->inflatingTo(256 * 1024 * 1024));
		memory_reset_peak_usage();
		$before = memory_get_usage();

		$this->archivos()->register('/' . self::FOLDER . '/controles.xlsx', 'Controles', 'Controles');

		self::assertCount(5, $this->cifras($file));
		self::assertLessThan(16 * 1024 * 1024, memory_get_peak_usage() - $before);
	}

	public function testAnXlsxThatInflatesPast256MbIsRefusedWhole(): void {
		$file = $this->save('grande.xlsx', $this->inflatingTo(256 * 1024 * 1024 + 1));

		$this->assertRefusedWhole($file, 'Controles', 'La planilla es demasiado grande para leerla (más de 256 MB descomprimida).');
	}

	/** @return array<string, array{string, string}> a file's content, and the reason it is refused whole */
	public static function refusals(): array {
		$wide = implode(';', ['mes', ...array_map(static fn (int $i): string => "c$i", range(1, 50))]);

		return [
			'an empty file' => ['', 'El archivo no tiene una columna «mes», «periodo» ni «fecha» en su primera fila. Nada se guardó.'],
			'no month column' => ["Sector;Controles\nNorte;4\n", 'El archivo no tiene una columna «mes», «periodo» ni «fecha» en su primera fila. Nada se guardó.'],
			'two month columns' => ["Mes;Fecha;Controles\n2096-01;2096-01;4\n", 'El archivo tiene más de una columna de mes: «Mes» y «Fecha». Deja una sola. Nada se guardó.'],
			'a row with no readable month' => ["Mes;Controles\n2096-01;4\nmarzo;5\n", 'Fila 3, columna «Mes»: «marzo» no es un mes como 2096-03, una fecha como 15-03-2096 ni una fecha de Excel. Nada se guardó.'],
			'an Excel date with a decimal comma' => ["Mes;Controles\n2096-01;4\n71630,75;5\n", 'Fila 3, columna «Mes»: «71630,75» no es un mes como 2096-03, una fecha como 15-03-2096 ni una fecha de Excel. Nada se guardó.'],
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

	/** A file of $rows rows whose «Paciente» column is distinct on every row. */
	private static function patients(int $rows): string {
		return "Mes;Paciente;Controles\n" . implode('', array_map(static fn (int $i): string => "2096-01;P$i;4\n", range(1, $rows)));
	}

	/**
	 * @return array<string, array{string, string}> a file holding a person's data, and the reason the identifier guard
	 *                                              refuses it whole
	 */
	public static function personData(): array {
		$person = ' Estadística no guarda datos de personas. Nada se guardó.';
		$headers = ['RUT', 'Nombre', 'APELLIDO', 'ficha', 'Fecha de Nacimiento', 'Dirección', 'direccion', 'TELÉFONO', 'telefono', 'Correo'];

		return [
			'a RUT with dots and dash' => ["Mes;Sector;Controles\n2096-01;12.345.678-5;4\n", 'Fila 2, columna «Sector»: lleva un RUT.' . $person],
			'a RUT of 7 digits' => ["Mes;Sector;Controles\n2096-01;1.234.567-4;4\n", 'Fila 2, columna «Sector»: lleva un RUT.' . $person],
			'a RUT with dots and no dash' => ["Mes;Sector;Controles\n2096-01;12.345.6785;4\n", 'Fila 2, columna «Sector»: lleva un RUT.' . $person],
			'a RUT with a dash' => ["Mes;Sector;Controles\n2096-01;Norte;4\n2096-02;11111111-1;4\n", 'Fila 3, columna «Sector»: lleva un RUT.' . $person],
			'a RUT with a check digit k' => ["Mes;Sector;Controles\n2096-01;10.000.013-k;4\n", 'Fila 2, columna «Sector»: lleva un RUT.' . $person],
			'a RUT with neither, in a number column' => ["Mes;Controles\n2096-01;4\n2096-02;123456785\n", 'Fila 3, columna «Controles»: lleva un RUT.' . $person],
			...array_combine(
				array_map(static fn (string $header): string => "the header «{$header}»", $headers),
				array_map(static fn (string $header): array => ["Mes;{$header};Controles\n2096-01;Norte;4\n", "La columna «{$header}» es un dato de una persona." . $person], $headers),
			),
			'a text column distinct on each of 10 rows' => [self::patients(10), 'La columna «Paciente» tiene un valor distinto en cada fila, como quien identifica a una persona.' . $person],
		];
	}

	/**
	 * @dataProvider refusals
	 * @dataProvider personData
	 */
	public function testARefusedFileIsRefusedWholeAndNothingIsStored(string $content, string $reason): void {
		$this->assertRefusedWhole($this->save('mal.csv', $content), '', $reason);
	}

	/** @return array<string, array{string}> a file the identifier guard lets through: no RUT, no person field, no identifier */
	public static function noPersonData(): array {
		return [
			'a RUT-like value with a wrong check digit' => ["Mes;Sector;Controles\n2096-01;12.345.678-6;4\n2096-02;Norte;123456786\n"],
			'a text column distinct on each of 9 rows' => [self::patients(9)],
			'a text column that repeats over 10 rows, with small counts' => ["Mes;Sector;Controles\n" . str_repeat("2096-01;Norte;1\n2096-02;Sur;2\n", 5)],
		];
	}

	/** @dataProvider noPersonData */
	public function testAFileHoldingNoPersonsDataIsRegistered(string $content): void {
		$file = $this->save('controles.csv', $content);

		$this->archivos()->register('/' . self::FOLDER . '/controles.csv', 'Controles');

		self::assertSame(['archivo-' . $file->getId()], array_column($this->archivos()->status(), 'id'));
		self::assertNotSame([], $this->cifras($file));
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

	public function testASavedFileIsReadAgainAndABurstOfSavesGivesOneReadOfTheLast(): void {
		$id = $this->controles();
		$file = $this->folder->get('controles.csv');

		foreach (['2096-04', '2096-05', '2096-06'] as $mes) {
			$file->putContent("Mes;Sector;Controles\n{$mes};Norte;5\n");
		}

		self::assertSame(1, self::runJobs(ArchivoJob::class, $id));
		self::assertSame([[2096, 6, '{"Sector":"Norte"}', 'Controles', '5.000000']], $this->cifras($file));
		self::assertSame(['2096-06', 1], [self::fuentes()[$id]['fecha_corte'], self::fuentes()[$id]['filas']]);
	}

	public function testAFileChangedWithoutAnEventIsReadOnTheHourlyTickByItsEtag(): void {
		$id = $this->controles();
		$file = $this->folder->get('controles.csv');

		// Written past Nextcloud's Files, then found by a scan, as `occ files:scan` finds it.
		$file->getStorage()->file_put_contents($file->getInternalPath(), "Mes;Sector;Controles\n2096-07;Norte;5\n");
		$file->getStorage()->getScanner()->scanFile($file->getInternalPath());
		self::assertSame(0, self::runJobs(ArchivoJob::class, $id), 'the change came with no event');

		// DEIS checked a moment ago, so the tick reads no further than the planillas and the Archivos de la unidad.
		$config = $this->appConfig();
		$checkedAt = $config->hasKey(Application::APP_ID, DeisRepository::KEY_CHECKED_AT)
			? $config->getValueInt(Application::APP_ID, DeisRepository::KEY_CHECKED_AT)
			: null;
		$config->setValueInt(Application::APP_ID, DeisRepository::KEY_CHECKED_AT, time());
		try {
			$job = Server::get(RemJob::class);
			(new ReflectionMethod($job, 'run'))->invoke($job, null);
		} finally {
			if ($checkedAt === null) {
				$config->deleteKey(Application::APP_ID, DeisRepository::KEY_CHECKED_AT);
			} else {
				$config->setValueInt(Application::APP_ID, DeisRepository::KEY_CHECKED_AT, $checkedAt);
			}
		}

		self::assertSame([[2096, 7, '{"Sector":"Norte"}', 'Controles', '5.000000']], $this->cifras($file));
	}

	public function testAFailingNewVersionKeepsTheLastGoodCifrasAndRecordsItsReasonAndTime(): void {
		$id = $this->controles();
		$file = $this->folder->get('controles.csv');
		$read = $this->cifras($file);

		$before = time();
		$file->putContent("Mes;Controles\n2096-01;4\n2096-02;diez\n2096-03;6\n");
		self::runJobs(ArchivoJob::class, $id);

		self::assertSame($read, $this->cifras($file));
		$fuente = self::fuentes()[$id];
		self::assertSame(['archivo de la unidad, guardado el 21-09-2026', '2096-02'], [$fuente['origen'], $fuente['fecha_corte']]);
		self::assertSame('Fila 3, columna «Controles»: «diez» es texto en una columna de números, que lleva solo números o celdas en blanco. Nada se guardó.', $fuente['archivo']['rechazo']);
		self::assertThat($fuente['archivo']['rechazado_el'], self::logicalAnd(self::greaterThanOrEqual($before), self::lessThanOrEqual(time())));
	}

	public function testADeletedFileKeepsItsCifrasMarkedElArchivoYaNoEsta(): void {
		$id = $this->controles();
		$file = $this->folder->get('controles.csv');
		$read = $this->cifras($file);

		$this->folder->get('controles.csv')->delete();
		$this->archivos()->catchUp();

		self::assertSame($read, $this->cifras($file));
		self::assertSame(['2096-02', 'El archivo ya no está.'], [self::fuentes()[$id]['fecha_corte'], self::fuentes()[$id]['archivo']['rechazo']]);
	}

	/** @return array<string, array{string, string, string}> a path, a name, and why registering them is refused */
	public static function badRequests(): array {
		return [
			'no such file' => ['/' . self::FOLDER . '/no existe.csv', 'Controles', 'No se encontró ese archivo en tus archivos de Nextcloud.'],
			'a folder' => ['/' . self::FOLDER, 'Controles', 'Eso es una carpeta: elige el archivo CSV o XLSX.'],
			'no name' => ['/' . self::FOLDER . '/controles.csv', '  ', 'Dale a la fuente un nombre de hasta 100 caracteres.'],
		];
	}

	/** @dataProvider badRequests */
	public function testARegistrationWithoutAFileOrANameIsRefused(string $path, string $nombre, string $reason): void {
		$this->save('controles.csv', self::CONTROLES);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage($reason);

		$this->archivos()->register($path, $nombre);
	}

	/** PROGRAMAS registered, as fuente id. */
	private function programas(): string {
		$file = $this->save('programas.csv', self::PROGRAMAS);
		$this->archivos()->register('/' . self::FOLDER . '/programas.csv', 'Programas');

		return 'archivo-' . $file->getId();
	}

	/**
	 * POST consultas' answer to a consulta over fuente $id, $changes over a
	 * whole year of Controles, for an install with no establishment.
	 *
	 * @param array<string, mixed> $changes
	 * @return array<string, mixed>
	 */
	private static function ask(string $id, array $changes = []): array {
		return Server::get(QueryExecutor::class)->answer(QuerySpec::from($changes + [
			'fuente' => $id,
			'periodo' => ['desde' => '2025-01', 'hasta' => '2025-12'],
			'filtros' => ['columnas' => ['Controles']],
		], 2026), Establishment::none());
	}

	public function testAConsultaOverAnArchivoFiltersGroupsAndSumsAsAsked(): void {
		$id = $this->programas();

		$answer = self::ask($id, [
			'filtros' => ['dimensiones' => ['Programa' => ['Cardio']], 'columnas' => ['Controles', 'Inasistencias']],
			'agrupar' => ['mes', 'Sector'],
		]);

		self::assertSame([
			['grupo' => ['2025-01', 'Norte'], 'valor' => 11.0, 'informantes' => 1],
			['grupo' => ['2025-01', 'Sur'], 'valor' => 9.0, 'informantes' => 1],
			['grupo' => ['2025-02', 'Norte'], 'valor' => 3.0, 'informantes' => 1],
			['grupo' => ['2025-02', 'Sur'], 'valor' => 4.0, 'informantes' => 1],
		], $answer['series']['local']);
		self::assertSame(['nacional' => null, 'pares' => null], array_diff_key($answer['series'], ['local' => true]));
		self::assertSame([$id, 'archivo'], [$answer['fuente']['id'], $answer['fuente']['tipo']]);
		// Every Controles, by year: 10 + 5 + 7 + 3 + 20.
		self::assertSame([['grupo' => [2025], 'valor' => 45.0, 'informantes' => 1]], self::ask($id, ['agrupar' => ['anio']])['series']['local']);
	}

	/** @return array<string, array{array<string, mixed>, string}> a consulta's change, and why it is refused over an Archivo de la unidad */
	public static function archivoRefusals(): array {
		return [
			'promedio_establecimiento' => [['metrica' => 'promedio_establecimiento'], 'Un Archivo de la unidad se resume solo con suma: el promedio por establecimiento divide por establecimientos, y el archivo es de una unidad.'],
			'an unknown number column' => [['filtros' => ['columnas' => ['Altas']]], 'El archivo no tiene una columna de números «Altas»: tiene Controles o Inasistencias.'],
			'a dimension as a number column' => [['filtros' => ['columnas' => ['Sector']]], 'El archivo no tiene una columna de números «Sector»: tiene Controles o Inasistencias.'],
			'an unknown dimension filtered' => [['filtros' => ['dimensiones' => ['Box' => ['1']], 'columnas' => ['Controles']]], 'El archivo no tiene una dimensión «Box»: tiene Sector o Programa.'],
			'an unknown dimension grouped' => [['agrupar' => ['Box']], 'El archivo no tiene una dimensión «Box»: tiene Sector o Programa.'],
			'a third grouping' => [['agrupar' => ['mes', 'Sector', 'Programa']], 'Se agrupa por 2 dimensiones como máximo.'],
		];
	}

	/**
	 * @dataProvider archivoRefusals
	 * @param array<string, mixed> $changes
	 */
	public function testAConsultaOverAnArchivoIsRefusedInSpanishWhatItsFileCannotAnswer(array $changes, string $reason): void {
		$id = $this->programas();

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage($reason);
		self::ask($id, $changes);
	}

	public function testAConsultaOverARemovedArchivoIsRefused(): void {
		$id = $this->programas();
		$this->archivos()->remove($id);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('La fuente ya no existe.');
		self::ask($id);
	}

	/** A pregunta saved as $titulo over fuente $fuente: a year of its Controles, or of a REM code. */
	private function pregunta(string $titulo, string $fuente): int {
		$filtros = $fuente === 'rem-a' ? ['codigos' => ['02010420'], 'columnas' => ['col01']] : ['columnas' => ['Controles']];
		$id = $this->savedFor(self::UID)->createQuestion($titulo, ['fuente' => $fuente, 'periodo' => ['desde' => '2025-01', 'hasta' => '2025-12'], 'filtros' => $filtros], 'tabla')['id'];
		$this->preguntas[] = $id;

		return $id;
	}

	public function testTheAdminIsToldWhichPreguntasAskAnArchivoBeforeRemovingIt(): void {
		$id = $this->programas();
		self::assertSame([], $this->archivos()->preguntas($id), 'no pregunta asks a fuente just registered');

		$first = $this->pregunta('Controles de Programas', $id);
		$this->pregunta('Controles del REM', 'rem-a');
		$second = $this->pregunta('Controles por sector', $id);

		self::assertSame([['id' => $second, 'titulo' => 'Controles por sector'], ['id' => $first, 'titulo' => 'Controles de Programas']],
			$this->archivos()->preguntas($id));
	}

	public function testAPreguntaOverARemovedArchivoStaysAndAnswersThatItsFuenteIsGoneWithNoFigures(): void {
		$id = $this->programas();
		$pregunta = $this->pregunta('Controles de Programas', $id);
		$this->archivos()->remove($id);

		$answered = Server::get(ApiController::class)->consultas($this->savedFor(self::UID)->getQuestion($pregunta)['consulta']);
		self::assertSame([Http::STATUS_UNPROCESSABLE_ENTITY, ['message' => 'La fuente ya no existe.']], [$answered->getStatus(), $answered->getData()]);
	}

	public function testAMetaRutaNamingAnArchivoIsRefused(): void {
		$id = $this->programas();
		$seed = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/seeds/metas-2027.json'), true, 64, JSON_THROW_ON_ERROR);
		$seed['indicadores'][0]['numerador']['fuente'] = $id;

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage(sprintf('Meta %s, numerador: la fuente de una meta es rem-a, rem-bm, rem-bs, rem-d o rem-p; un Archivo de la unidad nunca alimenta una meta.', $seed['indicadores'][0]['codigo']));
		Server::get(Goals::class)->store($seed);
	}
}
