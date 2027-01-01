// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** What «Consultar el REM» says under a table or a row: its place in the form, and where the figures of several dates come from (docs/adr/0010). */
import { dateName } from '../../query.js'
import { capitalized } from '../../status.js'
import { runsInWords, seccionInWords } from './totals.js'

/** The two origen of the REM: Sources::ORIGIN_DEIS and Sources::ORIGIN_PLANILLA. */
const DEIS = 'datos públicos DEIS'
export const PLANILLA = 'planilla del establecimiento'

/**
 * @param seccion.anio
 * @param seccion.serie
 * @param seccion.hoja
 * @param {object} seccion GET rem/seccion
 * @param seccion.seccion
 * @param {?object} fila GET rem/fila of one of its rows
 */
export function placeInWords({ anio, serie, hoja, seccion }, fila) {
	return [
		`Formulario de ${anio}: Serie ${serie}`,
		`hoja ${hoja}`,
		seccionInWords(seccion),
		...(fila ? [`fila ${fila.fila}`] : []),
		...(fila?.codigo ? [`código ${fila.codigo}`] : []),
	].join(', ') + '.'
}

/**
 * Where the figures of several dates come from, and which are of each; with no names where every one is DEIS's.
 *
 * @param {{name: string, origen: ?string}[]} dates
 */
export function originsInWords(dates) {
	return [...new Set(dates.map(({ origen }) => origen).filter(Boolean))].map((origen) => {
		const names = dates.filter((one) => one.origen === origen).map(({ name }) => name)
		return `${capitalized(origen)}${origen === DEIS && names.length === dates.length ? '' : ` en ${new Intl.ListFormat('es').format(names)}`}.`
	}).join(' ')
}

/**
 * Where the other dates of a row come from; '' when every one of the row is DEIS's.
 *
 * @param {{mes: string, origen: ?string}[]} fechas of GET rem/fila
 * @param {string[]} told the ones whose source is said already
 * @param {string} serie
 */
export function othersInWords(fechas, told, serie) {
	if (!fechas.some(({ origen }) => origen === PLANILLA)) {
		return ''
	}
	const others = fechas.map(({ mes, origen }, at) => ({ mes, origen, at, name: dateName(serie, mes) })).filter(({ mes }) => !told.includes(mes))
	const own = others.filter(({ origen }) => origen === PLANILLA)
	return [
		own.length && `Otras fechas con ${PLANILLA}: ${runsInWords(own)}.`,
		others.some(({ origen }) => origen === DEIS) && `Las demás${own.length ? '' : ' fechas'}, ${DEIS}.`,
	].filter(Boolean).join(' ')
}
