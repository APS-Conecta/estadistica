<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Archivo;

use APS\Common\Csv;
use APS\Common\Text;
use Generator;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Xlsx\XlsxReader;

/**
 * An Archivo de la unidad's CSV, or one sheet of its XLSX, read into its long
 * table of cifras (docs/adr/0011, its Shape section).
 *
 * - Row 1 is the header. Exactly one column is headed «mes», «periodo» or
 *   «fecha» (folded: Text::fold), and each row's cell there is a month:
 *   AAAA-MM, DD-MM-AAAA (or with /) or an Excel date (a number of days, five
 *   whole digits and any fraction after a point), of a year from 1900 to
 *   2099. A date counts in its month.
 * - Every other column is typed by its cells: one with only numbers and blanks
 *   is a number column, any other a dimension. A column with text in some
 *   cells and numbers in more than half of its written ones is refused, naming
 *   its first text cell.
 * - A number is read with Chilean separators first (1.234,5), then plain
 *   (1234.5). A blank cell is sin informar, and stores nothing.
 * - Refused whole, naming the column and the row: no month column or two, a
 *   row with no readable month, text in a number column, a column with no
 *   name or a name another has, a row of another width than the header, a
 *   number of more than DIGITS integer digits in a number column, over COLUMNS
 *   columns or ROWS rows; and, naming the column, a number column's name over
 *   NAME_LENGTH characters.
 * - The IdentifierGuard sees the header, each row of the first pass, then the
 *   dimensions, so a file it refuses hands nothing over either.
 *
 * A CSV's delimiter is read off the header (Csv::delimiterOf) and a cell that
 * is not UTF-8 is read as Windows-1252 (Csv::utf8), as PivReader does. An
 * XLSX sheet is read by its saved cell values (XlsxReader): a formula cell is
 * the value Excel saved, a date its day count, and a saved number's point is a
 * decimal point; a shared or inline string is read as the same CSV cell. A
 * row's number is its row in the sheet, and the cells a sheet leaves out are
 * blank.
 *
 * The file is read twice, row by row, never whole: once to type its columns and
 * check every row, then to hand its cifras over in batches, so nothing is
 * handed over from a file that is refused.
 *
 * Depends on no OCP class: bare PHP, so it tests without Nextcloud.
 *
 * @psalm-type Cifra = array{anio: int, mes: int, dimensiones: string, columna: string, valor: string}
 * @psalm-type Read = array{dimensiones: list<string>, numericas: list<string>, filas: int, fecha_corte: ?string}
 */
final class ArchivoReader {
	public const COLUMNS = 50;

	public const ROWS = 1_000_000;

	/** A number's integer digits at most: estadistica_archivo_cifra.valor is DECIMAL(20,6). */
	private const DIGITS = 14;

	/** A number column's name at most, in characters: estadistica_archivo_cifra.columna is STRING(255). */
	private const NAME_LENGTH = 255;

	/** The headers a month column may carry, folded. */
	private const MONTH_HEADERS = ['mes', 'periodo', 'fecha'];

	/** Cifras handed over at once. */
	private const BATCH = 5000;

	/**
	 * @param resource $stream the CSV, seekable, from its first byte
	 * @param callable(list<Cifra>): void $store takes each batch of cifras, after every row passed
	 * @return Read
	 * @throws RefusedException
	 */
	public static function csv($stream, callable $store): array {
		$first = fgets($stream);
		$delimiter = Csv::delimiterOf(Csv::utf8($first === false ? '' : $first));

		return self::read(static function () use ($stream, $delimiter): Generator {
			rewind($stream);
			$number = 0;
			while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
				$cells = array_map(static fn (?string $cell): string => trim(Csv::utf8((string)$cell)), $cells);
				if (++$number === 1) {
					$cells[0] = ltrim($cells[0], Csv::BOM);
				}
				yield $number => $cells;
			}
		}, $store);
	}

	/**
	 * @param callable(list<Cifra>): void $store takes each batch of cifras, after every row passed
	 * @return Read
	 * @throws RefusedException the workbook has no sheet $sheet, or the sheet is refused
	 */
	public static function xlsx(XlsxReader $xlsx, string $sheet, callable $store): array {
		if (!in_array($sheet, $xlsx->sheets(), true)) {
			throw self::refused(sprintf('El archivo no tiene una hoja «%s».', self::quote($sheet)));
		}

		return self::read(static function () use ($xlsx, $sheet): Generator {
			$width = 0;
			foreach ($xlsx->cells($sheet) as $number => $cells) {
				$cells = array_filter($cells, static fn (array $cell): bool => trim($cell[0]) !== '');
				$last = $cells === [] ? 0 : max(array_keys($cells));
				// A sheet leaves out a row's blank cells: each row has the header's columns, or up to its last written one.
				$width = $number === 1 ? $last : $width;
				$row = array_fill(1, max($width, $last), '');
				foreach ($cells as $column => [$cell, $saved]) {
					// number() reads 1.234 as thousands, but a saved number's point is a decimal point: written so, with a comma.
					$row[$column] = $saved ? preg_replace('/^(-?\d{1,3})\.(\d{3})$/', '$1,$2', $cell) : trim($cell);
				}
				yield $number => array_values($row);
			}
		}, $store);
	}

	/**
	 * @param callable(): Generator<int, list<string>> $rows the file's trimmed rows by row number, from the first, at each call
	 * @param callable(list<Cifra>): void $store
	 * @return Read
	 * @throws RefusedException
	 */
	private static function read(callable $rows, callable $store): array {
		$first = $rows();
		$names = $first->valid() && $first->key() === 1 && implode('', $first->current()) !== '' ? $first->current() : [];
		unset($first);
		$month = self::header($names);
		$guard = new IdentifierGuard($names);

		// Per column: written numbers, written text, and the row and value of its first text cell and of its first
		// number over DIGITS integer digits.
		$numbers = array_fill_keys(array_keys($names), 0);
		$texts = $numbers;
		$firstText = [];
		$firstLong = [];
		$filas = 0;
		foreach (self::data($rows(), count($names)) as $number => $cells) {
			if (++$filas > self::ROWS) {
				throw self::refused(sprintf('El archivo tiene más de %1$s filas: el máximo es %1$s.', number_format(self::ROWS, 0, ',', '.')));
			}
			self::month($cells[$month], $number, $names[$month]);
			$guard->row($cells, $number);
			foreach ($cells as $i => $cell) {
				if ($i === $month || $cell === '') {
					continue;
				}
				$valor = self::number($cell);
				if ($valor !== null) {
					$numbers[$i]++;
					// Its integer digits, without sign or leading zeros.
					if (strlen(ltrim(explode('.', ltrim($valor, '-'))[0], '0')) > self::DIGITS) {
						$firstLong[$i] ??= [$number, $cell];
					}
				} else {
					$texts[$i]++;
					$firstText[$i] ??= [$number, $cell];
				}
			}
		}

		$dimensiones = [];
		$numericas = [];
		foreach ($names as $i => $name) {
			if ($i === $month) {
				continue;
			}
			if ($texts[$i] > 0 && $numbers[$i] > $texts[$i]) {
				[$row, $cell] = $firstText[$i];
				throw self::refused(sprintf('Fila %d, columna «%s»: «%s» es texto en una columna de números, que lleva solo números o celdas en blanco.', $row, $name, self::quote($cell)));
			}
			if ($texts[$i] > 0) {
				$dimensiones[$i] = $name;
				continue;
			}
			if (mb_strlen($name) > self::NAME_LENGTH) {
				throw self::refused(sprintf('El nombre de la columna «%s» tiene más de %2$d caracteres: el máximo es %2$d.', self::quote($name), self::NAME_LENGTH));
			}
			if (isset($firstLong[$i])) {
				[$row, $cell] = $firstLong[$i];
				throw self::refused(sprintf('Fila %d, columna «%s»: «%s» tiene más de %4$d dígitos enteros: el máximo es %4$d.', $row, $name, self::quote($cell), self::DIGITS));
			}
			$numericas[$i] = $name;
		}

		$guard->dimensions($dimensiones);

		$corte = self::cifras(self::data($rows(), count($names)), $month, $dimensiones, $numericas, $store);

		return [
			'dimensiones' => array_values($dimensiones),
			'numericas' => array_values($numericas),
			'filas' => $filas,
			'fecha_corte' => $corte,
		];
	}

	/**
	 * The second pass: every written number of a number column, with its month
	 * and its row's dimension values, handed to $store in batches.
	 *
	 * @param Generator<int, list<string>> $data the data rows (self::data)
	 * @param array<int, string> $dimensiones
	 * @param array<int, string> $numericas
	 * @param callable(list<Cifra>): void $store
	 * @return ?string the last month with a figure, YYYY-MM
	 */
	private static function cifras(Generator $data, int $month, array $dimensiones, array $numericas, callable $store): ?string {
		$batch = [];
		$corte = null;
		foreach ($data as $number => $cells) {
			[$anio, $mes] = self::month($cells[$month], $number, '');
			$values = [];
			foreach ($dimensiones as $i => $name) {
				$values[$name] = $cells[$i] === '' ? null : $cells[$i];
			}
			$row = json_encode((object)$values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
			foreach ($numericas as $i => $name) {
				$valor = self::number($cells[$i]);
				if ($valor === null) {
					continue;
				}
				$batch[] = ['anio' => $anio, 'mes' => $mes, 'dimensiones' => $row, 'columna' => $name, 'valor' => $valor];
				$corte = max($corte, sprintf('%04d-%02d', $anio, $mes));
			}
			if (count($batch) >= self::BATCH) {
				$store($batch);
				$batch = [];
			}
		}
		if ($batch !== []) {
			$store($batch);
		}

		return $corte;
	}

	/**
	 * The data rows: every row past the header with a written cell.
	 *
	 * @param Generator<int, list<string>> $rows
	 * @param int $width the header's columns
	 * @return Generator<int, list<string>>
	 * @throws RefusedException a row of another width than the header
	 */
	private static function data(Generator $rows, int $width): Generator {
		foreach ($rows as $number => $cells) {
			if ($number === 1 || implode('', $cells) === '') {
				continue;
			}
			if (count($cells) !== $width) {
				throw self::refused(sprintf('Fila %d: trae %d columnas, y la primera fila %d.', $number, count($cells), $width));
			}
			yield $number => $cells;
		}
	}

	/**
	 * The month column's position. The names must be at most COLUMNS, each
	 * written and unlike the others (folded), with exactly one month header.
	 *
	 * @param list<string> $names
	 * @throws RefusedException
	 */
	private static function header(array $names): int {
		if (count($names) > self::COLUMNS) {
			throw self::refused(sprintf('El archivo tiene %d columnas: el máximo es %d.', count($names), self::COLUMNS));
		}
		$months = [];
		$seen = [];
		foreach ($names as $i => $name) {
			if ($name === '') {
				throw self::refused(sprintf('La columna %d de la primera fila no tiene nombre.', $i + 1));
			}
			$folded = Text::fold($name);
			if (isset($seen[$folded])) {
				throw self::refused(sprintf('Dos columnas se llaman «%s».', $name));
			}
			$seen[$folded] = true;
			if (in_array($folded, self::MONTH_HEADERS, true)) {
				$months[$i] = $name;
			}
		}
		if ($months === []) {
			throw self::refused('El archivo no tiene una columna «mes», «periodo» ni «fecha» en su primera fila.');
		}
		if (count($months) > 1) {
			throw self::refused(sprintf('El archivo tiene más de una columna de mes: «%s». Deje una sola.', implode('» y «', $months)));
		}

		return array_key_first($months);
	}

	/**
	 * A month cell as [año, mes].
	 *
	 * @return array{int, int}
	 * @throws RefusedException it is no month of 1900 to 2099
	 */
	private static function month(string $cell, int $number, string $column): array {
		if (preg_match('/^(\d{4})-(\d{2})$/', $cell, $m) === 1) {
			[$year, $month, $day] = [(int)$m[1], (int)$m[2], 1];
		} elseif (preg_match('#^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$#', $cell, $m) === 1) {
			[$year, $month, $day] = [(int)$m[3], (int)$m[2], (int)$m[1]];
		} elseif (preg_match('/^(\d{5})(\.\d+)?$/', $cell, $m) === 1) {
			// Excel's day 0 is 1899-12-30, past its false 29 February 1900; a fraction is the time of day.
			[$year, $month, $day] = array_map('intval', explode('-', gmdate('Y-m-d', ((int)$m[1] - 25569) * 86400)));
		} else {
			$year = 0;
			[$month, $day] = [1, 1];
		}
		if ($year < 1900 || $year > 2099 || !checkdate($month, $day, $year)) {
			throw self::refused(sprintf('Fila %d, columna «%s»: «%s» no es un mes como 2096-03, una fecha como 15-03-2096 ni una fecha de Excel.', $number, $column, self::quote($cell)));
		}

		return [$year, $month];
	}

	/** A cell as a canonical decimal (1234.5), or null when it is no number. */
	private static function number(string $cell): ?string {
		if (preg_match('/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d+)?$/', $cell) === 1) {
			return str_replace(',', '.', str_replace('.', '', $cell));
		}

		return preg_match('/^-?\d+(\.\d+)?$/', $cell) === 1 ? $cell : null;
	}

	/** A cell as a refusal quotes it: short, whatever the file held. */
	private static function quote(string $value): string {
		return mb_substr($value, 0, 40);
	}

	private static function refused(string $reason): RefusedException {
		return new RefusedException($reason . ' Nada se guardó.');
	}
}
