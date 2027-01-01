// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** A figure of «Consultar el REM» as the page writes it, and what it says where there is none. */

/** @param {?number} value null when nobody filled the cell */
export const figure = (value) => value === null ? '–' : value.toLocaleString('es-CL', { maximumFractionDigits: 6 })

/** What a cell with no figure is, by its estado in GET rem/fila. */
const STATES = {
	sin_informar: 'sin informar',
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
