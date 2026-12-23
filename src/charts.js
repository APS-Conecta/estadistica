/**
 * How a consulta's answer is drawn: the panels, the table beside them, and
 * each panel's series as MetricChart draws them (design, Slice 6; #91).
 *
 * - **One series.** Ours, in the theme's primary (the API answers no other).
 * - **A second dimension is small multiples.** One panel per value of the
 *   second grouping, all on the same scale, so a series reads the same in
 *   each. Past MAX_PANELS the answer is shown as the table only.
 *
 * Everything here is pure.
 */
import { compareText } from './aps/filters.js'
import { dimensionName, groupLabel } from './query.js'

/** The series a consulta answers: our establishment's. */
const SERIES = [
	{ id: 'local', nombre: 'Tu establecimiento' },
]

export const MAX_PANELS = 12

/**
 * A figure as es-CL writes it, with at most one decimal (a promedio).
 *
 * @param value
 */
export function formatValue(value) {
	return Number(value).toLocaleString('es-CL', { maximumFractionDigits: 1 })
}

/**
 * null last, numbers by value, text in Spanish order with numbers inside.
 *
 * @param a
 * @param b
 */
function compare(a, b) {
	if (a === b) {
		return 0
	}
	if (a === null) {
		return 1
	}
	if (b === null) {
		return -1
	}
	if (typeof a === 'number' && typeof b === 'number') {
		return a - b
	}
	return compareText(String(a), String(b))
}

/**
 *
 * @param a
 * @param b
 */
function compareGroups(a, b) {
	const len = a.length
	for (let i = 0; i < len; i++) {
		const c = compare(a[i], b[i])
		if (c !== 0) {
			return c
		}
	}
	return 0
}

/**
 *
 * @param value
 */
function keyOf(value) {
	return value === null ? '\0' : typeof value === 'number' ? `n${value}` : value
}

/**
 *
 * @param grupo
 */
function toKey(grupo) {
	return grupo.map(keyOf).join('\x01')
}

/**
 *
 * @param values
 */
function distinct(values) {
	const seen = new Map()
	for (const value of values) {
		seen.set(keyOf(value), value)
	}
	return [...seen.values()].sort(compare)
}

/**
 * The answer's points by series and grupo, and every grupo any series has, in order.
 *
 * @param answer
 */
function indexOf(answer) {
	const present = SERIES.filter((serie) => answer.series[serie.id] !== null && answer.series[serie.id] !== undefined)
	const points = Object.fromEntries(present.map((serie) => [serie.id, new Map()]))
	const groups = new Map()
	for (const serie of present) {
		const map = points[serie.id]
		for (const point of answer.series[serie.id]) {
			const key = toKey(point.grupo)
			map.set(key, point)
			groups.set(key, point.grupo)
		}
	}
	const entries = [...groups.entries()]
		.map(([key, grupo]) => ({ key, grupo }))
		.sort((a, b) => compareGroups(a.grupo, b.grupo))

	return {
		present,
		points,
		entries,
		at: (serieId, grupo) => points[serieId]?.get(toKey(grupo)) ?? null,
	}
}

/**
 * The answer as panels to draw. Without agrupar there is one bar per series;
 * with one dimension, one panel over it; with two, one panel per value of the
 * second. `max` is the highest value in any panel, so every panel shares it.
 *
 * @param answer
 * @param spec
 */
export function panelsOf(answer, spec) {
	const { present, entries, points, at } = indexOf(answer)
	const groups = entries.map((e) => e.grupo)
	const dims = spec.agrupar

	let max = 0
	for (const serie of present) {
		for (const point of points[serie.id].values()) {
			if (point.valor > max) {
				max = point.valor
			}
		}
	}

	const firsts = dims.length === 0 ? [null] : distinct(groups.map((grupo) => grupo[0]))
	const seconds = dims.length === 2 ? distinct(groups.map((grupo) => grupo[1])) : [undefined]
	if (seconds.length > MAX_PANELS) {
		return { panels: [], max, tooMany: true }
	}

	const panels = seconds.map((second) => {
		const grupoAt = (first) => (dims.length === 0 ? [] : dims.length === 1 ? [first] : [first, second])
		return {
			titulo: dims.length === 2 ? `${dimensionName(dims[1])}: ${groupLabel(dims[1], second, answer.etiquetas)}` : null,
			labels: dims.length === 0 ? ['Todo el periodo'] : firsts.map((first) => groupLabel(dims[0], first, answer.etiquetas)),
			datasets: present.map((serie) => ({
				serie: serie.id,
				nombre: serie.nombre,
				data: firsts.map((first) => at(serie.id, grupoAt(first))?.valor ?? null),
			})),
		}
	})
	return { panels, max, tooMany: false }
}

/**
 * The same answer as the table that always stands under the charts: one row
 * per grupo, one column per series, side by side (a22).
 *
 * @param answer
 * @param spec
 */
export function tableOf(answer, spec) {
	const { present, entries, points } = indexOf(answer)
	return {
		columnas: spec.agrupar.map(dimensionName),
		series: present.map(({ id, nombre }) => ({ id, nombre })),
		filas: entries.map(({ key, grupo }) => ({
			grupo: grupo.length === 0 ? ['Todo el periodo'] : grupo.map((value, i) => groupLabel(spec.agrupar[i], value, answer.etiquetas)),
			celdas: present.map((serie) => points[serie.id].get(key) ?? null),
		})),
	}
}

/**
 * A panel's series as MetricChart's, ours emphasised.
 *
 * @param panel
 */
export function linesOf(panel) {
	return panel.datasets.map((dataset) => ({
		id: dataset.serie,
		name: dataset.nombre,
		emphasis: dataset.serie === 'local',
		points: dataset.data.map((v, i) => ({ i, v })),
	}))
}

/**
 * A meta's comparable years as MetricChart's series, one line each: the newest is the point, the earlier ones are context.
 *
 * @param {object} meta one of GET resumen's metas
 * @param {string} side what each month is worth: its porcentaje, or its numerador where the meta has none
 */
export function seriesOf(meta, side = 'porcentaje') {
	const newest = meta.historico.at(-1)?.anio
	return meta.historico.filter((year) => year.estado === null).map((year) => ({
		id: String(year.anio),
		name: year.anio === newest ? `${year.anio} (más reciente)` : String(year.anio),
		short: String(year.anio),
		emphasis: year.anio === newest,
		points: year.meses.map((mes) => ({
			i: Number(mes.mes.slice(5)) - 1,
			v: mes[side],
			detail: side !== 'porcentaje' || mes.porcentaje === null ? null : `${formatValue(mes.numerador)} de ${formatValue(mes.denominador)}`,
		})),
	}))
}
