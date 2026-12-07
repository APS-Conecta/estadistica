<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Archivo;

use APS\Common\Text;
use OCA\Estadistica\Exception\RefusedException;

/**
 * The identifier guard every Archivo de la unidad passes before anything is
 * stored, whatever reader reads it (docs/adr/0011, its Guard section): the
 * reader hands it the header, then each data row, then its dimensions, and it
 * refuses the whole file, naming the column, when
 * - a header is a person field (PERSON_FIELDS, folded: Text::fold);
 * - any cell is a valid RUT: 7 or 8 digits, dotted or not, a dash or none, and
 *   its check digit (modulo 11, K for 10);
 * - a dimension is distinct on every row of a file of at least DISTINCT_ROWS rows.
 *
 * A refusal never quotes a cell. Depends on no OCP class.
 */
final class IdentifierGuard {
	public const DISTINCT_ROWS = 10;

	private const PERSON_FIELDS = ['rut', 'nombre', 'apellido', 'ficha', 'fecha de nacimiento', 'direccion', 'telefono', 'correo'];

	private const PERSON = ' Estadística no guarda datos de personas. Nada se guardó.';

	private int $rows = 0;

	/** @var array<int, array<array-key, true>> per column with no value twice yet, its values */
	private array $distinct;

	/**
	 * @param list<string> $names the header
	 * @throws RefusedException
	 */
	public function __construct(
		private array $names,
	) {
		foreach ($names as $name) {
			if (in_array(Text::fold($name), self::PERSON_FIELDS, true)) {
				throw new RefusedException(sprintf('La columna «%s» es un dato de una persona.', $name) . self::PERSON);
			}
		}
		$this->distinct = array_fill_keys(array_keys($names), []);
	}

	/**
	 * @param list<string> $cells a data row's trimmed cells
	 * @throws RefusedException
	 */
	public function row(array $cells, int $number): void {
		$this->rows++;
		foreach ($cells as $i => $cell) {
			if (self::isRut($cell)) {
				throw new RefusedException(sprintf('Fila %d, columna «%s»: lleva un RUT.', $number, $this->names[$i]) . self::PERSON);
			}
			if (isset($this->distinct[$i][$cell])) {
				unset($this->distinct[$i]);
			} elseif (isset($this->distinct[$i])) {
				$this->distinct[$i][$cell] = true;
			}
		}
	}

	/**
	 * @param array<int, string> $dimensions the text columns, by position
	 * @throws RefusedException
	 */
	public function dimensions(array $dimensions): void {
		$name = array_values(array_intersect_key($dimensions, $this->distinct))[0] ?? null;
		if ($name !== null && $this->rows >= self::DISTINCT_ROWS) {
			throw new RefusedException(sprintf('La columna «%s» tiene un valor distinto en cada fila, como quien identifica a una persona.', $name) . self::PERSON);
		}
	}

	private static function isRut(string $cell): bool {
		if (preg_match('/^(\d{1,2})(?:\.(\d{3})\.(\d{3})|(\d{3})(\d{3}))-?([\dkK])$/', $cell, $m) !== 1) {
			return false;
		}
		$sum = 0;
		foreach (str_split(strrev($m[1] . $m[2] . $m[3] . $m[4] . $m[5])) as $i => $digit) {
			$sum += (int)$digit * (2 + $i % 6);
		}
		$check = 11 - $sum % 11;

		return strtoupper($m[6]) === match ($check) {
			11 => '0', 10 => 'K', default => (string)$check
		};
	}
}
