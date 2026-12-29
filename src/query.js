/** The sentences that say where a figure comes from, or why a file was refused. */
import { monthName } from './aps/dates.js'

/**
 * An Archivo de la unidad's refused read (GET fuentes' archivo), with when it was refused.
 *
 * @param archivo
 */
export function refusalText(archivo) {
	return `Lectura del ${new Date(archivo.rechazado_el * 1000).toLocaleString('es-CL')} rechazada: ${archivo.rechazo}`
}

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
