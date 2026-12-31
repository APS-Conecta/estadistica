<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Catalog;

use OCA\Estadistica\Xlsx\XlsxReader;

/**
 * Each hoja of a diccionario as the form draws it: what the labels of
 * DictionaryParser lose (docs/adr/0015). One document per hoja, stored as JSON:
 *
 * - titulo: the hoja's official title, or '' when it writes none;
 * - secciones, in order: letra ('' when it writes none), titulo, fila (its row,
 *   0 when the hoja has none) and tablas, one per header;
 * - a tabla's columnas: sheet column → its heading by levels, top first, for
 *   every column with a mark or a total; and its filas, in order;
 * - a fila: its row number, its text by levels (niveles), its código or null,
 *   whether DEIS closed it (cerrada), its marks (celdas: number of «COLnn» →
 *   sheet column) and its totals (totales: sheet column → what its formula
 *   adds, as [código, number of «COLnn», times: 1 added, -1 subtracted]).
 *
 * A total with no terms is one the form writes and the diccionario cannot
 * resolve (FormTotals): it is shown blank. A fila with no código that is not
 * closed and has no celdas nor totales is a heading of the ones below it, or a
 * «Total» the form writes with no formula.
 *
 * Text below a sección's last código, total or closed row is a note, and is
 * left out.
 *
 * @psalm-type Termino = array{string, int, int}
 * @psalm-type Fila = array{fila: int, niveles: list<string>, codigo: ?string, cerrada: bool, celdas: array<int, int>, totales: array<int, list<Termino>>}
 * @psalm-type Tabla = array{columnas: array<int, list<string>>, filas: list<Fila>}
 * @psalm-type Hoja = array{titulo: string, secciones: list<array{letra: string, titulo: string, fila: int, tablas: list<Tabla>}>}
 * @psalm-import-type Entry from DictionaryParser
 * @psalm-import-type Tabla from HojaReader as Leida
 */
final class FormStructure {
	/** A sección's letter and its title: «SECCIÓN A.1: …», «SECCION B2. …», «SECCIÓN:G.2 …», «SECCIÓN K.- …». */
	private const LETRA = '/^SECCI[OÓ]N[\s:]*([A-Z](?:\.?\d+)*)(?![\p{L}\d])[\s.:–-]*(.*)$/iu';

	/** P2 of 2018 spells it «T O T A L». */
	private const TOTAL = '/^(sub-?)?t ?o ?t ?a ?l\b/i';

	/**
	 * @param array<string, HojaReader> $readers by hoja, in the form's order
	 * @param array<string, Entry> $entries the labels, by código
	 * @return array<string, Hoja>
	 */
	public static function read(XlsxReader $xlsx, array $readers, array $entries): array {
		$secciones = array_map(static fn (HojaReader $reader): array => $reader->secciones(closing: true), $readers);
		$rows = [];
		foreach ($secciones as $hoja => $ofHoja) {
			foreach (array_merge(...array_column($ofHoja, 'tablas')) as $tabla) {
				$conCodigos = self::hasCodigos($tabla);
				foreach ($tabla['filas'] as $fila) {
					// A código listed twice is the row's the labels keep.
					$entry = $entries[(string)$fila['codigo']] ?? null;
					$isOther = $entry !== null && [$entry['hoja'], $entry['fila']] !== [$hoja, $fila['fila']];
					$rows[$hoja][$fila['fila']] = ['codigo' => $isOther ? null : $fila['codigo'], 'conCodigos' => $conCodigos] + $fila;
				}
			}
		}

		$totals = new FormTotals($xlsx, $readers, $rows);
		$hojas = [];
		foreach ($readers as $hoja => $reader) {
			$hojas[$hoja] = ['titulo' => $reader->title(), 'secciones' => []];
			foreach ($secciones[$hoja] as $seccion) {
				$tablas = array_map(static fn (array $tabla): array => self::tabla($tabla, $hoja, $reader, $rows[$hoja], $totals), $seccion['tablas']);
				$last = array_key_last($tablas);
				while ($last !== null && $tablas[$last]['filas'] !== []) {
					$fila = end($tablas[$last]['filas']);
					if (!self::isHeading($fila) || preg_grep(self::TOTAL, $fila['niveles']) !== []) {
						break;
					}
					array_pop($tablas[$last]['filas']);
				}
				$hojas[$hoja]['secciones'][] = self::letra($seccion['titulo']) + ['fila' => $seccion['fila'], 'tablas' => $tablas];
			}
		}

		return $hojas;
	}

	/**
	 * @param Leida $tabla
	 * @param array<int, array{codigo: ?string, cerrada: bool}> $rows
	 * @return Tabla
	 */
	private static function tabla(array $tabla, string $hoja, HojaReader $reader, array $rows, FormTotals $totals): array {
		$marked = array_replace([], ...array_column($tabla['filas'], 'marcas'));
		// Right of a table's marks the workbook writes its own checks.
		$last = self::hasCodigos($tabla) ? max([0, ...array_keys($marked)]) : PHP_INT_MAX;
		$columns = [];
		$filas = [];
		foreach ($tabla['filas'] as $fila) {
			['codigo' => $codigo, 'cerrada' => $cerrada] = $rows[$fila['fila']];
			$totales = [];
			foreach ($codigo === null && !$cerrada ? $totals->columns($hoja, $fila['fila']) : [] as $column) {
				if (isset($marked[$column]) || ($column > $fila['nombre'] && $column <= $last && $reader->heading($tabla['encabezado'], $column) !== [])) {
					$totales[$column] = $totals->terms($hoja, $fila['fila'], $column);
				}
			}
			$columns += $fila['marcas'] + $totales;
			$fila = [
				'fila' => $fila['fila'],
				'niveles' => $fila['niveles'],
				'codigo' => $codigo,
				'cerrada' => $cerrada,
				'celdas' => DictionaryParser::celdas($fila['marcas']),
				'totales' => $totales,
			];
			if ($fila['niveles'] !== [] || !self::isHeading($fila)) {
				$filas[] = $fila;
			}
		}
		ksort($columns);
		$columnas = [];
		foreach (array_keys($columns) as $column) {
			$columnas[$column] = $reader->heading($tabla['encabezado'], $column);
		}

		return ['columnas' => $columnas, 'filas' => $filas];
	}

	/** @param Leida $tabla */
	private static function hasCodigos(array $tabla): bool {
		return array_filter(array_column($tabla['filas'], 'codigo')) !== [];
	}

	/** @param Fila $fila */
	private static function isHeading(array $fila): bool {
		return $fila['codigo'] === null && !$fila['cerrada'] && $fila['celdas'] === [] && $fila['totales'] === [];
	}

	/**
	 * «SECCIÓN A.1: APLICACIÓN DE INSTRUMENTO…» → A.1 and the rest; a title that
	 * writes no letter keeps its whole text.
	 *
	 * @return array{letra: string, titulo: string}
	 */
	private static function letra(string $titulo): array {
		return preg_match(self::LETRA, $titulo, $match) === 1
			? ['letra' => strtoupper($match[1]), 'titulo' => $match[2]]
			: ['letra' => '', 'titulo' => $titulo];
	}
}
