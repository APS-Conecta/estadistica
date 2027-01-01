// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** A figure of «Consultar el REM» as the page writes it, and what it says where there is none. */
import { sumTitle } from './since.js'
import { stopInWords } from './stops.js'

/** @param {?number} value null when nobody filled the cell */
export const figure = (value) => value === null ? '–' : value.toLocaleString('es-CL', { maximumFractionDigits: 6 })

/** @param {?number} value from the first year to the last; null when there is no change to tell */
export const change = (value) => value === null ? '' : value.toLocaleString('es-CL', { maximumFractionDigits: 6, signDisplay: 'exceptZero' }).replace('-', '−')

/** With more columns of figures than these, a table is printed on a page on its side. */
export const COLUMNS_ON_A_PAGE = 5

/** What a table writes in a cell with no figure, by its estado; nothing in the others. */
export const WITHOUT_FIGURE = { sin_informar: '–', no_se_suma: '–', ilegible: '‡' }

/**
 * A cell of a table: its figure, its text and, where that date does not compare or its sum has something to say, why.
 *
 * @param {object} columna one of the columnas of GET rem/fila, or that with its sums (sinceJanuary)
 * @param {number} i the place of a date up to the year of its form
 */
export function cellOf({ cifras, estados, antes, missing = [], no_suman: reasons = [] }, i) {
	const { [i]: value = null } = cifras
	const { [i]: estado = 'sin_informar' } = estados
	return {
		value,
		estado,
		missing: missing[i] ?? [],
		text: estado === 'cifra' ? figure(value) : WITHOUT_FIGURE[estado],
		why: estado === 'no_comparable' && antes ? stopInWords(antes, 'antes') : sumTitle({ estado, missing: missing[i] ?? [], reason: reasons[i] }),
	}
}

/** What a cell with no figure is, by its estado in GET rem/fila. */
const STATES = {
	sin_informar: 'sin informar',
	no_se_suma: 'no se suma',
	no_comparable: 'no comparable',
	ilegible: 'el archivo del DEIS no permite saberlo',
	sin_celda: 'sin casilla en el formulario',
}

/**
 * A cell in words, for who reads it with no column or bar beside it.
 *
 * @param {{value: ?number, estado: string}} cell
 */
export const inWords = ({ value, estado }) => STATES[estado] ?? figure(value)
