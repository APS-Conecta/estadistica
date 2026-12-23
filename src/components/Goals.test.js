import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Goals from './Goals.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))

const RESUMEN = '/ocs/v2.php/apps/estadistica/api/v1/resumen'

const ok = (data) => Promise.resolve({ data: { ocs: { meta: { status: 'ok' }, data } } })

function refused(status, message) {
	return Promise.reject(Object.assign(new Error(`HTTP ${status}`), {
		response: { status, data: { ocs: { meta: { status: 'failure' }, data: message === undefined ? [] : { message } } } },
	}))
}

const resolucion = {
	numerador: 'Numerador de la resolución.',
	denominador: 'Denominador de la resolución.',
	evaluacion: 'Dos evaluaciones al año',
	regla: 'Regla de la resolución.',
}

const codigo = { codigo: 'P4180300', hoja: 'P4', seccion: 'SECCIÓN B', prestacion: 'Compensados', columnas: { col01: 'Total' }, nota: null }

/** One of GET resumen's metas, its year counted over `anio`. */
function meta(codigoMeta, nombre, fields = {}, anio = 2026) {
	return {
		codigo: codigoMeta,
		nombre,
		indicador: `Indicador ${codigoMeta}`,
		meta_nacional: 50,
		meta_comprometida: null,
		manual: false,
		estado: null,
		mes: `${anio}-11`,
		datos_al: `${anio}-06`,
		numerador: 1806,
		denominador: 3187,
		porcentaje: 56.67,
		cumple: true,
		origen: 'datos públicos DEIS',
		fecha_corte: `${anio}-11`,
		meta_minima: { porcentaje: 62.5, base: anio - 1, motivo: null },
		resolucion,
		historico: [{
			anio,
			estado: null,
			cierre: null,
			meses: [
				{ mes: `${anio}-06`, numerador: 1806, denominador: 3187, porcentaje: 56.67, origen: 'datos públicos DEIS', fecha_corte: `${anio}-11` },
				{ mes: `${anio}-12`, numerador: null, denominador: null, porcentaje: null, origen: null, fecha_corte: null },
			],
			ruta: {
				numerador: { fuente: 'rem-p', nombre: 'REM Serie P', desde: `${anio}-01`, hasta: `${anio}-12`, sumar: [[codigo]], restar: [] },
				denominador: null,
			},
		}],
		...fields,
	}
}

function answer(changes = {}) {
	return {
		anio: 2027,
		nombre: 'Metas Sanitarias 2027',
		referencia: 'Res. Exenta 732.',
		establecimiento: '900001',
		nota: null,
		metas: [
			meta('I', 'Recuperación del Desarrollo Psicomotor', { numerador: 2, denominador: 3, porcentaje: 66.67, cumple: false, meta_nacional: 90 }),
			meta('V', 'Compensación de Diabetes Mellitus 2', { meta_minima: { porcentaje: 62.5, base: 2026, motivo: 'se cierra el 40 % de la brecha' } }),
			meta('VI', 'Compensación de Hipertensión Arterial', { meta_comprometida: 75, numerador: 5910, denominador: 7767, porcentaje: 76.09, cumple: true }),
			meta('VII', 'Enfermedades respiratorias', { meta_nacional: 80, numerador: 4, denominador: 10, porcentaje: 40, cumple: false }),
			meta('II', 'Cobertura de tamizaje', {
				estado: 'falta el denominador oficial de 2026',
				porcentaje: null,
				cumple: null,
				numerador: null,
				denominador: null,
				mes: null,
				historico: [{ anio: 2026, estado: 'falta el denominador oficial de 2026', cierre: null, meses: [{ mes: '2026-06', numerador: 8861, denominador: null, porcentaje: null, origen: 'datos públicos DEIS', fecha_corte: '2026-11' }], ruta: { numerador: null, denominador: null } }],
			}),
			meta('VIII', 'Redes Comunitarias de Bienestar', { manual: true, porcentaje: null, cumple: null, numerador: null, denominador: null, mes: null, datos_al: null, historico: [], meta_minima: { porcentaje: 100, base: null, motivo: null } }),
		],
		...changes,
	}
}

async function shown(response = ok(answer())) {
	axios.get.mockReturnValueOnce(response)
	const wrapper = mount(Goals, { attachTo: document.body, global: { stubs: { teleport: true } } })
	await flushPromises()
	return wrapper
}

const rows = (wrapper) => wrapper.findAll('tbody tr.estadistica-goals__meta')
const cells = (row) => row.findAll('th, td').map((cell) => cell.text().replace(/\s+/g, ' '))
const panel = (wrapper) => wrapper.findComponent({ name: 'NcAppSidebar' })
const showing = (wrapper) => panel(wrapper).find('[role="tabpanel"]:not([aria-hidden="true"])')

async function open(wrapper, name) {
	await rows(wrapper).find((row) => row.text().includes(name)).find('button').trigger('click')
	await vi.dynamicImportSettled()
	await flushPromises()
}

async function tab(wrapper, name) {
	await panel(wrapper).findAll('[role="tab"]').find((one) => one.text() === name).trigger('click')
	await flushPromises()
}

beforeEach(() => axios.get.mockReset())

describe('Goals — one table of the metas (#195)', () => {
	it('reads GET resumen and groups the metas as below, above and waiting', async () => {
		const wrapper = await shown()

		expect(axios.get.mock.calls.map(([url]) => url)).toEqual([RESUMEN])
		expect(wrapper.findAll('.estadistica-goals__group').map((row) => row.text())).toEqual(['Bajo la meta (2)', 'Sobre la meta (2)', 'Esperan un dato (2)'])
		expect(rows(wrapper).map((row) => cells(row)[0].split('.')[0])).toEqual(['I', 'VII', 'V', 'VI', 'II', 'VIII'])
		wrapper.unmount()
	})

	it('gives each meta its result, people, how many are missing, goal and date', async () => {
		const wrapper = await shown()

		const [i, vii, v, vi_, ii, viii] = rows(wrapper).map(cells)
		// 90 % of 3 is 2.7: 0.7 missing is 1 person, rounded up.
		expect(i).toEqual(['I. Recuperación del Desarrollo Psicomotor', '66,7 %', '2 de 3', '1', '90 % nacional', 'junio de 2026'])
		expect(vii.slice(2, 4)).toEqual(['4 de 10', '4'])
		expect(v.slice(1, 4)).toEqual(['56,7 %', '1.806 de 3.187', 'Alcanzada'])
		expect(vi_.slice(3, 5)).toEqual(['Alcanzada', '75 % comprometida'])
		expect(ii.slice(1, 4)).toEqual(['Falta el denominador oficial', '8.861', '—'])
		expect(viii.slice(1)).toEqual(['Sin informar', '—', '—', '50 % nacional', '—'])
		wrapper.unmount()
	})

	it('says the figures are of an earlier year than the metas, and nothing when they are not', async () => {
		const wrapper = await shown()
		expect(wrapper.text()).toContain('Las Metas Sanitarias 2027 se calculan con las cifras de 2026, hasta que se lean planillas de 2027.')
		wrapper.unmount()

		const current = await shown(ok(answer({ anio: 2026 })))
		expect(current.text()).not.toContain('se calculan con las cifras')
		current.unmount()
	})

	it('opens a meta\'s panel on Avance from its name, with Por mes and Cálculo beside it', async () => {
		const wrapper = await shown()

		await open(wrapper, 'Diabetes')
		expect(panel(wrapper).findAll('[role="tab"]').map((one) => one.text())).toEqual(['Avance', 'Por mes', 'Cálculo'])
		expect(showing(wrapper).text().replace(/\s+/g, ' ')).toContain('56,7 % 1.806 de 3.187')
		expect(showing(wrapper).text()).toContain('Alcanzada')

		await tab(wrapper, 'Por mes')
		const months = showing(wrapper).findAll('tbody tr').map(cells)
		expect(months[0]).toEqual(['diciembre de 2026', 'sin informar', '—'])
		expect(months[1]).toEqual(['junio de 2026', '56,7 % (1.806 de 3.187)', 'datos públicos DEIS, con cifras hasta noviembre de 2026'])

		await tab(wrapper, 'Cálculo')
		const text = showing(wrapper).text().replace(/\s+/g, ' ')
		for (const said of ['Numerador de la resolución.', 'Se cuenta en el REM P4.', 'Denominador de la resolución.', 'Es la cifra que escribe el centro.', 'Dos evaluaciones al año', '62,5 % (se cierra el 40 % de la brecha)', 'Regla de la resolución.', 'Res. Exenta 732.']) {
			expect(text).toContain(said)
		}
		expect(text).not.toMatch(/casilla|c[oó]digo|P4180300/i)
		wrapper.unmount()
	})

	it('says so when no metas are loaded, and shows a refusal in Spanish', async () => {
		const none = await shown(refused(404))
		expect(none.text()).toContain('Todavía no hay Metas Sanitarias cargadas.')
		none.unmount()

		const failed = await shown(refused(422, 'La consulta tardó más de 10 s y se canceló.'))
		expect(failed.text()).toContain('La consulta tardó más de 10 s y se canceló.')
		failed.unmount()
	})
})
