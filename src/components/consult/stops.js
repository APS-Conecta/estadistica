// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** Where a row stops comparing with other years, in words: the antes and the despues of GET rem/evolucion, GET rem/comparacion and GET rem/fila. */
import { normalText } from '../../form-text.js'

/** What that year did, by its motivo. */
const REASONS = {
	sin_formulario: ({ anio }) => `la app no tiene el formulario de ${anio}`,
	sin_fila: ({ anio }) => `el formulario de ${anio} no tiene esta fila`,
	otro_texto: ({ anio, niveles }) => `en el formulario de ${anio} la fila dice «${niveles.map(normalText).join(' › ')}»`,
	fila_repetida: ({ anio }) => `el formulario de ${anio} tiene más de una fila que podría ser esta`,
	sin_columna: ({ anio }) => `el formulario de ${anio} no tiene esta columna`,
	columna_repetida: ({ anio }) => `el formulario de ${anio} tiene más de una columna con este título`,
}

/**
 * @param {{anio: number, motivo: string, niveles: string[]}} stop
 * @param {string} side «antes» or «después»
 */
export const stopInWords = (stop, side) => `No se compara con ${stop.anio} ni ${side}: ${REASONS[stop.motivo](stop)}.`

/**
 * The same, by the last year that does compare on that side.
 *
 * @param {{anio: number, motivo: string, niveles: string[]}} stop
 * @param {string} side «desde» for an antes, or «hasta» for a despues
 */
export const limitInWords = (stop, side) => `Se compara ${side} ${stop.anio + (side === 'desde' ? 1 : -1)}: ${REASONS[stop.motivo](stop)}.`

/** What may have happened in a year that does not compare. */
export const WHY_NOT = 'la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario'

/** @param {number} anio the year whose form is the one in use */
export const greyInWords = (anio) => `En gris, un año que no se compara: en él, o en uno entre ese y ${anio}, ${WHY_NOT}.`
