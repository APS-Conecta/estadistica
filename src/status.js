/**
 * A meta's status, from the fields GET resumen serves
 * (#83): pure, so every view reads a meta the same way. A status is one word and one icon, never
 * colour alone; its kind picks Nextcloud's status pair.
 */
import { mdiAlertCircleOutline, mdiCheck, mdiClose, mdiMinusCircleOutline } from './icons.js'

/** One icon per kind of status. */
export const ICONS = {
	success: mdiCheck,
	error: mdiClose,
	warning: mdiAlertCircleOutline,
	pending: mdiMinusCircleOutline,
}

/** The Resumen's filters, in the order its tiles show them. */
export const FILTERS = [
	{ id: 'todas', label: 'Todas las metas' },
	{ id: 'cumple', label: 'Cumplen', kind: 'success' },
	{ id: 'no-cumple', label: 'No cumplen', kind: 'error' },
	{ id: 'denominador', label: 'Falta el denominador', kind: 'warning' },
	{ id: 'sin', label: 'Sin informar', kind: 'pending' },
]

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

const SIN_INFORMAR = { kind: 'pending', filter: 'sin', label: 'Sin informar' }

/**
 * A meta's status. The engine's estado wins, as it says why there is no
 * percentage; a meta with neither is sin informar, never a figure. Else
 * the engine's cumple decides. A manual
 * meta's porcentaje is its cumplimiento informado.
 *
 * @param {object} meta one of GET resumen's metas
 * @return {{kind: string, filter: string, label: string}}
 */
export function statusOf(meta) {
	if (meta.estado) {
		return { kind: 'warning', filter: 'denominador', label: 'Falta el denominador oficial' }
	}
	if (meta.porcentaje === null) {
		return SIN_INFORMAR
	}
	return meta.cumple
		? { kind: 'success', filter: 'cumple', label: 'Cumple' }
		: { kind: 'error', filter: 'no-cumple', label: 'No cumple' }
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
 * How many metas each filter keeps, by filter id; a filter that keeps none is absent.
 *
 * @param metas
 */
export function countByFilter(metas) {
	const counts = { todas: metas.length }
	for (const meta of metas) {
		const { filter } = statusOf(meta)
		counts[filter] = (counts[filter] ?? 0) + 1
	}
	return counts
}
