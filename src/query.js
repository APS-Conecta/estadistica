/** The sentence that says where a figure comes from. */
import { monthName } from './aps/dates.js'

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
