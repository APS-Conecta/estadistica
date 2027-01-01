/** The sentences that say when a figure is of and where it comes from. */
import { monthName, MONTHS } from './aps/dates.js'

/**
 * Where a month's figures come from, as GET resumen says it (docs/adr/0010):
 * the planilla with the day its file was saved (AAAA-MM-DD), or DEIS with
 * its fecha de corte: the establishment's own last month with a figure
 * (AAAA-MM).
 *
 * @param origen
 * @param fechaCorte
 */
export function originText(origen, fechaCorte) {
	const [year, month, day] = String(fechaCorte).split('-')
	return day === undefined
		? `${origen}, con cifras hasta ${monthName(fechaCorte)}`
		: `${origen}, guardada el ${Number(day)} de ${monthName(`${year}-${month}`)}`
}

/** The day Serie P is counted on, by month: DEIS's two cuts. */
const CUT_DAYS = { '06': 30, 12: 31 }

/**
 * A date of the REM in words: a month, or in Serie P the day of its cut.
 *
 * @param {string} serie
 * @param {string} mes as YYYY-MM
 */
export function dateName(serie, mes) {
	const day = serie === 'P' && CUT_DAYS[mes.slice(5)]
	return day ? `${day} de ${monthName(mes)}` : monthName(mes)
}

/**
 * The same date of any year: «30 de junio», «marzo».
 *
 * @param {string} serie
 * @param {string} month as MM
 */
export function cutName(serie, month) {
	const day = serie === 'P' && CUT_DAYS[month]
	const name = MONTHS[Number(month) - 1]
	return day ? `${day} de ${name}` : name
}
