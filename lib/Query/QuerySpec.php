<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Query;

use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Rem\RemReader;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\YearWindow;

/**
 * One consulta: a term of a meta's ruta, as the database is asked it
 * (docs/adr/0006): the chosen columns of the named códigos of one REM serie,
 * month by month over a periodo, which may cross a year (Meta I's does). Each
 * REM column counts something different, so none is assumed.
 *
 * from() is the only way in. It refuses in Spanish whatever it does not
 * understand, so nothing after it sees a column outside col01…col50 (a16).
 *
 * It is pure (no Nextcloud class), so the rules are unit-tested in bare PHP.
 */
final class QuerySpec {
	/** A term of a ruta names a few. */
	public const MAX_CODES = 1000;

	/** RemReader's charset for a código: what can be stored can be asked for. */
	private const CODE = '/^[0-9A-Za-z._-]{1,16}$/';

	/**
	 * @param int $desde the first month, YYYYMM
	 * @param int $hasta the last month, YYYYMM
	 * @param list<string> $codigos
	 * @param list<int> $columnas 1–50, ascending
	 */
	private function __construct(
		public readonly string $fuente,
		public readonly string $serie,
		public readonly int $desde,
		public readonly int $hasta,
		public readonly array $codigos,
		public readonly array $columnas,
	) {
	}

	/**
	 * @param key-of<Sources::REM> $fuente
	 * @param mixed $periodo {desde, hasta}, each AAAA-MM
	 * @throws RefusedException
	 */
	public static function from(string $fuente, mixed $periodo, mixed $codigos, mixed $columnas, int $currentYear): self {
		[$desde, $hasta] = self::period($periodo, $currentYear);

		return new self($fuente, Sources::REM[$fuente], $desde, $hasta, self::codes($codigos), self::columns($columnas));
	}

	public function firstYear(): int {
		return intdiv($this->desde, 100);
	}

	public function lastYear(): int {
		return intdiv($this->hasta, 100);
	}

	/**
	 * The same consulta over its periodo moved by whole years: the Resumen's
	 * histórico (docs/adr/0009). It asks a seed's ruta, already judged by
	 * from(), over an earlier year.
	 */
	public function shift(int $years): self {
		return new self($this->fuente, $this->serie, $this->desde + 100 * $years, $this->hasta + 100 * $years, $this->codigos, $this->columnas);
	}

	/**
	 * @param array<array-key, mixed> $object
	 * @param list<string> $allowed
	 * @throws RefusedException
	 */
	private static function keys(array $object, array $allowed, string $what): void {
		foreach (array_keys($object) as $key) {
			if (!in_array($key, $allowed, true)) {
				throw new RefusedException(sprintf('%s no admite «%s»: admite %s.', $what, self::clip((string)$key), self::either($allowed)));
			}
		}
	}

	/**
	 * @return array{int, int} the first and the last month, YYYYMM
	 * @throws RefusedException
	 */
	private static function period(mixed $periodo, int $currentYear): array {
		if (!is_array($periodo)) {
			throw new RefusedException('La consulta debe decir su periodo: desde y hasta, cada uno como AAAA-MM.');
		}
		self::keys($periodo, ['desde', 'hasta'], 'periodo');
		$desde = self::month($periodo['desde'] ?? null, $currentYear);
		$hasta = self::month($periodo['hasta'] ?? null, $currentYear);
		if ($desde > $hasta) {
			throw new RefusedException('El periodo termina antes de empezar: desde debe ser anterior o igual a hasta.');
		}

		return [$desde, $hasta];
	}

	/** @throws RefusedException */
	private static function month(mixed $value, int $currentYear): int {
		if (!is_string($value) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $match) !== 1) {
			throw new RefusedException('El periodo va de desde a hasta, cada uno como AAAA-MM (por ejemplo 2026-01).');
		}
		$anio = (int)$match[1];
		if ($anio < YearWindow::EARLIEST || $anio > $currentYear) {
			throw new RefusedException(sprintf('El año debe estar entre %d y %d.', YearWindow::EARLIEST, $currentYear));
		}

		return $anio * 100 + (int)$match[2];
	}

	/**
	 * @return list<string>
	 * @throws RefusedException
	 */
	private static function codes(mixed $value): array {
		if (!is_array($value) || !array_is_list($value)) {
			throw new RefusedException('Las prestaciones (codigos) son una lista de códigos, como ["02010420"].');
		}
		if ($value === []) {
			throw new RefusedException('Elige al menos una prestación: sumar toda la serie mezcla cifras que no se suman.');
		}
		if (count($value) > self::MAX_CODES) {
			throw new RefusedException(sprintf('Una consulta nombra hasta %s prestaciones.', number_format(self::MAX_CODES, 0, ',', '.')));
		}
		foreach ($value as $codigo) {
			if (!is_string($codigo) || preg_match(self::CODE, $codigo) !== 1) {
				throw new RefusedException(sprintf('%s no es un código de prestación: los códigos van entre comillas, como "02010420".', self::quote($codigo)));
			}
		}

		return array_values(array_unique($value));
	}

	/**
	 * @return list<int>
	 * @throws RefusedException
	 */
	private static function columns(mixed $value): array {
		if (!is_array($value) || !array_is_list($value) || $value === []) {
			throw new RefusedException(sprintf('Elige al menos una columna, de col01 a col%02d: cada columna del REM cuenta algo distinto.', RemReader::COLUMNS));
		}
		$columns = [];
		foreach ($value as $column) {
			if (!is_string($column) || preg_match('/^col(\d{2})$/', $column, $match) !== 1 || (int)$match[1] < 1 || (int)$match[1] > RemReader::COLUMNS) {
				throw new RefusedException(sprintf('%s no es una columna del REM: van de col01 a col%02d.', self::quote($column), RemReader::COLUMNS));
			}
			$columns[(int)$match[1]] = (int)$match[1];
		}
		ksort($columns);

		return array_values($columns);
	}

	/** @param list<string> $options */
	public static function either(array $options): string {
		$last = array_pop($options);

		return $options === [] ? (string)$last : implode(', ', $options) . ' o ' . $last;
	}

	/** Whatever arrived, as a short printable quote: a refusal names it without echoing a page of it back. */
	private static function quote(mixed $value): string {
		return '«' . self::clip(is_string($value) ? $value : (string)json_encode($value)) . '»';
	}

	private static function clip(string $text): string {
		return mb_strlen($text) > 40 ? mb_substr($text, 0, 40) . '…' : $text;
	}
}
