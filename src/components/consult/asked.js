// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later
/** What a question sets of the row it opens, the pide and the pedidas of POST rem/buscar: as an address, and said back. */
import { MONTHS } from '../../aps/dates.js'
import { placeOf } from './found.js'

/** What an address has before what it marks in a row's columns, as the marcar of GET rem/fila. */
export const MARK = 'marcar'

/** What an address has in the place of its date when it compares years. */
export const COMPARE = 'comparar'

/** What an address has last when it asks for the months of the year added from January. */
export const SINCE = 'desde-enero'

const yearOf = (date) => Number(date.slice(0, 4))
const range = (from, to) => Array.from({ length: Math.max(0, to - from + 1) }, (_, i) => from + i)
const list = (words) => new Intl.ListFormat('es').format(words)

/**
 * An age as Setting writes it, with its accents: «15 a 19 años».
 *
 * @param {string} age
 */
export const ageInWords = (age) => age.replace(/\bano(s?)\b/g, 'año$1').replace(/\bdia(s?)\b/g, 'día$1').replace(/\bmas\b/, 'más')

/**
 * Years in words, those that follow one another as «2019 a 2026».
 *
 * @param {number[]} years in their order
 */
function yearsInWords(years) {
	const runs = []
	for (const year of years) {
		const last = runs.at(-1)
		if (last?.at(-1) === year - 1) {
			last.push(year)
		} else {
			runs.push([year])
		}
	}
	return list(runs.flatMap((run) => run.length > 2 ? [`${run[0]} a ${run.at(-1)}`] : run.map(String)))
}

/**
 * Where the years and the month asked are among the serie's dates: the newest with a figure of the row, or else the last one.
 * What the centre has no date of is left out, and is in `missing`.
 *
 * @param {object} fila of POST rem/buscar
 * @param {object} pide
 * @return {{date: ?string, years: number[], missing: string[]}} the date, null for the row's own; the years compared; what there is not, in words
 */
function whenOf({ fechas, cifras, hasta }, { anios, desde, hasta: until, mes, compara }) {
	const all = [...new Set(fechas.map(yearOf))]
	const wanted = desde
		? range(desde, Math.max(desde, all.at(-1) ?? desde))
		: until ? range(Math.min(until, all[0] ?? until), until) : anios
	const isFree = !wanted.length
	// A row only an earlier form had opens at its last year, unless others are asked.
	if (isFree && !compara && (!mes || hasta)) {
		return { date: null, years: [], missing: [] }
	}
	const years = isFree ? all : all.filter((year) => wanted.includes(year))
	const ofYears = fechas.filter((date) => years.includes(yearOf(date)))
	const month = mes ? `-${String(mes).padStart(2, '0')}` : ''
	const ofMonth = ofYears.filter((date) => date.endsWith(month))
	const dates = ofMonth.length ? ofMonth : ofYears
	const date = dates.findLast((one) => (cifras[fechas.indexOf(one)] ?? null) !== null) ?? dates.at(-1) ?? null

	const absent = wanted.filter((year) => !years.includes(year))
	const cut = date?.slice(4)
	const asked = month || (compara ? cut : '')
	const without = isFree ? [] : years.filter((year) => !fechas.includes(`${year}${asked}`) && asked)
	const named = MONTHS[Number(asked?.slice(1)) - 1]
	return {
		date,
		years: compara ? years : [],
		missing: [
			...(absent.length ? [yearsInWords(absent)] : []),
			...(without.length ? [`${named} de ${yearsInWords(without)}`] : []),
			...(isFree && month && !ofMonth.length ? [named] : []),
		],
	}
}

/**
 * The address of a row with what the question set: its date or its years, what to mark in its columns and, where a serie has
 * months, those from January.
 *
 * @param {object} fila of POST rem/buscar, with the pide of its answer
 */
export function placeAsked(fila) {
	const { pide, pedidas, serie, anio } = fila
	const own = placeOf(fila)
	const { date, years } = whenOf(fila, pide)
	const when = !date
		? own.slice(5)
		: years.length
			? [COMPARE, years.join(','), date.slice(5), String(anio)]
			: [date, ...(date.startsWith(anio) ? [] : [String(anio)])]
	const marks = [...pide.edades, pide.sexo, ...pedidas.map((columnas) => columnas.join('.'))].filter(Boolean).join(',').replaceAll(' ', '-')
	return [...own.slice(0, 5), ...when, ...(marks ? [MARK, marks] : []), ...(pide.desde_enero && serie !== 'P' ? [SINCE] : [])]
}

/**
 * What was read in the question, in words; '' when it set nothing.
 *
 * @param {object} pide
 */
export function readInWords({ edades, sexo, anios, desde, hasta, mes, desde_enero: isSince, compara }) {
	const month = MONTHS[mes - 1]
	const isOpen = desde || hasta
	const read = [
		...edades.map(ageInWords),
		sexo,
		month && (isSince ? `enero a ${month}` : month),
		anios.length ? yearsInWords(anios) : '',
		desde && `desde ${desde}`,
		hasta && `hasta ${hasta}`,
		compara && !anios.length && !isOpen && 'todos los años',
		isSince && !month && !anios.length && !compara && 'desde enero',
	].filter(Boolean)
	return read.length ? `Leí en tu pregunta: ${read.join(', ')}.` : ''
}

/**
 * The years and the months asked that the centre has no figure of, in words; '' for none.
 *
 * @param {object} fila of POST rem/buscar, with the pide of its answer
 */
export function absentInWords(fila) {
	const { missing } = whenOf(fila, fila.pide)
	return missing.length ? `El centro no tiene cifras de la Serie ${fila.serie} en ${list(missing)}.` : ''
}
