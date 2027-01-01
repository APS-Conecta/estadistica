<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use Closure;
use OCA\Estadistica\Catalog\FormStructure;
use OCA\Estadistica\Service\Sources;

/**
 * What a question is looked for in (Question): every row that may have a
 * figure, of the form in use of each serie and, when no later form has it
 * (Comparison::isIn()), of the last one that had it. The forms are read once to
 * make it, and not at each question.
 *
 * filas are in the order of the forms: the serie's, the newest year's first,
 * then the hoja's, the sección's and the row's. Every text has its words
 * (Question::words()) with a space on either side. lugares are the hojas by
 * Question::name(), with the sección of each letra and the last year of both.
 *
 * @psalm-import-type Hoja from FormStructure
 * @psalm-type Indice = array{
 *     hojas: list<array{serie: string, hoja: string, titulo: string, palabras: string}>,
 *     secciones: list<array{hoja: int, seccion: string, letra: string, titulo: string, palabras: string}>,
 *     tablas: list<array{seccion: int, columnas: array<int, list<string>>, palabras: string}>,
 *     filas: list<array{tabla: int, anio: int, anterior: bool, fila: int, codigo: ?string, niveles: list<string>, columna: int, titulos: list<string>, palabras: string, encabezados: string}>,
 *     lugares: array<array-key, array{serie: string, hoja: string, anio: int, secciones: array<array-key, array{string, int}>}>
 * }
 */
final class SearchIndex {
	/**
	 * @param Closure(int, string): array<array-key, Hoja> $forms a year's hojas of a serie
	 * @param array<string, list<int>> $years those with a form of each serie, newest first
	 * @return Indice
	 */
	public static function of(Closure $forms, array $years): array {
		$index = ['hojas' => [], 'secciones' => [], 'tablas' => [], 'filas' => [], 'lugares' => []];
		foreach (Sources::REM as $serie) {
			$later = [];
			foreach ($years[$serie] ?? [] as $anio) {
				$hojas = $forms($anio, $serie);
				foreach ($hojas as $hoja => $form) {
					self::add($index, $serie, $anio, (string)$hoja, $form, $later);
				}
				// Of a later form only what tells its rows apart is kept: whole, ten of Serie A are 200 MB.
				$light = self::light($hojas);
				array_unshift($later, ['hojas' => $light, 'codigos' => Comparison::codigos($light)]);
			}
		}

		return $index;
	}

	/**
	 * @param Indice $index
	 * @param Hoja $form
	 * @param list<array{hojas: array<array-key, Hoja>, codigos: array<array-key, array>}> $later the newer forms, the next year's first: it has most of the rows
	 */
	private static function add(array &$index, string $serie, int $anio, string $hoja, array $form, array $later): void {
		$name = Question::name($hoja);
		$index['lugares'][$name] ??= ['serie' => $serie, 'hoja' => $hoja, 'anio' => $anio, 'secciones' => []];
		$index['hojas'][] = ['serie' => $serie, 'hoja' => $hoja, 'titulo' => $form['titulo'], 'palabras' => self::spaced($hoja . ' ' . preg_replace('/^\s*REM\s*-?\s*[A-Z]{0,2}[\d.]*[A-Za-z]?\b/', '', $form['titulo']))];
		foreach (RemForm::keyed($form) as $key => $seccion) {
			if ($seccion['letra'] !== '') {
				$index['lugares'][$name]['secciones'][Question::name($seccion['letra'])] ??= [(string)$key, $anio];
			}
			$index['secciones'][] = ['hoja' => array_key_last($index['hojas']), 'seccion' => (string)$key, 'letra' => $seccion['letra'], 'titulo' => $seccion['titulo'], 'palabras' => self::spaced($seccion['titulo'])];
			$theirs = [];
			foreach ($seccion['tablas'] as $tabla) {
				$filas = [];
				foreach ($tabla['filas'] as $fila) {
					$columna = self::isLater($fila, $seccion, $hoja, $later, $theirs) ? null : RemForm::columnasOf(['fila' => $fila, 'tabla' => $tabla])[0] ?? null;
					if ($columna === null) {
						continue;
					}
					$niveles = $fila['niveles'];
					$filas[] = [
						'tabla' => count($index['tablas']),
						'anio' => $anio,
						'anterior' => $later !== [],
						'fila' => $fila['fila'],
						'codigo' => $fila['codigo'],
						'niveles' => $niveles,
						'columna' => $columna,
						'titulos' => $tabla['columnas'][$columna],
						'palabras' => self::spaced((string)array_pop($niveles)),
						'encabezados' => self::spaced(implode(' ', $niveles)),
					];
				}
				if ($filas !== []) {
					$index['tablas'][] = ['seccion' => array_key_last($index['secciones']), 'columnas' => $tabla['columnas'], 'palabras' => self::spaced(implode(' ', array_merge(...array_values($tabla['columnas']))))];
					array_push($index['filas'], ...$filas);
				}
			}
		}
	}

	/**
	 * @param array{fila: int, niveles: list<string>, codigo: ?string, ...} $fila a row of $seccion
	 * @param list<array{hojas: array<array-key, Hoja>, codigos: array<array-key, array>}> $later
	 * @param array<int, ?array> $theirs the sección of each newer form that is $seccion, kept for its next total
	 */
	private static function isLater(array $fila, array $seccion, string $hoja, array $later, array &$theirs): bool {
		foreach ($later as $n => ['hojas' => $hojas, 'codigos' => $codigos]) {
			if ($fila['codigo'] === null && !array_key_exists($n, $theirs)) {
				$theirs[$n] = isset($hojas[$hoja]) ? RemForm::keyed($hojas[$hoja])[RemForm::counterpart($seccion, $hojas[$hoja])] ?? null : null;
			}
			if (Comparison::isIn($fila, $seccion, $theirs[$n] ?? null, $codigos)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<array-key, Hoja> $hojas
	 * @return array<array-key, Hoja> without the columns and the formulas
	 */
	private static function light(array $hojas): array {
		foreach ($hojas as &$form) {
			foreach ($form['secciones'] as &$seccion) {
				foreach ($seccion['tablas'] as &$tabla) {
					$tabla['columnas'] = [];
					foreach ($tabla['filas'] as &$fila) {
						$fila['celdas'] = [];
						$fila['totales'] = $fila['totales'] === [] ? [] : [[]];
					}
					unset($fila);
				}
				unset($tabla);
			}
			unset($seccion);
		}

		return $hojas;
	}

	private static function spaced(string $text): string {
		return ' ' . implode(' ', Question::words($text)) . ' ';
	}
}
