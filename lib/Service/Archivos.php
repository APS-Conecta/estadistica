<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Service;

use OCA\Estadistica\Archivo\ArchivoReader;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Xlsx\XlsxReader;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IDBConnection;
use OCP\ITempManager;
use OCP\IUserSession;
use Throwable;

/**
 * The Archivos de la unidad (docs/adr/0011): a unit's CSV or XLSX in Files,
 * registered by whoever administers Estadística as a fuente, `archivo-<id>`.
 *
 * - **Registering** is a delegated admin write (docs/adr/0003): a file in the
 *   caller's OWN Files, the same access rule as Planillas::choose, a name and,
 *   for an XLSX, its sheet (its first when none is named). It is read now
 *   (ArchivoReader), and a file of the wrong shape or over a limit is refused
 *   whole, with nothing stored.
 * - **The id is the Nextcloud file id**, so a file moved or renamed keeps its
 *   fuente, and one file is one fuente.
 * - **Removing** it deletes its cifras; the file stays in Files.
 *
 * Its cifras are kept in estadistica_archivo_cifra, one row per written number.
 *
 * @psalm-import-type Cifra from ArchivoReader
 * @psalm-type Archivo = array{id: string, nombre: string, mtime: int, fecha_corte: ?string, filas: int, rechazo: ?string, dimensiones: list<string>, numericas: list<string>}
 */
class Archivos {
	use TTransactional;

	/** An Archivo de la unidad's fuente id is this, then its Nextcloud file id. */
	public const PREFIX = 'archivo-';

	public const MAX_BYTES = 50 * 1024 * 1024;

	private const NAME_LENGTH = 100;

	public function __construct(
		private IDBConnection $db,
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
		private ITimeFactory $time,
		private ITempManager $tempManager,
	) {
	}

	/**
	 * The file at $path in the caller's own Files becomes the fuente $nombre:
	 * a CSV, or sheet $hoja of an XLSX (its first when $hoja is '').
	 *
	 * @return list<Archivo>
	 * @throws RefusedException
	 */
	public function register(string $path, string $nombre, string $hoja = ''): array {
		$nombre = trim($nombre);
		if ($nombre === '' || mb_strlen($nombre) > self::NAME_LENGTH) {
			throw new RefusedException(sprintf('Dele a la fuente un nombre de hasta %d caracteres.', self::NAME_LENGTH));
		}
		$uid = (string)$this->userSession->getUser()?->getUID();
		$file = $this->file($uid, $path);
		$known = $this->db->executeQuery('SELECT nombre FROM *PREFIX*estadistica_archivo WHERE file_id = ?', [$file->getId()])->fetchOne();
		if ($known !== false) {
			throw new RefusedException(sprintf('Ese archivo ya es la fuente «%s».', $known));
		}

		$save = fn (?string $hoja, callable $reader) => $this->atomic(function () use ($file, $uid, $nombre, $hoja, $reader): void {
			$read = $reader(fn (array $cifras) => $this->insert($file->getId(), $cifras));
			$this->db->executeStatement(
				'INSERT INTO *PREFIX*estadistica_archivo (file_id, owner, nombre, hoja, mtime, filas, fecha_corte, dimensiones, numericas, error, checked_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?)',
				[$file->getId(), $uid, $nombre, $hoja, $file->getMTime(), $read['filas'], $read['fecha_corte'], json_encode($read['dimensiones'], JSON_THROW_ON_ERROR), json_encode($read['numericas'], JSON_THROW_ON_ERROR), $this->time->getTime()],
			);
		}, $this->db);
		if (strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION)) === 'xlsx') {
			$this->workbook($file, function (XlsxReader $xlsx) use ($hoja, $save): void {
				$hoja = $hoja === '' ? ($xlsx->sheets()[0] ?? '') : $hoja;
				$save($hoja, fn (callable $store): array => ArchivoReader::xlsx($xlsx, $hoja, $store));
			});
		} else {
			$stream = $this->copy($file);
			try {
				$save(null, fn (callable $store): array => ArchivoReader::csv($stream, $store));
			} finally {
				fclose($stream);
			}
		}

		return $this->status();
	}

	/**
	 * The sheets of the XLSX at $path in the caller's own Files, in workbook
	 * order, for the admin to pick one.
	 *
	 * @return list<string>
	 * @throws RefusedException it is over MAX_BYTES, or no workbook
	 */
	public function sheets(string $path): array {
		return $this->workbook($this->file((string)$this->userSession->getUser()?->getUID(), $path), static fn (XlsxReader $xlsx): array => $xlsx->sheets());
	}

	/**
	 * Removes the fuente $id and its cifras.
	 *
	 * @return list<Archivo>
	 * @throws RefusedException no fuente has that id
	 */
	public function remove(string $id): array {
		$fileId = self::fileId($id);
		$this->atomic(function () use ($fileId): void {
			$this->db->executeStatement('DELETE FROM *PREFIX*estadistica_archivo_cifra WHERE file_id = ?', [$fileId]);
			if ($this->db->executeStatement('DELETE FROM *PREFIX*estadistica_archivo WHERE file_id = ?', [$fileId]) === 0) {
				throw new RefusedException('Esa fuente ya no existe.');
			}
		}, $this->db);

		return $this->status();
	}

	/**
	 * Every registered file, by name.
	 *
	 * @return list<Archivo>
	 */
	public function all(): array {
		return array_map(self::archivo(...), $this->rows('', []));
	}

	/**
	 * The registered file of fuente $id, or null when it is none.
	 *
	 * @return ?Archivo
	 */
	public function one(string $id): ?array {
		$row = $this->rows(' WHERE file_id = ?', [self::fileId($id)])[0] ?? null;

		return $row === null ? null : self::archivo($row);
	}

	/**
	 * Every registered file, by name, with where it is now in its owner's
	 * Files (null when it cannot be reached).
	 *
	 * @return list<Archivo&array{path: ?string}>
	 */
	public function status(): array {
		return array_map(fn (array $row): array => self::archivo($row) + ['path' => $this->path((string)$row['owner'], (int)$row['file_id'])], $this->rows('', []));
	}

	/**
	 * The values each dimension of fuente $id holds, sorted.
	 *
	 * @param list<string> $dimensiones
	 * @return array<string, list<string>>
	 */
	public function values(string $id, array $dimensiones): array {
		$values = array_fill_keys($dimensiones, []);
		$result = $this->db->executeQuery(
			'SELECT DISTINCT d.key, d.value FROM *PREFIX*estadistica_archivo_cifra c, jsonb_each_text(CAST(c.dimensiones AS jsonb)) d '
			. 'WHERE c.file_id = ? AND d.value IS NOT NULL ORDER BY d.key, d.value',
			[self::fileId($id)],
		);
		while (($row = $result->fetch()) !== false) {
			$values[(string)$row['key']][] = (string)$row['value'];
		}
		$result->closeCursor();

		return $values;
	}

	/** The Nextcloud file id in a fuente id; 0 when it is no Archivo de la unidad's. */
	public static function fileId(string $id): int {
		return preg_match('/^' . self::PREFIX . '([1-9]\d{0,17})$/', $id, $m) === 1 ? (int)$m[1] : 0;
	}

	/**
	 * The estadistica_archivo rows matching $where, by name.
	 *
	 * @param list<int> $params
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $where, array $params): array {
		return $this->db->executeQuery('SELECT * FROM *PREFIX*estadistica_archivo' . $where . ' ORDER BY nombre, file_id', $params)->fetchAll();
	}

	/**
	 * @param array<string, mixed> $row
	 * @return Archivo
	 */
	private static function archivo(array $row): array {
		return [
			'id' => self::PREFIX . $row['file_id'],
			'nombre' => (string)$row['nombre'],
			'mtime' => (int)$row['mtime'],
			'fecha_corte' => $row['fecha_corte'],
			'filas' => (int)$row['filas'],
			'rechazo' => $row['error'],
			'dimensiones' => json_decode((string)$row['dimensiones'], true, 2, JSON_THROW_ON_ERROR),
			'numericas' => json_decode((string)$row['numericas'], true, 2, JSON_THROW_ON_ERROR),
		];
	}

	/**
	 * The file at $path in $uid's own Files.
	 *
	 * @throws RefusedException there is none, it is a folder, or it is over MAX_BYTES
	 */
	private function file(string $uid, string $path): File {
		try {
			$file = $this->rootFolder->getUserFolder($uid)->get($path);
		} catch (NotFoundException|NotPermittedException) {
			throw new RefusedException('No se encontró ese archivo en sus archivos de Nextcloud.');
		}
		if (!$file instanceof File) {
			throw new RefusedException('Eso es una carpeta: elija el archivo CSV o XLSX.');
		}
		if ($file->getSize() > self::MAX_BYTES) {
			throw new RefusedException('El archivo pesa más de 50 MB: el máximo es 50 MB. Nada se guardó.');
		}

		return $file;
	}

	/**
	 * What $read reads off $file opened as a workbook: its saved cell values,
	 * and no macro or formula runs. The workbook is a temporary copy, removed
	 * once $read returns.
	 *
	 * @template T
	 * @param callable(XlsxReader): T $read
	 * @return T
	 * @throws RefusedException Nextcloud would not hand the file over, or it is no workbook
	 */
	private function workbook(File $file, callable $read): mixed {
		$path = (string)$this->tempManager->getTemporaryFile('.xlsx');
		try {
			fclose($this->copy($file, $path));

			return $read(XlsxReader::open($path));
		} finally {
			if (is_file($path)) {
				unlink($path);
			}
		}
	}

	/** Where file $fileId is in $owner's Files, or null when it cannot be reached. */
	private function path(string $owner, int $fileId): ?string {
		try {
			$folder = $this->rootFolder->getUserFolder($owner);
			$node = $folder->getFirstNodeById($fileId);
		} catch (Throwable) {
			// The owner was deleted, or their storage cannot be set up.
			return null;
		}

		return $node === null ? null : $folder->getRelativePath($node->getPath());
	}

	/**
	 * A seekable copy of $file at $to, which ArchivoReader reads twice: by
	 * default in memory up to 2 MB, past that in a temporary file.
	 *
	 * @return resource
	 * @throws RefusedException Nextcloud would not hand the file over
	 */
	private function copy(File $file, string $to = 'php://temp') {
		try {
			$source = $file->fopen('r');
		} catch (Throwable) {
			$source = false;
		}
		$copy = $to === '' ? false : fopen($to, 'w+b');
		$copied = $source !== false && $copy !== false && stream_copy_to_stream($source, $copy) !== false;
		if (is_resource($source)) {
			fclose($source);
		}
		if (!$copied) {
			throw new RefusedException('No se pudo leer el archivo de Nextcloud. Inténtelo de nuevo.');
		}
		rewind($copy);

		return $copy;
	}

	/**
	 * One batch of cifras, as one JSON document through jsonb_to_recordset, as
	 * Planillas::insert does. Every value is bound.
	 *
	 * @param list<Cifra> $cifras
	 */
	private function insert(int $fileId, array $cifras): void {
		$this->db->executeStatement(
			'INSERT INTO *PREFIX*estadistica_archivo_cifra (file_id, anio, mes, dimensiones, columna, valor) '
			. 'SELECT CAST(? AS bigint), t.anio, t.mes, t.dimensiones, t.columna, t.valor '
			. 'FROM jsonb_to_recordset(CAST(? AS jsonb)) AS t(anio smallint, mes smallint, dimensiones text, columna text, valor numeric)',
			[$fileId, json_encode($cifras, JSON_THROW_ON_ERROR)],
		);
	}
}
