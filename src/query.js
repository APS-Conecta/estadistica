/**
 * The builder's half of the consulta (docs/adr/0006): its four steps, Datos →
 * Filtrar → Resumir → Visualizar, and the one spec they become. The builder
 * and the tableros (Slice 7) post that spec to the same OCS route, so the page
 * shows exactly what the API answers (a15). The metas' routes are the same
 * specs, asked on the server: the metas view reads GET indicadores
 * (docs/adr/0006 amendment).
 *
 * Everything here but the three calls at the bottom is pure, so the spec the
 * builder emits is pinned in node (query.test.js, a7). The server's
 * QuerySpec::from() stays the judge: this module only avoids asking what it
 * would refuse.
 */
import { ocsGet, ocsPost } from './api.js'

/** Mirrors QuerySpec::MAX_DIMENSIONS. */
export const MAX_DIMENSIONS = 2

/** The first year a consulta may ask (YearWindow::EARLIEST). */
export const EARLIEST = 2009

/** The grouping dimensions (QuerySpec::DIMENSIONS), in Spanish. */
export const DIMENSIONS = [
	{ id: 'anio', nombre: 'Año' },
	{ id: 'mes', nombre: 'Mes' },
	{ id: 'codigo', nombre: 'Prestación' },
	{ id: 'columna', nombre: 'Columna' },
	{ id: 'tipo', nombre: 'Tipo de establecimiento' },
	{ id: 'dependencia', nombre: 'Dependencia' },
	{ id: 'nivel', nombre: 'Nivel de atención' },
	{ id: 'servicio', nombre: 'Servicio de salud' },
	{ id: 'region', nombre: 'Región' },
	{ id: 'comuna', nombre: 'Comuna' },
]

/**
 * The traits a peer group is chosen by (QuerySpec::TRAITS), each with the key
 * its values carry in the establecimientos catálogo (Register::dimensions).
 * comuna has no values list: it is offered only as the establishment's own.
 */
export const TRAITS = [
	{ id: 'tipo', valores: 'tipos' },
	{ id: 'dependencia', valores: 'dependencias' },
	{ id: 'nivel', valores: 'niveles' },
	{ id: 'servicio', valores: 'servicios' },
	{ id: 'region', valores: 'regiones' },
	{ id: 'comuna', valores: null },
]

/** How an answer is drawn, which a pregunta keeps beside its spec (SavedContent::CHART_TYPES). */
export const CHART_TYPES = [
	{ id: 'barra', nombre: 'Barras' },
	{ id: 'linea', nombre: 'Líneas' },
	{ id: 'tabla', nombre: 'Solo tabla' },
]

/** A pregunta's or a tablero's title, at most (SavedContent::MAX_TITLE). */
export const MAX_TITLE = 200

export const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']

/**
 * 'AAAA-MM' as a person reads it: «agosto de 2026».
 *
 * @param yearMonth
 */
export function monthName(yearMonth) {
	const [year, month] = String(yearMonth).split('-')
	return `${MONTHS[Number(month) - 1] ?? month} de ${year}`
}

/**
 * An Archivo de la unidad's refused read (GET fuentes' archivo), with when it was refused.
 *
 * @param archivo
 */
export function refusalText(archivo) {
	return `Lectura del ${new Date(archivo.rechazado_el * 1000).toLocaleString('es-CL')} rechazada: ${archivo.rechazo}`
}

/**
 * Where a month's figures come from, as GET resumen says it (docs/adr/0010):
 * the planilla with the day its file was saved (AAAA-MM-DD), or DEIS with
 * its fecha de corte: the last month whose rows reach three quarters of the
 * month before's (AAAA-MM).
 *
 * @param origen
 * @param fechaCorte
 */
export function originText(origen, fechaCorte) {
	const [year, month, day] = String(fechaCorte).split('-')
	return day === undefined
		? `${origen}, con cifras hasta ${monthName(fechaCorte)}`
		: `${origen}, guardada el ${Number(day)} de ${monthName(`${year}-${month}`)}`
}

/**
 *
 * @param id
 */
export function dimensionName(id) {
	return DIMENSIONS.find((dimension) => dimension.id === id)?.nombre ?? id
}

/**
 * Whether fuente `id` is an Archivo de la unidad (Archivos::PREFIX).
 *
 * @param id
 */
export function isArchivo(id) {
	return String(id).startsWith('archivo-')
}

/**
 * The dimensions a consulta over `fuente` groups by: an Archivo de la unidad's are anio, mes and its own.
 *
 * @param fuente
 */
export function dimensionsOf(fuente) {
	return fuente?.tipo === 'archivo'
		? [...DIMENSIONS.slice(0, 2), ...fuente.archivo.dimensiones.map((id) => ({ id, nombre: id }))]
		: DIMENSIONS
}

/**
 * The months a fuente can be asked about, oldest first. For REM, every month
 * of each loaded year up to that year's fecha de corte, so no choice points at
 * figures the install does not hold; for an Archivo de la unidad, every month
 * a consulta may ask up to its fecha de corte.
 *
 * @param fuente
 */
export function monthsOf(fuente) {
	const months = []
	if (fuente?.tipo === 'archivo') {
		const [last, lastMonth] = String(fuente.fecha_corte).split('-').map(Number)
		for (let year = EARLIEST; fuente.fecha_corte && year <= last; year++) {
			for (let month = 1; month <= (year === last ? lastMonth : 12); month++) {
				const id = `${year}-${String(month).padStart(2, '0')}`
				months.push({ id, label: monthName(id) })
			}
		}
		return months
	}
	for (const anio of [...(fuente?.anios ?? [])].filter((a) => a.filas > 0).sort((a, b) => a.anio - b.anio)) {
		const last = anio.fecha_corte ? Number(anio.fecha_corte.split('-')[1]) : 12
		for (let month = 1; month <= last; month++) {
			const id = `${anio.anio}-${String(month).padStart(2, '0')}`
			months.push({ id, label: monthName(id) })
		}
	}
	return months
}

/**
 * The Filtrar step as a fuente starts it: its newest year, from January to
 * the fecha de corte, and nothing chosen yet.
 *
 * @param fuente
 */
export function freshFilters(fuente) {
	const newest = monthsOf(fuente).at(-1)?.id ?? null
	return {
		desde: newest === null ? null : `${newest.slice(0, 4)}-01`,
		hasta: newest,
		hoja: null,
		seccion: null,
		codigos: [],
		columnas: [],
		dimensiones: {},
	}
}

/**
 * A fresh builder over the fuentes: the first REM fuente holding figures, else
 * the first Archivo de la unidad with one, grouped by month and compared with
 * the country.
 *
 * @param fuentes
 */
export function initialState(fuentes) {
	const fuente = fuentes.find((f) => f.id.startsWith('rem-') && f.filas > 0)
		?? fuentes.find((f) => f.tipo === 'archivo' && f.fecha_corte) ?? null
	return {
		datos: { fuente: fuente?.id ?? null },
		filtrar: freshFilters(fuente),
		resumir: { agrupar: ['mes'], metrica: 'suma', nacional: true, pares: {} },
		visualizar: { tipo: 'barra' },
	}
}

/**
 * The peer traits actually chosen, in QuerySpec::TRAITS order.
 *
 * @param pares
 */
function chosenPeers(pares) {
	const chosen = {}
	for (const { id } of TRAITS) {
		const value = pares?.[id]
		if (value === true || (typeof value === 'string' && value.trim() !== '')) {
			chosen[id] = value === true ? true : value.trim()
		}
	}
	return chosen
}

/**
 * How many series the consulta will answer: the local one when the install
 * has its establishment, the national one, the peers'.
 *
 * @param resumir
 * @param configured
 */
export function seriesCount(resumir, configured) {
	return (configured ? 1 : 0) + (resumir.nacional ? 1 : 0) + (Object.keys(chosenPeers(resumir.pares)).length > 0 ? 1 : 0)
}

/**
 * Two or more series share one axis, so they compare as promedio por
 * establecimiento: the local promedio IS its suma (one establishment), and
 * the country's suma would sit thousands of times above it (design, Slice 6).
 * One series may be summed. The API still accepts suma with comparar; the
 * builder only never asks for it.
 *
 * @param resumir
 * @param configured
 */
export function metricFor(resumir, configured) {
	return seriesCount(resumir, configured) >= 2 ? 'promedio_establecimiento' : resumir.metrica
}

/**
 * Why the builder cannot ask yet, in Spanish, or '' when it can. The server
 * refuses the same things; this keeps the button honest.
 *
 * @param state
 * @param configured
 */
export function missing(state, configured) {
	const { datos, filtrar, resumir } = state
	if (!datos.fuente) {
		return 'Todavía no hay cifras REM cargadas.'
	}
	if (!filtrar.desde || !filtrar.hasta) {
		return 'Elija el periodo.'
	}
	if (filtrar.desde > filtrar.hasta) {
		return 'El periodo termina antes de empezar.'
	}
	if (isArchivo(datos.fuente)) {
		return filtrar.columnas.length === 0 ? 'Elija al menos una columna.' : ''
	}
	if (!filtrar.hoja) {
		return 'Elija una hoja del REM.'
	}
	if (filtrar.seccion === null) {
		return 'Elija una sección de la hoja.'
	}
	if (filtrar.columnas.length === 0) {
		return 'Elija al menos una columna.'
	}
	if (resumir.agrupar.length > MAX_DIMENSIONS) {
		return `Se agrupa por ${MAX_DIMENSIONS} dimensiones como máximo.`
	}
	if (seriesCount(resumir, configured) === 0) {
		return 'Compare con el país o con pares: esta instalación no tiene su establecimiento configurado.'
	}
	return ''
}

/**
 * The spec the four steps ask, in QuerySpec's key order. `catalogo` is the
 * fuente's catálogo the Filtrar step browsed (Catalog::tree): a sección with
 * no name cannot be named in the spec, so it is sent as its códigos. The
 * Visualizar step never enters the spec — a chart type is how an answer is
 * drawn, not what is asked, and QuerySpec refuses a key it does not know.
 * Over an Archivo de la unidad, the filtros are the dimension values chosen
 * and the number columns, summed, never compared.
 *
 * @param state
 * @param root0
 * @param root0.configured
 * @param root0.catalogo
 */
export function specFrom(state, { configured, catalogo }) {
	const { datos, filtrar, resumir } = state
	if (isArchivo(datos.fuente)) {
		const kept = Object.entries(filtrar.dimensiones ?? {}).filter(([, values]) => values.length > 0)
		return {
			fuente: datos.fuente,
			periodo: { desde: filtrar.desde, hasta: filtrar.hasta },
			filtros: {
				...(kept.length > 0 ? { dimensiones: Object.fromEntries(kept.map(([dimension, values]) => [dimension, [...values].sort()])) } : {}),
				columnas: [...filtrar.columnas].sort(),
			},
			agrupar: [...resumir.agrupar],
			metrica: 'suma',
		}
	}
	const filtros = { hoja: filtrar.hoja }
	if (filtrar.seccion) {
		filtros.seccion = filtrar.seccion
	}
	if (filtrar.codigos.length > 0) {
		filtros.codigos = [...filtrar.codigos]
	} else if (!filtrar.seccion) {
		filtros.codigos = seccionOf(catalogo, filtrar.hoja, filtrar.seccion)?.prestaciones.map((p) => p.codigo) ?? []
	}
	filtros.columnas = [...filtrar.columnas].sort()

	const spec = {
		fuente: datos.fuente,
		periodo: { desde: filtrar.desde, hasta: filtrar.hasta },
		filtros,
		agrupar: [...resumir.agrupar],
		metrica: metricFor(resumir, configured),
	}
	const pares = chosenPeers(resumir.pares)
	if (resumir.nacional || Object.keys(pares).length > 0) {
		spec.comparar = { nacional: resumir.nacional }
		if (Object.keys(pares).length > 0) {
			spec.comparar.pares = pares
		}
	}
	return spec
}

/** Why a pregunta does not reopen in the four steps (stepsFrom). */
export const UNSHOWABLE = 'Esta pregunta pide algo que Consultar no puede mostrar.'

/**
 * Whether two consultas ask the same, whatever order their keys came in.
 *
 * @param one
 * @param other
 */
export function sameConsulta(one, other) {
	const ordered = (key, value) => (value && typeof value === 'object' && !Array.isArray(value)
		? Object.fromEntries(Object.entries(value).sort(([a], [b]) => (a < b ? -1 : 1)))
		: value)
	return JSON.stringify(one, ordered) === JSON.stringify(other, ordered)
}

/**
 * The four steps a pregunta's consulta was built from, with its chart type:
 * the inverse of specFrom(). A consulta specFrom() would not ask exactly, such
 * as one made through the API, has a part no control shows, so it is null
 * rather than reopened half-shown, as is one comparing with pares no trait's
 * control offers without the register: like the establishment where it is
 * not configured, or a comuna by name. A sección with no name comes back as
 * '', which specFrom() sends as its códigos.
 *
 * @param consulta
 * @param tipo
 * @param configured
 */
export function stepsFrom(consulta, tipo, configured) {
	const { hoja = null, seccion = '', codigos = [], columnas = [], dimensiones = {} } = consulta.filtros ?? {}
	const { desde = null, hasta = null } = consulta.periodo ?? {}
	const { nacional = false, pares = {} } = consulta.comparar ?? {}
	const state = {
		datos: { fuente: consulta.fuente },
		filtrar: { desde, hasta, hoja, seccion, codigos: [...codigos], columnas: [...columnas], dimensiones: Object.fromEntries(Object.entries(dimensiones).map(([dimension, values]) => [dimension, [...values]])) },
		resumir: { agrupar: [...(consulta.agrupar ?? [])], metrica: consulta.metrica ?? 'suma', nacional, pares: { ...pares } },
		visualizar: { tipo },
	}
	const offered = Object.entries(state.resumir.pares).every(([trait, value]) => (value === true ? configured : trait !== 'comuna'))
	return offered && sameConsulta(specFrom(state, { configured, catalogo: null }), consulta) ? state : null
}

/**
 * A hoja of the catálogo, or null.
 *
 * @param catalogo
 * @param hoja
 */
export function hojaOf(catalogo, hoja) {
	return catalogo?.hojas?.find((h) => h.hoja === hoja) ?? null
}

/**
 * A sección of a hoja, or null.
 *
 * @param catalogo
 * @param hoja
 * @param seccion
 */
export function seccionOf(catalogo, hoja, seccion) {
	return hojaOf(catalogo, hoja)?.secciones.find((s) => s.seccion === seccion) ?? null
}

/**
 * One grupo value as a person reads it, from the answer's etiquetas: a month
 * by name, a código by its prestación, a column by its header, a trait the
 * register lacks as «sin dato».
 *
 * @param dimension
 * @param value
 * @param etiquetas
 */
export function groupLabel(dimension, value, etiquetas) {
	if (value === null) {
		return 'sin dato'
	}
	switch (dimension) {
		case 'mes':
			return monthName(value)
		case 'codigo': {
			const label = etiquetas?.codigos.find((c) => c.codigo === value)
			return label ? `${label.prestacion} (${value})` : String(value)
		}
		case 'columna': {
			const label = etiquetas?.codigos.map((c) => c.columnas[value]).find(Boolean)
			return label ? `${label} (${value})` : String(value)
		}
		default:
			return String(value)
	}
}

/** The fuentes this install holds (ApiController::fuentes). */
export function loadSources() {
	return ocsGet('fuentes')
}

/**
 * One fuente with its catálogo; for REM, `anio`'s (ApiController::fuente).
 *
 * @param id
 * @param anio
 */
export function loadSource(id, anio = null) {
	return ocsGet(`fuentes/${id}`, anio === null ? {} : { anio })
}

/**
 * Asks one consulta (ApiController::consultas). The body never names an
 * establishment: the local series is this install's, from app config
 * (suite ADR-0009) — there is no «ours» to choose in the page.
 *
 * @param spec
 */
export function consult(spec) {
	return ocsPost('consultas', { consulta: spec })
}
