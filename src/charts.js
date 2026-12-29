/** A figure as text, and a meta's years as the series MetricChart draws (#91). Everything here is pure. */

/**
 * A figure as es-CL writes it, with at most one decimal (a promedio).
 *
 * @param value
 */
export function formatValue(value) {
	return Number(value).toLocaleString('es-CL', { maximumFractionDigits: 1 })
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
