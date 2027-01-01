<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Consult;

use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Catalog\Catalog;
use OCA\Estadistica\Exception\RefusedException;
use OCP\App\IAppManager;
use OCP\ICacheFactory;
use SensitiveParameter;

/**
 * The search of «Consultar el REM»: which rows a question finds (Question, in
 * SearchIndex), with our centre's figures (RemForm). The question is held for
 * the request alone, and answer() takes it as a SensitiveParameter, as
 * RemController::buscar() does: an exception raised while the forms, the cache
 * or the figures are read has no question in its trace.
 *
 * @psalm-import-type Indice from SearchIndex
 * @psalm-import-type Fin from Comparison
 * @psalm-type Hallada = array{anio: int, serie: string, hoja: string, seccion: string, letra: string, titulo: string, fila: int, niveles: list<string>, codigo: ?string, hasta: ?int, columna: list<string>, mes: ?string, cifra: ?float, origen: ?string, fecha_corte: ?string, fechas: list<string>, cifras: list<?float>, antes: ?Fin, despues: ?Fin}
 * @psalm-type Respuesta = array{lugar: ?array{anio: int, serie: string, hoja: string, seccion: string}, abre: bool, filas: list<Hallada>}
 */
class RemSearch {
	/** The most rows of a list. */
	private const ROWS = 10;

	/** The row that opens and the most others said beside it. */
	private const OPENED = 5;

	private const CACHE_KEY = 'indice';

	public function __construct(
		private RemForm $form,
		private Catalog $catalog,
		private ICacheFactory $caches,
		private IAppManager $apps,
	) {
	}

	/**
	 * @return Respuesta
	 * @throws RefusedException
	 */
	public function answer(#[SensitiveParameter] string $question): array {
		$question = mb_scrub($question, 'UTF-8');
		if (mb_strlen($question, 'UTF-8') > Question::MAX_LENGTH) {
			throw new RefusedException(sprintf('Tu pregunta es muy larga: escríbela en %d caracteres o menos.', Question::MAX_LENGTH));
		}
		$index = $this->index();
		$asked = new Question($question);
		$place = $asked->place($index);
		if ($place !== null) {
			return ['lugar' => $place['seccion'] === null ? $this->form->opening($place['anio'], $place['serie'], $place['hoja']) : $place, 'abre' => false, 'filas' => []];
		}
		$row = $asked->codigo($index);
		$hits = $row === null ? $asked->hits($index) : [];
		$opens = $row !== null || $asked->isClear($hits);

		return ['lugar' => null, 'abre' => $opens, 'filas' => $this->rows($index, $row === null ? array_slice(array_column($hits, 'fila'), 0, $opens ? self::OPENED : self::ROWS) : [$row])];
	}

	/**
	 * @param Indice $index
	 * @param list<int> $found their places in it
	 * @return list<Hallada>
	 */
	private function rows(array $index, array $found): array {
		$rows = array_map(static function (int $i) use ($index): array {
			$fila = $index['filas'][$i];
			$seccion = $index['secciones'][$index['tablas'][$fila['tabla']]['seccion']];
			$hoja = $index['hojas'][$seccion['hoja']];

			return ['serie' => $hoja['serie'], 'hoja' => $hoja['hoja'], 'seccion' => $seccion['seccion'], 'letra' => $seccion['letra'], 'titulo' => $seccion['titulo']] + $fila;
		}, $found);

		return array_map(static fn (array $row, array $newest): array => [
			'anio' => $row['anio'],
			'serie' => $row['serie'],
			'hoja' => $row['hoja'],
			'seccion' => $row['seccion'],
			'letra' => $row['letra'],
			'titulo' => $row['titulo'],
			'fila' => $row['fila'],
			'niveles' => $row['niveles'],
			'codigo' => $row['codigo'],
			'hasta' => $row['anterior'] ? $row['anio'] : null,
			'columna' => $row['titulos'],
			...$newest,
		], $rows, $this->form->newest($rows));
	}

	/**
	 * SearchIndex of the forms the app holds, made when one of them changes and
	 * kept in the server's cache.
	 *
	 * @return Indice
	 */
	private function index(): array {
		['anios' => $years, 'huella' => $forms] = $this->catalog->forms();
		$mark = $this->apps->getAppVersion(Application::APP_ID) . " $forms";
		$cache = $this->caches->createDistributed(Application::APP_ID);
		$kept = $cache->get(self::CACHE_KEY);
		if (is_array($kept) && ($kept['huella'] ?? null) === $mark) {
			return $kept['indice'];
		}
		$index = SearchIndex::of($this->form->hojas(...), $years);
		$cache->set(self::CACHE_KEY, ['huella' => $mark, 'indice' => $index]);

		return $index;
	}
}
