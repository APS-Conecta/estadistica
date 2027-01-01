/**
 * A meta's status, from the fields GET resumen serves
 * (#83): pure, so every view reads a meta the same way. A status is one word and one icon, never
 * colour alone; its kind picks Nextcloud's status pair.
 */
import { formatValue } from './charts.js'
import { mdiAlertCircleOutline, mdiCheck, mdiClockOutline, mdiClose, mdiDatabaseOutline, mdiFileOutline, mdiMinusCircleOutline } from './icons.js'

/** One icon per kind of status. */
export const ICONS = {
	success: mdiCheck,
	error: mdiClose,
	warning: mdiAlertCircleOutline,
	pending: mdiMinusCircleOutline,
}

/** Each estado GET planillas answers: its word, its icon and what «Planillas REM»'s panel says of it. */
export const PLANILLA_STATES = {
	leida: { label: 'Leída', icon: mdiCheck, about: 'Sus cifras ya se usan.' },
	rechazada: { label: 'Rechazada', icon: mdiAlertCircleOutline, about: 'Sus cifras no se usan hasta corregirla.' },
	en_llenado: { label: 'En llenado', icon: mdiFileOutline, about: 'El formulario está en blanco, o se guardó y todavía no se lee.' },
	falta: { label: 'Falta', icon: mdiClockOutline, about: 'Todavía no hay planilla de este mes.' },
	deis: { label: 'DEIS', icon: mdiDatabaseOutline, about: 'No hay planilla propia: se usan las cifras publicadas por el DEIS.' },
}

/**
 * The target the meter and the gap show (CONTEXT.md, cumple): its meta comprometida when typed, else the meta nacional.
 *
 * @param meta
 */
export const targetOf = (meta) => meta.meta_comprometida ?? meta.meta_nacional

/**
 * «meta comprometida» or «meta nacional».
 *
 * @param meta
 */
export const targetNameOf = (meta) => meta.meta_comprometida === null ? 'meta nacional' : 'meta comprometida'

const SIN_INFORMAR = { kind: 'pending', label: 'Sin informar' }

/**
 * A meta's status. The engine's estado wins, as it says why there is no
 * percentage; a meta with neither is sin informar, never a figure. Else
 * the engine's cumple decides. A manual
 * meta's porcentaje is its cumplimiento informado.
 *
 * @param {object} meta one of GET resumen's metas
 * @return {{kind: string, label: string}}
 */
export function statusOf(meta) {
	if (meta.estado) {
		return { kind: 'warning', label: 'Falta el denominador oficial' }
	}
	if (meta.porcentaje === null) {
		return SIN_INFORMAR
	}
	return meta.cumple
		? { kind: 'success', label: 'Cumple' }
		: { kind: 'error', label: 'No cumple' }
}

/**
 * The current year's last month with a numerador counted, for a meta with no percentage; null with none.
 *
 * @param meta one of GET resumen's metas
 */
export const countedOf = (meta) => meta.historico.at(-1)?.meses.filter((mes) => mes.numerador !== null).at(-1) ?? null

/**
 * The people a meta still misses to reach its target, a whole number rounded
 * up; 0 for a meta that cumple, null with no people to count (a meta with no
 * percentage, or a manual one).
 *
 * @param meta one of GET resumen's metas
 */
export function missingOf(meta) {
	if (meta.porcentaje === null || meta.denominador === null) {
		return null
	}
	if (meta.cumple) {
		return 0
	}
	// In hundredths of a point, so a whole answer is not rounded up by the binary fraction.
	return Math.ceil(Math.round(Math.round(targetOf(meta) * 100) * meta.denominador - meta.numerador * 10000) / 10000)
}

/**
 * «1.806 de 3.187»; a meta with no percentage shows the numerador already counted, «—» with none.
 *
 * @param meta one of GET resumen's metas
 */
export function peopleOf(meta) {
	if (meta.porcentaje !== null) {
		return meta.denominador === null ? '—' : `${formatValue(meta.numerador)} de ${formatValue(meta.denominador)}`
	}
	const counted = countedOf(meta)?.numerador ?? null
	return counted === null ? '—' : formatValue(counted)
}

/**
 * missingOf as a table writes it: «Alcanzada» for a meta that cumple, «—» with no people to count.
 *
 * @param meta one of GET resumen's metas
 */
export function shortfallOf(meta) {
	if (meta.cumple) {
		return 'Alcanzada'
	}
	const missing = missingOf(meta)
	return missing === null ? '—' : formatValue(missing)
}

/**
 * `text` with its first letter in capitals; `text` is not empty.
 *
 * @param {string} text
 */
export const capitalized = (text) => `${text[0].toUpperCase()}${text.slice(1)}`

/**
 * «Centro de Salud Familiar Uno. Enero de 2027.»: the texts there are, a sentence each.
 *
 * @param {Array<?string>} texts
 */
export const inSentences = (texts) => texts.filter(Boolean).map((text) => text.replace(/\.?$/, '.')).join(' ')

/**
 * The establishment's name or, where the DEIS register has none, its type and its code; '' while it is not configured.
 *
 * @param {object} establishment the initial state's
 * @param establishment.configured
 * @param establishment.name
 * @param establishment.type
 * @param establishment.deisCode
 */
export const establishmentName = ({ configured, name, type, deisCode }) => name ?? (configured ? `${type || 'Establecimiento'} ${deisCode}` : '')

/**
 * «I. Recuperación del Desarrollo Psicomotor».
 *
 * @param meta one of GET resumen's metas
 */
export const nameOf = (meta) => `${meta.codigo}. ${meta.nombre}`

/**
 * targetNameOf as a chart's legend starts it.
 *
 * @param meta one of GET resumen's metas
 */
export const targetTitleOf = (meta) => capitalized(targetNameOf(meta))

/**
 * What a meta's meter measures, for a screen reader.
 *
 * @param meta one of GET resumen's metas
 * @param {number} anio the metas year
 */
export const meterLabelOf = (meta, anio) => `Meta ${meta.codigo} ${anio} frente a su ${targetNameOf(meta)}`

/**
 * What a meta's chart shows, for a screen reader.
 *
 * @param meta one of GET resumen's metas
 */
export const chartLabelOf = (meta) => `Meta ${meta.codigo} por mes y año; sus valores están en «Por mes».`

/**
 * How far a judged meta is from its target, in people where it counts people.
 *
 * @param meta one of GET resumen's metas
 */
export function gapOf(meta) {
	const goal = `la ${targetNameOf(meta)} (${formatValue(targetOf(meta))} %)`
	if (meta.cumple) {
		return `Alcanzada: llega a ${goal}.`
	}
	const missing = missingOf(meta)
	return missing === null
		? `Bajo ${goal}.`
		: `${missing === 1 ? 'Falta 1 persona' : `Faltan ${formatValue(missing)} personas`} para llegar a ${goal}.`
}

/**
 * The people a meta with no percentage has already counted; '' with none.
 *
 * @param meta one of GET resumen's metas
 */
export function countedTextOf(meta) {
	const counted = countedOf(meta)
	if (!counted) {
		return ''
	}
	return counted.numerador === 1 ? '1 persona ya contada.' : `${formatValue(counted.numerador)} personas ya contadas.`
}

/**
 * Which figure a meta waits for: the one an admin types, the one the engine's
 * estado names, else the denominador of the month countedOf shows (missing, or
 * 0), else, with no month counted, what the current year never had.
 *
 * @param meta one of GET resumen's metas
 */
export function lackingOf(meta) {
	if (meta.manual) {
		return 'Falta el cumplimiento que informa quien administra Estadística.'
	}
	if (meta.estado) {
		return `${capitalized(meta.estado)}.`
	}
	const counted = countedOf(meta)
	if (counted) {
		return counted.denominador === null ? 'Falta el denominador.' : 'El denominador es 0.'
	}
	return meta.historico.at(-1)?.meses.some((mes) => mes.denominador !== null)
		? 'Falta el numerador.'
		: 'Faltan el numerador y el denominador.'
}
