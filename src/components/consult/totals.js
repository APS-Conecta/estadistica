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

/** @param {string[]} niveles */
const quoted = (niveles) => `«${niveles.map(normalText).join(' › ')}»`

/** @param {string} seccion as GET rem/hojas names it: its letra, or the row where it starts */
export const seccionInWords = (seccion) => `sección ${/^\d+$/.test(seccion) ? 'de la fila ' : ''}${seccion}`

/** @param {number} anio the newest year compared, whose form is the one in use */
export const formulaInWords = (anio) => `Lo que suma cada total es del formulario de ${anio}; cada año usa la fórmula de su propio formulario.`

/** @param {object} row a fila, or one of a total's suma */
const nameOf = ({ fila, niveles }) => niveles.length ? quoted(niveles) : `la fila ${fila}`

/**
 * Names one after the other; a run of many, by its first and its last.
 *
 * @param {{name: string, at: number}[]} items each with its place in the form, -1 for one that follows none
 */
export function runsInWords(items) {
	const runs = []
	for (const { name, at } of items) {
		if (at > 0 && runs.at(-1)?.end === at - 1) {
			runs.at(-1).names.push(name)
			runs.at(-1).end = at
		} else {
			runs.push({ names: [name], end: at })
		}
	}
	return new Intl.ListFormat('es').format(runs.flatMap(({ names }) => names.length > NAMED_ONE_BY_ONE ? [`de ${names[0]} a ${names.at(-1)}`] : names))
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
		const place = isHere ? '' : ` (hoja ${row.hoja}, ${seccionInWords(row.seccion)})`
		if (places.at(-1)?.place !== place) {
			places.push({ place, items: [] })
		}
		places.at(-1).items.push({ name: nameOf(row), at: isHere ? order.indexOf(row.fila) : row.fila })
	}
	return places.map(({ place, items }) => runsInWords(items) + place).join('; ')
}

/**
 * What a total adds and takes away; without isNamed, '' when that is every row of its table in every column.
 *
 * @param {object} fila
 * @param {{columnas: object[], filas: object[]}} tabla its table
 * @param {string} hoja
 * @param {string} seccion
 * @param {boolean} isNamed whether to name the rows of its table too, where it adds every one
 */
export function sumInWords(fila, { columnas, filas }, hoja, seccion, isNamed = false) {
	if (!fila.suma.length && !isNamed) {
		return ''
	}
	const name = capitalized(nameOf(fila))
	const rows = filas.filter(({ codigo }) => codigo !== null).map((row) => ({
		...row,
		celdas: row.celdas.filter((columna) => fila.celdas.includes(columna)),
		counted: fila.suma.filter((one) => one.hoja === hoja && one.seccion === seccion && one.fila === row.fila),
	}))
	const fewer = columnas
		.map(({ columna, niveles }, at) => ({ columna, at, name: niveles.length ? quoted(niveles) : 'sin título' }))
		.filter(({ columna }) => rows.some(({ celdas, counted }) => counted.length && celdas.includes(columna) && !counted.some((one) => one.columnas.includes(columna))))
	const inFewer = `en ${fewer.length > 1 ? 'las columnas' : 'la columna'} ${runsInWords(fewer)}`
	const isWhole = !fila.suma.length || (rows.every(({ celdas, counted }) => counted.length || !celdas.length)
		&& fila.suma.every((one) => !one.resta && rows.some(({ counted }) => counted.includes(one))))
	const order = filas.filter(({ encabezado, cerrada }) => !encabezado && !cerrada).map((row) => row.fila)
	if (isWhole) {
		const own = rows.filter(({ celdas }) => celdas.length).map((row) => ({ ...row, hoja, seccion }))
		return isNamed
			? `${name} suma las filas de su tabla: ${rowsInWords(own, order, hoja, seccion)}${fewer.length ? `; y menos ${inFewer}` : ''}.`
			: `${name} suma menos filas ${inFewer}.`
	}
	const [added, taken] = [false, true].map((resta) => rowsInWords(fila.suma.filter((row) => row.resta === resta), order, hoja, seccion))
	const parts = [added && `suma solo estas filas: ${added}`, taken && `resta ${taken}`, fewer.length && `menos ${inFewer}`]
	return `${name} ${parts.filter(Boolean).join('; y ')}.`
}

/**
 * What the page of a total's row says of it: that it is one, and the rows it adds where DEIS's file says them.
 *
 * @param {object} fila
 * @param {{columnas: object[], filas: object[]}} tabla its table
 * @param {string} hoja
 * @param {string} seccion
 */
export const totalInWords = (fila, tabla, hoja, seccion) => `Esta fila es un total del formulario y no tiene código.${fila.celdas.length ? ` ${sumInWords(fila, tabla, hoja, seccion, true)}` : ''}`
