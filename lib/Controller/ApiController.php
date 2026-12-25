<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Controller;

use APS\Common\RefusesOcs;
use Closure;
use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Domain\Establishment;
use OCA\Estadistica\Exception\ForbiddenException;
use OCA\Estadistica\Exception\RefusedException;
use OCA\Estadistica\Goals\GoalEvaluator;
use OCA\Estadistica\Goals\ResumenStore;
use OCA\Estadistica\Query\QueryExecutor;
use OCA\Estadistica\Query\QuerySpec;
use OCA\Estadistica\Service\EstablishmentConfig;
use OCA\Estadistica\Service\Planillas;
use OCA\Estadistica\Service\SavedContent;
use OCA\Estadistica\Service\Sources;
use OCA\Estadistica\Service\YearWindow;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Estadística over OCS: the contract suite apps and M3 read (the contracts
 * page on the documentation site, Slice 10). farmacia's resource-per-endpoint shape (the
 * OCS decision), under Spanish resource names: fuentes, consultas,
 * preguntas, tableros, indicadores and resumen.
 *
 * Consumers send `OCS-APIRequest: true`, which is also the CSRF protection
 * (Request::passesCSRFCheck), and get the OCS envelope back:
 *
 *     GET /ocs/v2.php/apps/estadistica/api/v1/fuentes
 *     { "ocs": { "meta": {…}, "data": [ …the fuentes… ] } }
 *
 * Everyone reads everything published (D6), so every route is
 * #[NoAdminRequired], and every one carries a #[UserRateLimit] (MetadataTest
 * holds both). Anyone may save a pregunta or a tablero; changing one is its
 * creator's, or belongs to whoever administers Estadística, and SavedContent
 * answers everyone else with a 403.
 */
#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
class ApiController extends OCSController {
	use RefusesOcs;

	/**
	 * Reads: a ceiling against a runaway consumer, not a quota (farmacia's
	 * and epi's words). A page of the builder spends one or two, and a
	 * tablero one consulta per card.
	 */
	private const READ_LIMIT = 120;

	/**
	 * Writes: preguntas and tableros are saved by a person, one at a time
	 * (farmacia's 20). A card moved up or down is one write.
	 */
	private const WRITE_LIMIT = 20;

	private const PERIOD = 60;

	public function __construct(
		IRequest $request,
		private Sources $sources,
		private QueryExecutor $executor,
		private EstablishmentConfig $establishment,
		private YearWindow $window,
		private SavedContent $saved,
		private GoalEvaluator $goals,
		private ResumenStore $resumen,
		private Planillas $planillas,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Every fuente this install holds: the five REM series, year by year (the
	 * configured establishment's rows alone), the establishments, and FONASA's Población Inscrita Validada (piv). Each says
	 * where it comes from (origen: datos públicos DEIS, or FONASA; for a REM fuente also «planilla del
	 * establecimiento» or «datos públicos DEIS y planilla del establecimiento»), up to when
	 * (fecha_corte: YYYY-MM for REM, the newest corte's YYYY-MM-DD for the
	 * PIV), how many rows it holds, and whether it is whole (estado: ok,
	 * incompleto, sin datos). A REM year also says how many of its códigos no
	 * dictionary explains (sin_descripcion) and whose dictionary labels it
	 * (etiquetas_de). A REM year's fecha_corte may come from a planilla, and its
	 * filas are the planillas' when DEIS holds no row of the establishment's for
	 * that year. These are of tipo sistema, with no archivo.
	 *
	 * Then each Archivo de la unidad, by name: id archivo-<id>, tipo archivo,
	 * origen «archivo de la unidad, guardado el DD-MM-AAAA», fecha_corte its
	 * last month with a figure (YYYY-MM), and its archivo: the reason its last
	 * read was refused (rechazo, null when it was read) and when (rechazado_el,
	 * Unix seconds), its dimensions and its number columns (docs/adr/0011).
	 *
	 * @return DataResponse<Http::STATUS_OK, list<array{id: string, nombre: string, origen: string, fecha_corte: ?string, filas: int, estado: string, anios: list<array{anio: int, fecha_corte: ?string, filas: int, estado: string, sin_descripcion: int, etiquetas_de: ?int}>, tipo: string, archivo: ?array{rechazo: ?string, rechazado_el: ?int, dimensiones: list<string>, numericas: list<string>}}>, array{}>
	 *
	 * 200: The fuentes, REM Series A, BM, BS, D and P, the establishments, the PIV, then the Archivos de la unidad
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/fuentes')]
	public function fuentes(): DataResponse {
		return new DataResponse($this->sources->served());
	}

	/**
	 * One fuente, with its catálogo. For a REM serie, one year's hojas,
	 * secciones, prestaciones (código and label) and columns (col01…col50 and
	 * label), from that year's DICCIONARIO CODIGOS or, for a year without one,
	 * from the nearest later year's (etiquetas_de). For establecimientos, the
	 * register attributes a consulta groups by, each value with how many
	 * establishments carry it. For piv, FONASA's cortes, newest first, each with how many
	 * establishments and inscritos it holds. For an Archivo de la unidad, the
	 * values each of its dimensions holds (dimensiones: name → sorted values).
	 *
	 * An anio outside 2009 to the current year cannot be a REM year, and is
	 * refused rather than answered with an empty catálogo (epi's blank lesson:
	 * an empty answer is only for a question that was understood).
	 *
	 * @param string $id rem-a, rem-bm, rem-bs, rem-d, rem-p, establecimientos, piv or archivo-<id>
	 * @param ?int $anio for REM, the year whose catálogo to read; the newest loaded year when omitted
	 * @return DataResponse<Http::STATUS_OK, array{id: string, nombre: string, origen: string, fecha_corte: ?string, filas: int, estado: string, anios: list<array{anio: int, fecha_corte: ?string, filas: int, estado: string, sin_descripcion: int, etiquetas_de: ?int}>, tipo: string, archivo: ?array{rechazo: ?string, rechazado_el: ?int, dimensiones: list<string>, numericas: list<string>}, catalogo: array<string, mixed>}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, array{message: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, list<empty>, array{}>
	 *
	 * 200: The fuente and its catálogo
	 * 400: The year cannot be a REM year — {message: the Spanish sentence}
	 * 404: No fuente has that id
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/fuentes/{id}', requirements: ['id' => '[a-z0-9-]+'])]
	public function fuente(string $id, ?int $anio = null): DataResponse {
		try {
			return new DataResponse($this->sources->one($id, $anio));
		} catch (DoesNotExistException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		} catch (RefusedException $e) {
			// 400, not 422: the request itself is unintelligible (farmacia's
			// index() rule). The sentence still ships.
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Answers one consulta: our centre's series, summed and grouped as the
	 * spec says, with the labels of what was summed and the fuente it came
	 * from. The builder and the tableros ask
	 * through here, so the API returns the UI's numbers (a15). The metas'
	 * routes are the same specs, asked on the server for GET indicadores
	 * (docs/adr/0006 amendment).
	 *
	 * The spec is refused in Spanish, before any SQL, when it names anything
	 * it may not: an unknown key, a column outside col01…col50, a metric that
	 * is not suma or promedio_establecimiento (a16). A consulta that runs past
	 * 10 s is cancelled and refused the same way.
	 *
	 * The answer is our centre's series alone, the establishment in app
	 * config: comparar is accepted and ignored, and the nacional and pares
	 * fields are null. A request that names another DEIS code is refused.
	 * For each serie and month the establishment's planilla covers, its
	 * series is the newest planilla's figures, a blank cell sin informar
	 * (docs/adr/0010).
	 *
	 * It is a POST because the spec is a JSON document, and it spends the read
	 * limit because it writes nothing.
	 *
	 * @param array<string, mixed> $consulta the spec: fuente, periodo, filtros, agrupar, metrica and comparar (docs/adr/0006)
	 * @param ?string $establecimiento the configured establishment's DEIS code, the one answered when omitted
	 * @return DataResponse<Http::STATUS_OK, array{series: array{local: ?list<array{grupo: list<int|string|null>, valor: float, informantes: int}>, nacional: ?list<array{grupo: list<int|string|null>, valor: float, informantes: int}>, pares: ?list<array{grupo: list<int|string|null>, valor: float, informantes: int}>}, etiquetas: array{local: ?string, pares: ?array<string, string>, codigos: list<array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<string, string>, nota: ?string}>}, fuente: array{id: string, nombre: string, origen: string, fecha_corte: ?string, filas: int, estado: string, anios: list<array{anio: int, fecha_corte: ?string, filas: int, estado: string, sin_descripcion: int, etiquetas_de: ?int}>, tipo: string, archivo: ?array{rechazo: ?string, rechazado_el: ?int, dimensiones: list<string>, numericas: list<string>}}}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: Our centre's series, its labels and its fuente
	 * 422: Understood and refused — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/consultas')]
	public function consultas(array $consulta, ?string $establecimiento = null): DataResponse {
		try {
			$local = $this->local($establecimiento);

			return new DataResponse($this->executor->answer(QuerySpec::from($consulta, $this->window->currentYear()), $local));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * Every pregunta: a consulta saved under a title for everyone to read
	 * (D6), the most recently changed first. consulta is the spec as its
	 * author sent it, which POST consultas answers; tipo is how it is drawn
	 * (barra, linea or tabla). editable says whether the person asking may
	 * change it: its creator, or whoever administers Estadística.
	 *
	 * @return DataResponse<Http::STATUS_OK, list<array{id: int, titulo: string, consulta: array<string, mixed>, tipo: string, autor: string, autor_nombre: string, actualizada: int, editable: bool}>, array{}>
	 *
	 * 200: The preguntas
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/preguntas')]
	public function preguntas(): DataResponse {
		return new DataResponse($this->saved->listQuestions());
	}

	/**
	 * One pregunta, as GET preguntas serves it, and tableros: every tablero
	 * with a card for it, the most recently changed first.
	 *
	 * @param int $id the pregunta's id, as the list served it
	 * @return DataResponse<Http::STATUS_OK, array{id: int, titulo: string, consulta: array<string, mixed>, tipo: string, autor: string, autor_nombre: string, actualizada: int, editable: bool, tableros: list<array{id: int, titulo: string}>}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, list<empty>, array{}>
	 *
	 * 200: The pregunta
	 * 404: No pregunta has that id
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/preguntas/{id}', requirements: ['id' => '\d+'])]
	public function pregunta(int $id): DataResponse {
		try {
			return new DataResponse($this->saved->getQuestion($id));
		} catch (DoesNotExistException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Saves a consulta as a pregunta, visible to all the staff (D6). The
	 * consulta must be one POST consultas would answer, and is kept as sent.
	 *
	 * @param string $titulo what the staff see in the list, up to 200 characters
	 * @param array<string, mixed> $consulta the spec, as POST consultas takes it (docs/adr/0006)
	 * @param string $tipo barra, linea or tabla
	 * @return DataResponse<Http::STATUS_CREATED, array{id: int, titulo: string, consulta: array<string, mixed>, tipo: string, autor: string, autor_nombre: string, actualizada: int, editable: bool}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 201: The stored pregunta
	 * 422: Understood and refused — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::WRITE_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/preguntas')]
	public function crearPregunta(string $titulo, array $consulta, string $tipo = 'barra'): DataResponse {
		return $this->write(fn (): DataResponse => new DataResponse($this->saved->createQuestion($titulo, $consulta, $tipo), Http::STATUS_CREATED));
	}

	/**
	 * Changes a pregunta: what is left out stays as it was. Its creator or
	 * whoever administers Estadística may; anyone else gets a 403.
	 *
	 * @param int $id the pregunta's id, as the list served it
	 * @param ?string $titulo a new title
	 * @param ?array<string, mixed> $consulta a new spec, kept as sent
	 * @param ?string $tipo barra, linea or tabla
	 * @return DataResponse<Http::STATUS_OK, array{id: int, titulo: string, consulta: array<string, mixed>, tipo: string, autor: string, autor_nombre: string, actualizada: int, editable: bool}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, list<empty>, array{}>
	 *
	 * 200: The pregunta as it now reads
	 * 403: Not this person's to change — {message: the Spanish sentence}
	 * 404: No pregunta has that id
	 * 422: Understood and refused — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::WRITE_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/preguntas/{id}', requirements: ['id' => '\d+'])]
	public function editarPregunta(int $id, ?string $titulo = null, ?array $consulta = null, ?string $tipo = null): DataResponse {
		return $this->write(fn (): DataResponse => new DataResponse($this->saved->updateQuestion($id, $titulo, $consulta, $tipo)));
	}

	/**
	 * Deletes a pregunta. A tablero that shows it keeps its card, which says
	 * the pregunta was deleted. Its creator or whoever administers Estadística
	 * may; anyone else gets a 403.
	 *
	 * @param int $id the pregunta's id, as the list served it
	 * @return DataResponse<Http::STATUS_OK|Http::STATUS_NOT_FOUND, list<empty>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, array{message: string}, array{}>
	 *
	 * 200: Deleted
	 * 403: Not this person's to delete — {message: the Spanish sentence}
	 * 404: No pregunta has that id
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::WRITE_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/preguntas/{id}', requirements: ['id' => '\d+'])]
	public function eliminarPregunta(int $id): DataResponse {
		return $this->write(function () use ($id): DataResponse {
			$this->saved->deleteQuestion($id);

			return new DataResponse([]);
		});
	}

	/**
	 * Every tablero, the most recently changed first. tarjetas are its cards
	 * in order: each names a pregunta by id and spans 1, 2 or 3 of the
	 * tablero's columns (ancho). A card's pregunta may since have been
	 * deleted; the card then says so.
	 *
	 * @return DataResponse<Http::STATUS_OK, list<array{id: int, titulo: string, tarjetas: list<array{pregunta: int, ancho: int}>, autor: string, autor_nombre: string, actualizado: int, editable: bool}>, array{}>
	 *
	 * 200: The tableros
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/tableros')]
	public function tableros(): DataResponse {
		return new DataResponse($this->saved->listDashboards());
	}

	/**
	 * One tablero, as GET tableros serves it.
	 *
	 * @param int $id the tablero's id, as the list served it
	 * @return DataResponse<Http::STATUS_OK, array{id: int, titulo: string, tarjetas: list<array{pregunta: int, ancho: int}>, autor: string, autor_nombre: string, actualizado: int, editable: bool}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, list<empty>, array{}>
	 *
	 * 200: The tablero
	 * 404: No tablero has that id
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/tableros/{id}', requirements: ['id' => '\d+'])]
	public function tablero(int $id): DataResponse {
		try {
			return new DataResponse($this->saved->getDashboard($id));
		} catch (DoesNotExistException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Saves a tablero, visible to all the staff (D6). Each card must name a
	 * pregunta that exists.
	 *
	 * @param string $titulo what the staff see in the list, up to 200 characters
	 * @param list<array{pregunta: int, ancho?: int}> $tarjetas the cards in order; ancho is 1, 2 or 3 and 1 when left out
	 * @return DataResponse<Http::STATUS_CREATED, array{id: int, titulo: string, tarjetas: list<array{pregunta: int, ancho: int}>, autor: string, autor_nombre: string, actualizado: int, editable: bool}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 201: The stored tablero
	 * 422: Understood and refused — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::WRITE_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/tableros')]
	public function crearTablero(string $titulo, array $tarjetas = []): DataResponse {
		return $this->write(fn (): DataResponse => new DataResponse($this->saved->createDashboard($titulo, $tarjetas), Http::STATUS_CREATED));
	}

	/**
	 * Changes a tablero: what is left out stays as it was, and tarjetas
	 * replaces the whole list. A card it gains must name a pregunta that
	 * exists; one it keeps may name a deleted one. Its creator or whoever
	 * administers Estadística may; anyone else gets a 403.
	 *
	 * @param int $id the tablero's id, as the list served it
	 * @param ?string $titulo a new title
	 * @param ?list<array{pregunta: int, ancho?: int}> $tarjetas the cards in their new order
	 * @return DataResponse<Http::STATUS_OK, array{id: int, titulo: string, tarjetas: list<array{pregunta: int, ancho: int}>, autor: string, autor_nombre: string, actualizado: int, editable: bool}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, list<empty>, array{}>
	 *
	 * 200: The tablero as it now reads
	 * 403: Not this person's to change — {message: the Spanish sentence}
	 * 404: No tablero has that id
	 * 422: Understood and refused — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::WRITE_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/tableros/{id}', requirements: ['id' => '\d+'])]
	public function editarTablero(int $id, ?string $titulo = null, ?array $tarjetas = null): DataResponse {
		return $this->write(fn (): DataResponse => new DataResponse($this->saved->updateDashboard($id, $titulo, $tarjetas)));
	}

	/**
	 * Deletes a tablero; its preguntas stay. Its creator or whoever
	 * administers Estadística may; anyone else gets a 403.
	 *
	 * @param int $id the tablero's id, as the list served it
	 * @return DataResponse<Http::STATUS_OK|Http::STATUS_NOT_FOUND, list<empty>, array{}>|DataResponse<Http::STATUS_FORBIDDEN, array{message: string}, array{}>
	 *
	 * 200: Deleted
	 * 403: Not this person's to delete — {message: the Spanish sentence}
	 * 404: No tablero has that id
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::WRITE_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/tableros/{id}', requirements: ['id' => '\d+'])]
	public function eliminarTablero(int $id): DataResponse {
		return $this->write(function () use ($id): DataResponse {
			$this->saved->deleteDashboard($id);

			return new DataResponse([]);
		});
	}

	/**
	 * The Metas Sanitarias of a year, month by month (a12). For each meta:
	 * the establishment's numerador, denominador and %, and the gaps to its
	 * meta comprometida and to the meta nacional (in points). Only our
	 * centre's figures: the published fields nacional, pares and aviso are
	 * null. poblacion.falta_oficial marks a meta whose ages cut a band, or
	 * whose denominador only the establishment gives: no denominador until its
	 * denominador comprometido (docs/adr/0007). Percentages are percentages:
	 * 90 is 90 %.
	 *
	 * A Serie A month adds up to that month; a Serie P month is the
	 * latest corte up to it (June, December); a month past the data has no
	 * figure. A manual meta (VIII) is its typed cumplimiento. numerador and
	 * denominador are the meta's routes as its seed file writes them, with the
	 * REM dictionaries they cite (docs/adr/0008).
	 *
	 * The local series is this install's establishment (app config); a request
	 * that names another is refused (suite ADR-0009). fecha_corte_local is its
	 * own last month with a written number in each serie (YYYY-MM by fuente
	 * id; null without an establishment): a Serie A month past it has no
	 * figure.
	 *
	 * ponytail: the list is the one route. A route per meta joins when a
	 * consumer needs one alone.
	 *
	 * @param ?int $anio the metas' year; the newest with metas up to the current year when omitted
	 * @param string $pares accepted and ignored: there are no peers
	 * @param ?string $establecimiento the configured establishment's DEIS code, the one answered when omitted
	 * @return DataResponse<Http::STATUS_OK, array{anios: list<int>, anio: int, nombre: string, referencia: string, nota: ?string, diccionarios: array<string, string>, version: int, establecimiento: ?string, pares: ?array<string, string>, aviso: ?string, fuentes: list<array{id: string, nombre: string, origen: string, fecha_corte: ?string, filas: int, estado: string, anios: list<array{anio: int, fecha_corte: ?string, filas: int, estado: string, sin_descripcion: int, etiquetas_de: ?int}>, tipo: string, archivo: ?array{rechazo: ?string, rechazado_el: ?int, dimensiones: list<string>, numericas: list<string>}}>, fecha_corte_local: ?array<string, ?string>, indicadores: list<array{codigo: string, nombre: string, indicador: string, resolucion: ?array{numerador: string, denominador: string, evaluacion: string, regla: string}, meta_nacional: float, meta_comprometida: ?float, peso: ?float, nota: ?string, numerador: ?array<string, mixed>, denominador: ?array<string, mixed>, manual: bool, cumplimiento: ?float, denominador_comprometido: ?float, poblacion: ?array{comprometida: bool, corte: ?string, factor: ?float, falta_oficial: bool}, meses: list<array{mes: string, numerador: ?float, denominador: ?float, porcentaje: ?float, brecha_comprometida: ?float, brecha_nacional: ?float, nacional: ?float, pares: ?float}>}>}, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, list<empty>, array{}>
	 *
	 * 200: The year's metas, month by month
	 * 400: The year cannot hold metas — {message: the Spanish sentence}
	 * 404: No metas are loaded for that year
	 * 422: Understood and refused, as another establishment's figures or a consulta past its time — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/indicadores')]
	public function indicadores(?int $anio = null, string $pares = 'tipo', ?string $establecimiento = null): DataResponse {
		$current = $this->window->currentYear();
		// 400, not 422: the request itself is unintelligible (fuente()'s rule).
		if ($anio !== null && ($anio < YearWindow::EARLIEST || $anio > $current + 1)) {
			return new DataResponse(['message' => sprintf('El año de las metas debe estar entre %d y %d.', YearWindow::EARLIEST, $current + 1)], Http::STATUS_BAD_REQUEST);
		}

		try {
			return new DataResponse($this->goals->evaluate($anio, $this->local($establecimiento)));
		} catch (DoesNotExistException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * The Resumen (docs/adr/0009): one card per meta of the newest metas, for
	 * the establishment. Each card is the meta's last month with a figure
	 * (mes, YYYY-MM): its numerador, denominador and %, the same as GET
	 * indicadores' local series for that month, and whether it cumple against
	 * its meta comprometida when one is typed, else the meta nacional. A
	 * manual meta (VIII) is its cumplimiento informado, with no mes. A month
	 * with no written number in any of the meta's cells has no figure, never 0.
	 * datos_al (YYYY-MM) is the establishment's own last month in the meta's
	 * serie, the fecha_corte_local GET indicadores serves for its fuente: a
	 * Serie P mes shows its latest corte, so the two can differ. None for a
	 * manual meta. estado says why a meta shows none: «falta el denominador oficial de
	 * <año>» while no denominador comprometido is typed and only one gives it,
	 * or its ages cut a PIV band. resolucion is what its resolución de metas
	 * writes for it: the numerador, the denominador, how often it is evaluated
	 * and what the establishment may commit to; null when the seed writes
	 * none. Only the establishment's own figures are asked.
	 *
	 * The card's year is the latest with a figure of the establishment, from
	 * a planilla or from DEIS, and never past the metas' own, which it is with
	 * no figure at all: next year's metas, loaded in October, are counted over
	 * this year.
	 * historico is the meta over each year of the ventana up to that one,
	 * oldest first, its periodos moved by whole years: each month's mes,
	 * numerador, denominador and % (Serie P at its June and December cortes,
	 * each its own: a corte not reported is null, never the one before), and
	 * cierre, December's %, once the year is over. estado is «sin datos
	 * comparables» for a year whose own diccionario labels a código × columna
	 * of the ruta otherwise (case, accents and plurals aside), borrows its
	 * diccionario, or whose periodos reach before the ventana; such a year has
	 * no months. A manual meta has none.
	 *
	 * What a figure's source panel shows (docs/adr/0009): origen and
	 * fecha_corte, on the card for its mes and on each month of historico,
	 * say where that month comes from: «planilla del establecimiento», saved
	 * that day (YYYY-MM-DD), for a month its planilla covers (docs/adr/0010),
	 * else «datos públicos DEIS», cut at that year's fecha de corte: the
	 * establishment's own last month with a figure (YYYY-MM).
	 * A month counted over a figure typed in Configuración has origen
	 * «escrito en Configuración» and a null fecha_corte.
	 * Each year of historico carries its
	 * ruta: the numerador's and the denominador's fuente, its nombre as GET
	 * fuentes serves it, periodo (desde, hasta: YYYY-MM, moved to that year)
	 * and the códigos to add (sumar) and subtract (restar), one list per
	 * consulta, each labelled for its columns by that year's diccionario as
	 * POST consultas labels it. A denominador of FONASA's inscritos is fuente
	 * piv, named, with no periodo and no códigos; one
	 * only a commitment gives is null.
	 *
	 * meta_minima (Res. Exenta 732) is the lowest meta comprometida the
	 * meta's seed rule allows, a reference only: porcentaje, rounded half up
	 * to one decimal, from the proyección to December of the year before the
	 * metas' (base): the one typed in Configuración, else the last figure read
	 * of that year; Meta II's stricter branch applies unless «Cumple la de
	 * <año>» is ticked there. motivo says why there is no porcentaje («falta la
	 * proyección a diciembre de <año>») and is null otherwise. A fixed minimum
	 * (Metas VII and VIII) is the same from any proyección, with base null.
	 * Null when the seed writes no rule. referencia cites the metas'
	 * resolución and OOTT.
	 *
	 * The establishment is this install's (app config); a request that names
	 * another is refused (suite ADR-0009). Its Resumen is the stored one,
	 * rebuilt in the background after each change it reads (docs/adr/0009),
	 * so every reader sees the same figures until the next.
	 *
	 * nota is always null.
	 *
	 * @param ?string $establecimiento the configured establishment's DEIS code, the one answered when omitted
	 * @return DataResponse<Http::STATUS_OK, array{anio: int, nombre: string, referencia: string, establecimiento: ?string, metas: list<array{codigo: string, nombre: string, indicador: string, resolucion: ?array{numerador: string, denominador: string, evaluacion: string, regla: string}, meta_nacional: float, meta_comprometida: ?float, manual: bool, estado: ?string, mes: ?string, datos_al: ?string, numerador: ?float, denominador: ?float, porcentaje: ?float, cumple: ?bool, historico: list<array{anio: int, estado: ?string, cierre: ?float, meses: list<array{mes: string, numerador: ?float, denominador: ?float, porcentaje: ?float, origen: ?string, fecha_corte: ?string}>, ruta: array{numerador: ?array{fuente: string, nombre: string, desde: ?string, hasta: ?string, sumar: list<list<array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<string, string>, nota: ?string}>>, restar: list<list<array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<string, string>, nota: ?string}>>}, denominador: ?array{fuente: string, nombre: string, desde: ?string, hasta: ?string, sumar: list<list<array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<string, string>, nota: ?string}>>, restar: list<list<array{codigo: string, hoja: string, seccion: string, prestacion: string, columnas: array<string, string>, nota: ?string}>>}}}>, origen: ?string, fecha_corte: ?string, meta_minima: ?array{porcentaje: ?float, base: ?int, motivo: ?string}}>, nota: ?string}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, list<empty>, array{}>
	 *
	 * 200: The newest metas' cards
	 * 404: No metas are loaded
	 * 422: Understood and refused, as another establishment's figures or a consulta past its time — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/resumen')]
	public function resumen(?string $establecimiento = null): DataResponse {
		try {
			return new DataResponse($this->resumen->read($this->local($establecimiento)));
		} catch (DoesNotExistException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * «Planillas REM»: the planillas of one year, serie by month, for every
	 * account. A month's estado is «leida», «rechazada» (motivo, the Spanish
	 * reason), «en_llenado» (DEIS's blank form, or saved and not read yet),
	 * «falta», «deis» (no planilla, and DEIS published the month's figures) or
	 * null (not begun); P has June and December alone. cifras says where the
	 * month's figures come from («planilla», «deis» or null). No figure is
	 * served. archivo names the newest saved file of that serie and month (a
	 * refused one only when no planilla of that month has its figures counted), its
	 * folder and its version de formulario; enlace (a path of this
	 * Nextcloud) is given only when the person who asks can reach the file
	 * themselves, and puede_editar is their own permission on it. repetidas are
	 * the read files that say that serie and month when there are two or more,
	 * each as archivo, the newest, which counts, first. otros are the
	 * files with no serie, month or year the route answers to place them by, and
	 * the refused ones of a month of anio that shows a planilla whose figures count. crear: the person who asks may
	 * make that month's planilla (POST planillas). rechazadas counts the refused
	 * ones of every year. mes is the last month of the year that has begun, and
	 * anios the years to offer.
	 *
	 * @param ?int $anio the year, the current one when omitted
	 * @return DataResponse<Http::STATUS_OK, array{anio: int, mes: int, anios: list<int>, rechazadas: int, series: list<array{serie: string, informa: bool, meses: list<array{mes: int, estado: ?string, motivo: ?string, cifras: ?string, archivo: ?array{nombre: string, carpeta: string, version: ?string, enlace: ?string, puede_editar: bool}, repetidas: list<array{nombre: string, carpeta: string, version: ?string, enlace: ?string, puede_editar: bool}>, crear: bool}>}>, otros: list<array{estado: string, motivo: ?string, archivo: array{nombre: string, carpeta: string, version: ?string, enlace: ?string, puede_editar: bool}}>}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The year's planillas
	 * 422: Understood and refused, a year out of range — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::READ_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/planillas')]
	public function planillas(?int $anio = null): DataResponse {
		try {
			return new DataResponse($this->planillas->year($anio));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * «Crear»: the planilla of one serie and month, to open in Euro-Office
	 * (enlace, a path of this Nextcloud). When its file is not there, it is made
	 * from DEIS's blank form, unchanged, in «<año>/Serie <serie>» of the team
	 * folder «REM», without one of the chosen folder; when it is, nothing is
	 * written.
	 *
	 * @param int $anio the year
	 * @param string $serie A, P, BM, BS or D
	 * @param int $mes the month, 1 to 12; June or December for P
	 * @return DataResponse<Http::STATUS_OK, array{enlace: string}, array{}>|DataResponse<Http::STATUS_FORBIDDEN|Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The planilla, there or just made
	 * 403: No write permission on the planilla folder — {message: the Spanish sentence}
	 * 422: Understood and refused, as a month that has not begun — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::WRITE_LIMIT, period: self::PERIOD)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/planillas')]
	public function crearPlanilla(int $anio, string $serie, int $mes): DataResponse {
		return $this->write(fn (): DataResponse => new DataResponse($this->planillas->create($anio, $serie, $mes)));
	}

	/**
	 * The establishment whose figures every route answers: this install's
	 * (suite ADR-0009). A request that names another is refused.
	 *
	 * @throws RefusedException
	 */
	private function local(?string $establecimiento): Establishment {
		$local = $this->establishment->get();
		if ($establecimiento !== null && trim($establecimiento) !== $local->deisCode) {
			throw new RefusedException('Solo se muestran las cifras de tu establecimiento: no puedes pedir las de otro.');
		}

		return $local;
	}

	/**
	 * A change to a pregunta or a tablero, with its three refusals answered
	 * in one place: not found (404), not this person's (403), and understood
	 * and refused (422).
	 *
	 * @param Closure(): DataResponse $change
	 */
	private function write(Closure $change): DataResponse {
		try {
			return $change();
		} catch (DoesNotExistException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}
}
