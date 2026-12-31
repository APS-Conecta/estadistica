<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Catalog;

use OCA\Estadistica\Xlsx\XlsxReader;

/**
 * What a total of the form adds and subtracts, as códigos and columns
 * (docs/adr/0015). Its formula is followed through the other totals it names.
 * A formula that is not only cells added and subtracted, or that reaches a
 * figure with no código or no column, has no terms: part of a total is never
 * passed off as the total.
 *
 * What a formula reaches:
 * - a código's mark is that código's column;
 * - a closed row, a grey cell, text, and a blank cell of a table with códigos
 *   hold no figure;
 * - a mark with no código, a number typed in, and a blank cell of a table with
 *   no código (D15 «Saldo Mes Anterior») or of a código with no mark are
 *   figures the diccionario does not name.
 *
 * @psalm-import-type Termino from FormStructure
 * @psalm-type Renglon = array{codigo: ?string, cerrada: bool, marcas: array<int, int>, conCodigos: bool}
 */
final class FormTotals {
	/** Cells added and subtracted, with «@» for each: @+@, SUM(@:@), +SUM(@:@,@)-(@+@). */
	private const SUM = '~(?(DEFINE)(?<term>[+-]*(?:@|\((?&sum)\)|SUM\((?&part)(?:,(?&part))*\)))(?<sum>(?&term)(?:[+-](?&term))*)(?<part>(?:@:@|(?&sum))?))^(?&sum)$~i';

	/** The cells and terms one workbook's totals may make it look at: DEIS's largest need, 2023 SBS, is 163,397. */
	private const MAX_LOOKS = 1_000_000;

	private int $looks = 0;

	/** @var array<string, array<int, array<int, array{string, int, int}>>> hoja → XlsxReader::formulas() */
	private array $formulas = [];

	/** @var array<string, ?list<Termino>> what each formula met so far adds; null while it is being followed, and when it cannot be known */
	private array $known = [];

	/**
	 * @param array<string, HojaReader> $hojas
	 * @param array<string, array<int, Renglon>> $rows hoja → row → the form's row there
	 */
	public function __construct(
		private XlsxReader $xlsx,
		private array $hojas,
		private array $rows,
	) {
	}

	/** @return list<int> the columns of $row that hold a formula */
	public function columns(string $hoja, int $row): array {
		$this->formulas[$hoja] ??= $this->xlsx->formulas($hoja);

		return array_keys($this->formulas[$hoja][$row] ?? []);
	}

	/** @return list<Termino> none when the formula has no terms */
	public function terms(string $hoja, int $row, int $column): array {
		return $this->cell($hoja, $row, $column) ?? [];
	}

	/** @return ?list<Termino> null when what the cell adds cannot be known */
	private function cell(string $hoja, int $row, int $column): ?array {
		$line = $this->rows[$hoja][$row] ?? null;
		$mark = $line['marcas'][$column] ?? null;
		if ($line !== null && $line['cerrada']) {
			return [];
		}
		if ($mark !== null && $line['codigo'] !== null) {
			return [[$line['codigo'], $mark, 1]];
		}
		if (in_array($column, $this->columns($hoja, $row), true)) {
			$key = "$hoja:$row:$column";
			if (!array_key_exists($key, $this->known)) {
				$this->known[$key] = null;
				$this->known[$key] = $this->follow($hoja, ...$this->formulas[$hoja][$row][$column]);
			}

			return $this->known[$key];
		}

		$value = $this->hojas[$hoja]->value($row, $column);
		$isNamed = $mark === null && (is_numeric($value)
			? (float)$value === 0.0
			: $value !== '' || $line === null || $this->hojas[$hoja]->isShaded($row, $column)
				|| ($line['codigo'] === null ? $line['conCodigos'] : $line['marcas'] !== []));

		return $isNamed ? [] : null;
	}

	/** @return ?list<Termino> */
	private function follow(string $hoja, string $formula, int $down, int $right): ?array {
		$formula = (string)preg_replace('/\s+/', '', $formula);
		$shape = (string)preg_replace_callback(XlsxReader::REFERENCE, static fn (array $match): string => isset($match[9]) ? '@:@' : '@', $formula);
		if (preg_match(self::SUM, $shape) !== 1) {
			return null;
		}

		preg_match_all('~[-+(),]|' . substr(XlsxReader::REFERENCE, 1, -1) . '~', $formula, $tokens, PREG_SET_ORDER);
		$terms = [];
		$sign = 1;
		// The sign each open parenthesis gives what it holds.
		$signs = [1];
		foreach ($tokens as $token) {
			if ($token[0] === '-') {
				$sign = -$sign;
			} elseif ($token[0] === '(') {
				$signs[] = $sign * (int)end($signs);
				$sign = 1;
			} elseif ($token[0] === ')') {
				array_pop($signs);
			} elseif (isset($token[5])) {
				$added = $this->box(($token[1] ?? '') === '' ? $hoja : $token[1], XlsxReader::box($token, $down, $right));
				if ($added === null) {
					return null;
				}
				foreach ($added as [$codigo, $number, $of]) {
					$terms[] = [$codigo, $number, $of * $sign * (int)end($signs)];
				}
				$sign = 1;
			}
		}

		return $terms;
	}

	/**
	 * @param array{int, int, int, int} $box
	 * @return ?list<Termino>
	 */
	private function box(string $hoja, array $box): ?array {
		if (!isset($this->hojas[$hoja])) {
			return null;
		}
		[$firstRow, $firstColumn, $lastRow, $lastColumn] = $box;
		$terms = [];
		for ($row = $firstRow; $row <= $lastRow; $row++) {
			for ($column = $firstColumn; $column <= $lastColumn; $column++) {
				$added = ++$this->looks > self::MAX_LOOKS ? null : $this->cell($hoja, $row, $column);
				if ($added === null) {
					return null;
				}
				$this->looks += count($added);
				array_push($terms, ...$added);
			}
		}

		return $terms;
	}
}
