// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** The form's own total rows in words, from the filas of GET rem/seccion. */
import { normalText } from '../../form-text.js'
import { capitalized } from '../../status.js'

/** Of more rows than these one after the other, the first and the last are named. */
const NAMED_ONE_BY_ONE = 3

/**
 * Whether DEIS's file does not let the app work a total out, in some column or in all.
 *
 * @param {object} fila
 */
export const isUnread = (fila) => fila.total && (fila.ilegibles.length > 0 || !fila.celdas.length)

/** @param {object} row a fila, or one of a total's suma */
function nameOf({ fila, niveles }) {
	return niveles.length ? `«${niveles.map(normalText).join(' › ')}»` : `la fila ${fila}`
}

/**
 * @param {object[]} suma
 * @param {number[]} order the rows of the total's table that are neither headings nor closed, by their number in the form
 * @param {string} hoja the total's
 * @param {string} seccion the total's
 */
function rowsInWords(suma, order, hoja, seccion) {
	const places = []
	for (const row of suma) {
		const isHere = row.hoja === hoja && row.seccion === seccion
		const place = isHere ? '' : ` (hoja ${row.hoja}, sección ${/^\d+$/.test(row.seccion) ? 'de la fila ' : ''}${row.seccion})`
		if (places.at(-1)?.place !== place) {
			places.push({ place, runs: [] })
		}
		const { runs } = places.at(-1)
		const at = isHere ? order.indexOf(row.fila) : -1
		if (at > 0 && runs.at(-1)?.end === at - 1) {
			runs.at(-1).names.push(nameOf(row))
			runs.at(-1).end = at
		} else {
			runs.push({ names: [nameOf(row)], end: at })
		}
	}
	return places.map(({ place, runs }) => {
		const names = runs.flatMap(({ names }) => names.length > NAMED_ONE_BY_ONE ? [`de ${names[0]} a ${names.at(-1)}`] : names)
		return new Intl.ListFormat('es').format(names) + place
	}).join('; ')
}

/**
 * What a total adds and takes away, when that is not every row of its table; '' otherwise.
 *
 * @param {object} fila
 * @param {object[]} filas its table's
 * @param {string} hoja
 * @param {string} seccion
 */
export function sumInWords(fila, filas, hoja, seccion) {
	if (!fila.suma.length) {
		return ''
	}
	const order = filas.filter(({ encabezado, cerrada }) => !encabezado && !cerrada).map((row) => row.fila)
	const [added, taken] = [false, true].map((resta) => rowsInWords(fila.suma.filter((row) => row.resta === resta), order, hoja, seccion))
	const parts = [added && `suma solo estas filas: ${added}`, taken && `resta ${taken}`]
	return `${capitalized(nameOf(fila))} ${parts.filter(Boolean).join('; y ')}.`
}
