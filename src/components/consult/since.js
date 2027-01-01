// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** «Desde enero»: what the months of a year add up to a date, and why some are not added (docs/adr/0016). */
import { monthName } from '../../aps/dates.js'

/** What a form newer than the reviewed list has for the first time, in no_suman and no_suma. */
const NEW_ROW = 'nueva'

/** Why the months of a cell are not added, by its motivo in no_suman and no_suma. */
const REASONS = {
	personas: 'cuenta personas, y una misma persona puede estar en varios meses',
	lugares: 'cuenta establecimientos u organizaciones, y uno mismo puede estar en varios meses',
	existencias: 'es lo que hay en una fecha, no lo que se hizo en el mes',
	capacidad: 'es la capacidad disponible, no lo que se hizo en el mes',
	no_consta: 'el manual del REM no dice que se puedan sumar',
	sin_revisar: 'la fila o la columna no es la misma en los formularios revisados para sumar meses',
	[NEW_ROW]: 'la fila es nueva en el formulario de ese año, y falta revisar si se pueden sumar',
}

/** @param {string} motivo */
const reasonInWords = (motivo) => `Sus meses no se suman: ${REASONS[motivo]}.`

/** What the «Nueva» beside a row's name says. */
export const NEW_ROW_TITLE = 'Nueva en el formulario de ese año, o con otro texto. Sus cifras van mes a mes: falta revisar si se pueden sumar.'

/** What the «–» of a sum that is not made means, under a table with one. */
export const NOT_ADDED_HINT = 'También va un guion donde los meses no se suman: al poner el puntero encima, dice por qué.'

/** @param {?string[]} reasons the no_suman of a fila, or the no_suma of its columnas */
export const isNew = (reasons) => reasons.includes(NEW_ROW)

/**
 * Whether the months of some cell may be added.
 *
 * @param {object} answer GET rem/seccion or GET rem/fila
 * @param answer.tablas
 * @param answer.columnas
 */
export function canAdd({ tablas, columnas }) {
	return tablas
		? tablas.some(({ filas }) => filas.some((fila) => fila.no_suman.includes(null)))
		: columnas.some((one) => one.no_suma === null)
}

/**
 * The months of a year up to one.
 *
 * @param {string} mes as YYYY-MM
 */
const monthsTo = (mes) => Array.from({ length: Number(mes.slice(5)) }, (_, i) => `${mes.slice(0, 5)}${String(i + 1).padStart(2, '0')}`)

/**
 * A month in words or, with isSince, January to it: «enero a octubre de 2026».
 *
 * @param {string} mes as YYYY-MM
 * @param {boolean} isSince
 */
export const periodName = (mes, isSince) => `${isSince && !mes.endsWith('-01') ? 'enero a ' : ''}${monthName(mes)}`

/**
 * The months that left sums without their figure, in words; '' for none.
 *
 * @param {string[]} months each as YYYY-MM
 */
export function missingInWords(months) {
	return months.length
		? `Meses sin cifra, que no suman nada: ${new Intl.ListFormat('es').format(months.map(monthName))}.`
		: ''
}

/**
 * One cell from January to each of its dates, as GET rem/comparacion adds them: its figures, what each is, and the months with none.
 *
 * @param {{cifras: Array<?number>, estados: string[], no_suman: Array<?string>}} cell one value per date
 * @param {string[]} fechas its dates
 */
export function sinceJanuary({ cifras, estados, no_suman: reasons }, fechas) {
	const sums = fechas.map((fecha, i) => {
		if (reasons[i] !== null && ['cifra', 'sin_informar'].includes(estados[i])) {
			return { cifra: null, estado: 'no_se_suma', missing: [] }
		}
		const months = monthsTo(fecha).map((mes) => ({ mes, cifra: cifras[fechas.indexOf(mes)] ?? null }))
		const figures = months.filter(({ cifra }) => cifra !== null)
		return figures.length
			? {
					cifra: Number(figures.reduce((sum, one) => sum + one.cifra, 0).toFixed(6)),
					estado: 'cifra',
					missing: months.filter(({ cifra }) => cifra === null).map(({ mes }) => mes),
				}
			: { cifra: null, estado: estados[i], missing: [] }
	})
	return { cifras: sums.map(({ cifra }) => cifra), estados: sums.map(({ estado }) => estado), missing: sums.map(({ missing }) => missing) }
}

/**
 * What the title of a cell says of its sum: why there is none, or the months it does not have.
 *
 * @param {{estado: string, missing: string[], reason: ?string}} cell
 */
export const sumTitle = ({ estado, missing, reason }) => estado === 'no_se_suma' ? reasonInWords(reason) : missingInWords(missing) || undefined

/**
 * The dates of a sum that have a source.
 *
 * @param {object[]} fechas of GET rem/seccion or GET rem/fila
 * @param {string} mes the last month it adds
 */
export function datesSince(fechas, mes) {
	const months = monthsTo(mes)
	return fechas.filter((one) => months.includes(one.mes))
}

/**
 * Where a sum comes from, as GET rem/comparacion says it: every origen of its months, and the last one's fecha_corte.
 *
 * @param {object[]} fechas of GET rem/seccion or GET rem/fila
 * @param {string} mes the last month it adds
 */
export function sourceSince(fechas, mes) {
	const known = datesSince(fechas, mes)
	return { ...known.at(-1), origen: [...new Set(known.map(({ origen }) => origen))].join(' y ') }
}
