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

/** @param {{codigo: ?string, fila: number}} fila */
const key = ({ codigo, fila }) => codigo ?? String(fila)

/** Where the row's first column stops and the row, by its código, does not. */
const COLUMN_ALONE = ['sin_columna', 'columna_repetida']

/**
 * Whether a year alone opens the row: the page reads it in the serie's last year with a date, whose form has to have the same
 * row. A total is found by its columns, so without the first one it may not be.
 *
 * @param {object} fila
 */
function isInLastDatedYear({ anio, codigo, fechas, antes }) {
	const last = fechas.map((mes) => Number(mes.slice(0, 4))).findLast((year) => year <= anio)
	if (!last) {
		return !fechas.length
	}
	return !antes || antes.anio < last || (antes.anio === last && codigo !== null && COLUMN_ALONE.includes(antes.motivo))
}

/**
 * The address of a row: at its newest figure or, when only an earlier form had
 * it, at the last date of that year; then the year of the form that names it,
 * when the date is of another. With no date, that year alone, or twice where
 * only its own form has the row.
 *
 * @param {object} fila
 */
export function placeOf(fila) {
	const { anio, serie, hoja, seccion, hasta, fechas, mes } = fila
	const date = hasta ? fechas.findLast((one) => one.startsWith(hasta)) ?? mes : mes
	const isOfAnother = date ? !date.startsWith(anio) : !isInLastDatedYear(fila)
	return [serie, hoja, seccion, 'fila', key(fila), date ?? String(anio), ...(isOfAnother ? [String(anio)] : [])]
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
