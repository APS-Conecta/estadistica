<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Controller;

use APS\Common\RefusesOcs;
use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Consult\RemForm;
use OCA\Estadistica\Exception\RefusedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * «Consultar el REM» over OCS: any figure our centre reported, where its form
 * writes it. Open to every account and rate-limited like ApiController's
 * reads. No route takes an establishment: the figures are always this
 * install's own (suite ADR-0009).
 */
#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
class RemController extends OCSController {
	use RefusesOcs;

	public function __construct(
		IRequest $request,
		private RemForm $form,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The REM's hojas and secciones of a year, in the order of DEIS's form and
	 * with its own titles, by serie. seccion names a sección for GET
	 * rem/seccion: its letra, or the row where it starts when the form writes
	 * no letra or repeats it. con_cifras says whether the establishment has a
	 * figure in it at some month of the year, from a planilla or from DEIS: one
	 * whose column DEIS's file does not name, or a total's, included.
	 *
	 * fechas are the months of any year (YYYY-MM), oldest first, with a figure
	 * of the establishment: in Serie P, its cuts; in the other four, the months
	 * any of them has one in.
	 *
	 * @param ?int $anio the year; when omitted, the newest with a figure of the establishment, else the newest with a form
	 * @return DataResponse<Http::STATUS_OK, array{anio: int, series: list<array{serie: string, fechas: list<string>, hojas: list<array{hoja: string, titulo: string, secciones: list<array{seccion: string, letra: string, titulo: string, con_cifras: bool}>}>}>}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The year's hojas and secciones
	 * 422: Understood and refused, as a year with no form or an install with no establishment — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/rem/hojas')]
	public function hojas(?int $anio = null): DataResponse {
		try {
			return new DataResponse($this->form->index($anio));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * A sección as DEIS's form of that year draws it, with the establishment's
	 * figures at every date of the year: the planilla's in a month one covers,
	 * a blank of it included, else DEIS's (docs/adr/0010).
	 *
	 * fechas are the months the establishment reported in the serie (mes,
	 * YYYY-MM), oldest first, each with its origen: «planilla del
	 * establecimiento», saved that day (fecha_corte, YYYY-MM-DD), or «datos
	 * públicos DEIS», cut at the year's fecha de corte (YYYY-MM). fecha is the
	 * newest with a figure in this sección; null with none.
	 *
	 * With de, seccion is the name the form of that year gives it, and the
	 * answer is the sección of the same hoja that has most of its códigos in
	 * the year's own form; with a tie, the one with the same letra, then the
	 * first. When none has any, the form did not have it: 422.
	 *
	 * A tabla's columnas carry the form's headings by levels, top first
	 * (niveles), and columna, the sheet's own number. A fila is its row in the
	 * sheet, with its text by levels; encabezado marks one that only heads the
	 * rows below it, and cerrada one DEIS closed: neither has figures. celdas
	 * are the columnas where DEIS's file has a column for the row's código:
	 * in any other the row has no figure to give. cifras has one list per
	 * fecha, with one figure per celda; null is a blank, sin informar, never 0.
	 * sin_columna marks a fila for which DEIS's file leaves a column without a
	 * name: a figure there has no place in the form, and is in no cifras
	 * (docs/adr/0015).
	 *
	 * total marks a fila the form computes: DEIS gives it no código and
	 * publishes no figure of it. Its cifras are the form's own formula over the
	 * establishment's figures of that fecha; null when every cell it adds is
	 * blank. ilegibles are the columnas that stay without a figure because the
	 * formula needs a cell the app cannot read, or would leave out a sin_columna
	 * fila it adds elsewhere; a total with neither celdas nor ilegibles is one
	 * for which DEIS's file writes no formula. suma are the filas it adds, or
	 * takes away (resta), with the hoja and the sección they are in and the
	 * columnas where it does; empty when in every columna it adds each fila of
	 * its tabla with a celda there, and no other.
	 *
	 * @param int $anio the year
	 * @param string $serie A, BM, BS, D or P
	 * @param string $hoja the hoja's name, as GET rem/hojas gives it
	 * @param string $seccion the sección's name, as GET rem/hojas gives it
	 * @param ?int $de the year whose form gives seccion that name; when omitted, anio
	 * @return DataResponse<Http::STATUS_OK, array{anio: int, serie: string, hoja: string, hoja_titulo: string, seccion: string, letra: string, titulo: string, fecha: ?string, fechas: list<array{mes: string, origen: string, fecha_corte: ?string}>, tablas: list<array{columnas: list<array{columna: int, niveles: list<string>}>, filas: list<array{fila: int, niveles: list<string>, codigo: ?string, encabezado: bool, cerrada: bool, total: bool, sin_columna: bool, ilegibles: list<int>, suma: list<array{hoja: string, seccion: string, fila: int, niveles: list<string>, resta: bool, columnas: list<int>}>, celdas: list<int>, cifras: list<list<?float>>}>}>}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The sección and its figures
	 * 422: Understood and refused, as a hoja the year's form does not have — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/rem/seccion')]
	public function seccion(int $anio, string $serie, string $hoja, string $seccion, ?int $de = null): DataResponse {
		try {
			return new DataResponse($this->form->seccion($anio, $serie, $hoja, $seccion, $de));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}
}
