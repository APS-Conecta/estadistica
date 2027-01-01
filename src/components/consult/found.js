// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** A fila of POST rem/buscar in words, and where the page opens it. */
import { normalText } from '../../form-text.js'

/**
 * A row's own text and the headings above it; one that says only «Total»
 * takes them as its own.
 *
 * @param {{niveles: string[], fila: number}} fila
 */
export function rowNameOf({ niveles, fila }) {
	const path = niveles.map(normalText)
	const own = path.pop() ?? `Fila ${fila}`
	return /^total$/i.test(own) ? { above: '', own: [...path, own].join(': ') } : { above: path.join(': '), own }
}

/**
 * The same in one line.
 *
 * @param {object} fila
 */
export function nameOf(fila) {
	const { above, own } = rowNameOf(fila)
	return above ? `${above}: ${own}` : own
}

/**
 * @param {object} fila
 * @param fila.letra
 * @param fila.titulo
 */
export function seccionOf({ letra, titulo }) {
	return letra ? `Sección ${letra}: ${normalText(titulo)}` : normalText(titulo)
}

/**
 * @param {object} fila
 * @param fila.cifra
 */
export function figure({ cifra }) {
	return cifra.toLocaleString('es-CL', { maximumFractionDigits: 6 })
}

/** @param {{codigo: ?string, fila: number}} fila */
const key = ({ codigo, fila }) => codigo ?? String(fila)

/**
 * The address of a row: at its newest figure or, when only an earlier form had
 * it, at the last date of that year; then the year of the form that names it,
 * when the date is of another. With no date, that year alone.
 *
 * @param {object} fila
 */
export function placeOf(fila) {
	const { anio, serie, hoja, seccion, hasta, fechas, mes } = fila
	const date = hasta ? fechas.findLast((one) => one.startsWith(hasta)) ?? mes : mes
	const when = date && !date.startsWith(anio) ? [date, String(anio)] : [date ?? String(anio)]
	return [serie, hoja, seccion, 'fila', key(fila), ...when]
}

/**
 * Whether an address, at whatever date, opens the row.
 *
 * @param {object} fila
 * @param {string[]} place
 */
export function isAt(fila, place) {
	return placeOf(fila).slice(0, 5).join('/') === place.slice(0, 5).join('/')
}
