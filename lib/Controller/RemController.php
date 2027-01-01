<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Estadistica\Controller;

use APS\Common\RefusesOcs;
use OCA\Estadistica\AppInfo\Application;
use OCA\Estadistica\Consult\RemForm;
use OCA\Estadistica\Consult\RemSearch;
use OCA\Estadistica\Consult\RemWorkbook;
use OCA\Estadistica\Exception\RefusedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use SensitiveParameter;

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
		private RemSearch $search,
		private RemWorkbook $workbook,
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
	 * públicos DEIS», cut at the year's fecha de corte (YYYY-MM). enlace is the
	 * path of this Nextcloud that opens the planilla those figures are of, for
	 * whoever holds it in their own Files; null for anyone else, and for DEIS's.
	 * fecha is the newest with a figure in this sección; null with none.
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
	 * no_suman has one value per celda: null where its months may be added from
	 * January, else why not. personas and lugares may be in more than one month;
	 * existencias are what there is on a day, and capacidad what could be used;
	 * no_consta is what DEIS's manual does not settle; sin_revisar, a fila or a
	 * columna that is not the same in the nearest form of the reviewed list; and
	 * nueva, a fila that form, older than this one, has not or has with another
	 * text (docs/adr/0016). A total has the first reason of what it adds.
	 *
	 * con_manual says whether GET rem/manual has a text of the sección, by the
	 * anio and the seccion of this answer.
	 *
	 * @param int $anio the year
	 * @param string $serie A, BM, BS, D or P
	 * @param string $hoja the hoja's name, as GET rem/hojas gives it
	 * @param string $seccion the sección's name, as GET rem/hojas gives it
	 * @param ?int $de the year whose form gives seccion that name; when omitted, anio
	 * @return DataResponse<Http::STATUS_OK, array{anio: int, serie: string, hoja: string, hoja_titulo: string, seccion: string, letra: string, titulo: string, con_manual: bool, fecha: ?string, fechas: list<array{mes: string, origen: string, fecha_corte: ?string, enlace: ?string}>, tablas: list<array{columnas: list<array{columna: int, niveles: list<string>}>, filas: list<array{fila: int, niveles: list<string>, codigo: ?string, encabezado: bool, cerrada: bool, total: bool, sin_columna: bool, ilegibles: list<int>, suma: list<array{hoja: string, seccion: string, fila: int, niveles: list<string>, resta: bool, columnas: list<int>}>, celdas: list<int>, no_suman: list<?string>, cifras: list<list<?float>>}>}>}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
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

	/**
	 * What DEIS's manual says of a sección, in its own words (docs/adr/0016).
	 *
	 * titulo and anio are the manual's: of the form's own year or, for a form
	 * newer than the last manual, the last one's, when its form had the sección
	 * with the same letra and titulo. pagina is the number printed on the page
	 * where the text starts, and texto its paragraphs, as plain text. sigue is
	 * the page where the manual goes on when the text is not whole, because a
	 * table follows; null when it is.
	 *
	 * @param int $anio the year
	 * @param string $serie A, BM, BS, D or P
	 * @param string $hoja the hoja's name, as GET rem/hojas gives it
	 * @param string $seccion the sección's name, as GET rem/hojas gives it
	 * @return DataResponse<Http::STATUS_OK, array{titulo: string, anio: int, pagina: int, texto: list<string>, sigue: ?int}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The text and where it is
	 * 422: Understood and refused, as a sección the manual does not describe — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/rem/manual')]
	public function manual(int $anio, string $serie, string $hoja, string $seccion): DataResponse {
		try {
			return new DataResponse($this->form->manual($anio, $serie, $hoja, $seccion));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * One column of a sección, as the form of that year draws it, over every
	 * date of the serie: the fechas GET rem/hojas gives it, oldest first.
	 *
	 * filas are the sección's filas with a código and its totals. cifras has
	 * one figure per fecha, and is empty when the fila has none at any; null is
	 * a blank, or a fecha whose form does not have the same fila or the same
	 * columna. A fila is the same with the same código and the same text, the
	 * headings above it included, or one text the ending of the other; a total,
	 * with its sección and its text. A columna is the same with its whole
	 * heading or, when no other of the sección has it, without the first level
	 * (docs/adr/0015).
	 *
	 * The years are followed one by one from anio, and stop at the first that
	 * fails: antes is that year among the earlier ones and despues among the
	 * later ones, null when none fails. motivo says why: sin_formulario (the
	 * app holds no form of that year), sin_fila, otro_texto, fila_repetida
	 * (more than one could be it), sin_columna or columna_repetida. niveles is
	 * the fila's text in that year's form when it is another; empty otherwise.
	 *
	 * @param int $anio the year
	 * @param string $serie A, BM, BS, D or P
	 * @param string $hoja the hoja's name, as GET rem/hojas gives it
	 * @param string $seccion the sección's name, as GET rem/hojas gives it
	 * @param ?int $columna one of the columna GET rem/seccion gives; when omitted, the first of each tabla
	 * @return DataResponse<Http::STATUS_OK, array{fechas: list<string>, filas: list<array{fila: int, cifras: list<?float>, antes: ?array{anio: int, motivo: string, niveles: list<string>}, despues: ?array{anio: int, motivo: string, niveles: list<string>}}>}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The column's figures at every date
	 * 422: Understood and refused, as a columna the sección does not have — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/rem/evolucion')]
	public function evolucion(int $anio, string $serie, string $hoja, string $seccion, ?int $columna = null): DataResponse {
		try {
			return new DataResponse($this->form->evolucion($anio, $serie, $hoja, $seccion, $columna));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * One column of a sección at the same month of several years, side by side.
	 * The filas are the ones of the form of the newest of them (anio), by their
	 * row in it, as GET rem/seccion gives that year: each one with a código, each
	 * total and each closed one. columna is the one shown, by its number in that
	 * form; null for the first of each tabla.
	 *
	 * anios are the years asked, oldest first, each with the origen and the
	 * fecha_corte of its figures, as in GET rem/seccion; null when the
	 * establishment reported nothing in the serie that month. cifras and
	 * estados have one value per year. estados says what each is: cifra;
	 * sin_informar (nobody filled the cell); no_comparable (that year, or one
	 * between it and anio, the fila or the columna is not the same, by the rule
	 * of GET rem/evolucion); cerrada (DEIS closed the fila in the form of anio);
	 * ilegible (that year's file of DEIS gives a column no name, or no formula
	 * the app can read); sin_celda (that year's file has no column there for
	 * the fila). cifras is null in all but the first.
	 *
	 * With desde_enero, each year's figure is what its months from January to mes
	 * add, and faltan are the months, from 1, in which the cell has none: they add
	 * nothing. Where the months are not to be added, no_suman says why, one value
	 * per year as in no_suman of GET rem/seccion, and the estado is no_se_suma: a
	 * total's is the one of each year's own form. origen names every one of its
	 * months'. Without it, no_suman has only nulls and no month is missing.
	 *
	 * cambio is the last year's figure less the first's; null when either has
	 * none, and with one year alone. antes is the first year back from anio in
	 * which the fila does not compare, and why, as in GET rem/evolucion; null
	 * when every one does.
	 *
	 * @param string $anios the years, separated by commas: each with a figure of the establishment that month, as the fechas of GET rem/hojas say
	 * @param int $mes the month: 6 or 12 in Serie P
	 * @param string $serie A, BM, BS, D or P
	 * @param string $hoja the hoja's name, as GET rem/hojas gives it
	 * @param string $seccion the sección's name, as GET rem/hojas gives it
	 * @param ?int $columna one of the columna GET rem/seccion gives; when omitted, the first of each tabla
	 * @param ?int $de the year whose form gives seccion that name and columna that number; when omitted, the newest of anios
	 * @param bool $desde_enero whether each year's figure is the sum of its months from January to mes
	 * @return DataResponse<Http::STATUS_OK, array{anio: int, serie: string, hoja: string, seccion: string, columna: ?int, mes: int, anios: list<array{anio: int, origen: ?string, fecha_corte: ?string}>, filas: list<array{fila: int, cifras: list<?float>, estados: list<string>, faltan: list<list<int>>, no_suman: list<?string>, cambio: ?float, antes: ?array{anio: int, motivo: string, niveles: list<string>}}>}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The column in each of the years
	 * 422: Understood and refused, as a year with no figure that month — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/rem/comparacion')]
	public function comparacion(string $anios, int $mes, string $serie, string $hoja, string $seccion, ?int $columna = null, ?int $de = null, bool $desde_enero = false): DataResponse {
		try {
			return new DataResponse($this->form->comparacion(array_map(intval(...), explode(',', $anios)), $mes, $serie, $hoja, $seccion, $columna, $de, $desde_enero));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * One fila as the form of that year draws it, with each of its columnas at
	 * every date of the serie: the fechas GET rem/hojas gives it, oldest first,
	 * each with its origen and its fecha_corte as in GET rem/seccion; null when
	 * the serie has no figure then.
	 *
	 * columnas are those where the form has a cell for the fila, in its order;
	 * none for one DEIS closed (cerrada), and for one whose file gives no column
	 * a name. Each has one of cifras and one of estados per fecha: cifra,
	 * sin_informar, no_comparable, ilegible or sin_celda, as in GET
	 * rem/comparacion. no_suma says why its months are not added from January in
	 * the form of anio, as no_suman in GET rem/seccion; null where they may be.
	 * no_suman says the same of each fecha: a total's is the one of that year's
	 * own form, and null too where the fecha is no_comparable. antes and despues
	 * say where each columna stops, as in GET rem/evolucion.
	 *
	 * totales, grupos and otras say what each columna is, by its heading alone
	 * (docs/adr/0015). totales are the first one, unless it is an age's, and the
	 * same total by sex. grupos are the ages under one heading of the form
	 * (niveles), in its order: each with one columna (todos) or with one for
	 * hombres and one for mujeres, and no two of them overlap. Its total is the
	 * columna those ages are parts of, by sex where the form has it; null when
	 * it has none. otras are all the rest. otras_edades are the years whose form
	 * has the same fila with an age this form has not, by the days it goes from
	 * and up to and not by its text, up to the first where none of its columnas
	 * compares.
	 *
	 * marcas are the columnas that give what marcar asks for. cosas has one list,
	 * of those that are all of it at once; when the form has none, one list for
	 * each thing asked, for it does not cross them. faltan are the things asked
	 * the fila has no columna of, as marcar writes them, and edades the ages it
	 * has when one of them is an age: an age is never approximated, split or
	 * added up.
	 *
	 * @param int $anio the year
	 * @param string $serie A, BM, BS, D or P
	 * @param string $hoja the hoja's name, as GET rem/hojas gives it
	 * @param string $seccion the sección's name, as GET rem/hojas gives it
	 * @param string $fila the fila's codigo or, when it has none, its number, as GET rem/seccion gives them
	 * @param ?int $de the year whose form gives seccion that name, and fila and the columnas of marcar those numbers; when omitted, anio
	 * @param string $marcar what to look for in its columnas, separated by commas: ages («15 a 19 anos», «80 anos y mas», «menor de 5 anos»), hombres or mujeres, and the columnas of another thing by their number, separated by dots
	 * @return DataResponse<Http::STATUS_OK, array{anio: int, serie: string, hoja: string, seccion: string, fila: int, niveles: list<string>, codigo: ?string, cerrada: bool, fechas: list<array{mes: string, origen: ?string, fecha_corte: ?string}>, columnas: list<array{columna: int, niveles: list<string>, cifras: list<?float>, estados: list<string>, no_suma: ?string, no_suman: list<?string>, antes: ?array{anio: int, motivo: string, niveles: list<string>}, despues: ?array{anio: int, motivo: string, niveles: list<string>}}>, totales: list<int>, grupos: list<array{niveles: list<string>, total: ?array{todos: ?int, hombres: ?int, mujeres: ?int}, edades: list<array{edad: string, todos: ?int, hombres: ?int, mujeres: ?int}>}>, otras: list<int>, otras_edades: list<int>, marcas: array{cosas: list<list<int>>, faltan: list<string>, edades: list<string>}}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The fila at every date
	 * 422: Understood and refused, as a fila the year's form does not have — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/rem/fila')]
	public function fila(int $anio, string $serie, string $hoja, string $seccion, string $fila, ?int $de = null, string $marcar = ''): DataResponse {
		try {
			return new DataResponse($this->form->fila($anio, $serie, $hoja, $seccion, $fila, $de, $marcar));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * The filas that fit a question in plain words, by fixed rules
	 * (docs/adr/0016): the same question gives the same answer. Its text is
	 * neither stored, logged nor given back.
	 *
	 * lugar is the sección to open when the question names a hoja or a sección
	 * and nothing else; filas is empty then. Else filas are those that fit, best
	 * first, up to ten: none when nothing does. With abre, the first is the main
	 * fila of the programme the question names or, when it has no columna of an
	 * age asked, the fila that has it; or clearly better than the rest; or the
	 * question is its codigo. Up to four others follow.
	 *
	 * pide is what the question sets besides: edades and sexo, as marcar of GET
	 * rem/fila takes them; the years named, or the first (desde) or the last
	 * (hasta) of an open end; the month; whether the months go from January
	 * (desde_enero), and whether years are compared (compara). Nothing in it says
	 * that the form has the age or the establishment a figure of the year.
	 * pedidas are the columnas with the words of the question that the fila has
	 * nowhere else, those of each thing together: marcar takes them too.
	 *
	 * anio is the year whose form gives the fila that seccion, that number and
	 * those niveles. hasta is the same year when no later form has the fila;
	 * null for one of the form in use. columna is the heading of the fila's
	 * first columna, and mes, cifra, origen and fecha_corte its newest figure of
	 * the establishment; null with none. cifras, antes and despues are that
	 * columna's, as in GET rem/evolucion, with one figure per fecha; cifras is
	 * empty with none.
	 *
	 * @param string $pregunta the question, 200 characters at most
	 * @return DataResponse<Http::STATUS_OK, array{lugar: ?array{anio: int, serie: string, hoja: string, seccion: string}, abre: bool, filas: list<array{anio: int, serie: string, hoja: string, seccion: string, letra: string, titulo: string, fila: int, niveles: list<string>, codigo: ?string, hasta: ?int, columna: list<string>, pedidas: list<list<int>>, mes: ?string, cifra: ?float, origen: ?string, fecha_corte: ?string, fechas: list<string>, cifras: list<?float>, antes: ?array{anio: int, motivo: string, niveles: list<string>}, despues: ?array{anio: int, motivo: string, niveles: list<string>}}>, pide: array{edades: list<string>, sexo: ?string, anios: list<int>, desde: ?int, hasta: ?int, mes: ?int, desde_enero: bool, compara: bool}}, array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The filas that fit, or the sección to open
	 * 422: Understood and refused, as a question too long — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/rem/buscar')]
	public function buscar(#[SensitiveParameter] string $pregunta): DataResponse {
		try {
			return new DataResponse($this->search->answer($pregunta));
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}

	/**
	 * What the page has on screen as an Excel file: a sección as GET rem/seccion or
	 * GET rem/comparacion gives it, or a fila as GET rem/fila does, with the same
	 * figures. It holds values alone, in one sheet. Over the table go the title, the
	 * centre, the date or the years, where the figures come from and the day each
	 * planilla was saved; then the form's own headings and filas, whole and in its
	 * order; and under it, what its totals add. A figure is a number; a cell sin
	 * informar, or that the form has not, is blank; and no_comparable, no_se_suma and
	 * ilegible are in words.
	 *
	 * The file's name has the hoja, the sección and the date.
	 *
	 * @param int $anio the year, whose form gives seccion that name, fila that number and columnas those numbers
	 * @param int $mes the month: 6 or 12 in Serie P
	 * @param string $serie A, BM, BS, D or P
	 * @param string $hoja the hoja's name, as GET rem/hojas gives it
	 * @param string $seccion the sección's name, as GET rem/hojas gives it
	 * @param string $fila the fila's codigo or, when it has none, its number, as GET rem/seccion gives them: every columna of it, and its total at every date; when omitted, the sección
	 * @param string $comparar the years to set side by side at that month, separated by commas, as anios of GET rem/comparacion; when omitted, that month of anio alone
	 * @param string $columnas the columnas of the sección to show, by the number GET rem/seccion gives them, separated by commas; when omitted, all. With comparar, the one to compare; when omitted, the first of each tabla
	 * @param bool $desde_enero whether each figure is the sum of its months from January to mes
	 * @param bool $con_datos whether to leave out the filas of the sección with no figure in what is shown
	 * @return DataDownloadResponse<Http::STATUS_OK, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', array{}>|DataResponse<Http::STATUS_UNPROCESSABLE_ENTITY, array{message: string}, array{}>
	 *
	 * 200: The file
	 * 422: Understood and refused, as a columna the sección does not have — {message: the Spanish sentence}
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: ApiController::READ_LIMIT, period: ApiController::PERIOD)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/rem/excel')]
	public function excel(int $anio, int $mes, string $serie, string $hoja, string $seccion, string $fila = '', string $comparar = '', string $columnas = '', bool $desde_enero = false, bool $con_datos = false): DataDownloadResponse|DataResponse {
		$numbers = static fn (string $list): array => $list === '' ? [] : array_map(intval(...), explode(',', $list));
		try {
			['name' => $name, 'content' => $content] = $this->workbook->of($anio, $mes, $serie, $hoja, $seccion, $fila, $numbers($comparar), $numbers($columnas), $desde_enero, $con_datos);

			return new DataDownloadResponse($content, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		} catch (RefusedException $e) {
			return $this->refuse($e->getMessage());
		}
	}
}
