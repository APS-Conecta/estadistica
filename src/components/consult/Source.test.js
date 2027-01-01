// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}`, generateUrl: (url) => `/index.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))

const MONTHS = ['2025-01', '2025-02', '2025-03', '2025-04', '2025-05', '2026-01', '2026-02', '2026-03']
const DEIS = 'datos públicos DEIS'
const PLANILLA = 'planilla del establecimiento'
/** The months of a planilla, each with its day; the person asking opens all but February's. */
const SAVED = { '2026-01': '2026-02-03', '2026-02': '2026-03-04' }

let saved
const source = (mes) => saved[mes] ? { mes, origen: PLANILLA, fecha_corte: saved[mes] } : { mes, origen: DEIS, fecha_corte: `${mes.slice(0, 4)}-05` }
const withLink = (one) => ({ ...one, enlace: one.origen === PLANILLA && one.mes !== '2026-02' ? `/f/${one.mes}` : null })

const row = (fila, niveles, more = {}) => ({ fila, niveles, codigo: null, encabezado: false, cerrada: false, total: false, sin_columna: false, ilegibles: [], suma: [], celdas: [3, 4], no_suman: [null, null], cifras: [[1, 1], [2, 2], [3, 3]], ...more })
const added = (fila, niveles, columnas) => ({ hoja: 'A01', seccion: 'A', fila, niveles, resta: false, columnas })
const FILAS = [
	row(11, ['Uno'], { codigo: '01010101' }),
	row(12, ['Dos'], { codigo: '01010102' }),
	row(13, ['Cerrada'], { cerrada: true, celdas: [], no_suman: [], cifras: [[], [], []] }),
	row(14, ['Otra columna'], { codigo: '01010103', celdas: [5], no_suman: [null], cifras: [[1], [2], [3]] }),
	row(15, ['TOTAL'], { total: true }),
	row(16, ['TOTAL UNO'], { total: true, suma: [added(11, ['Uno'], [3, 4])] }),
	row(17, ['TOTAL DESIGUAL'], { total: true, suma: [added(11, ['Uno'], [3, 4]), added(12, ['Dos'], [3])] }),
	row(18, ['TOTAL SIN FÓRMULA'], { total: true, celdas: [], no_suman: [], cifras: [[], [], []] }),
]

function serve() {
	get.mockImplementation(async (url, { params = {} } = {}) => {
		const own = FILAS.find(({ codigo, fila }) => params.fila === (codigo ?? String(fila)))
		const data = {
			hojas: () => ({ anio: 2026, series: [{ serie: 'A', fechas: MONTHS, hojas: [{ hoja: 'A01', titulo: 'REM-A01. CONTROLES', secciones: [] }] }] }),
			seccion: () => ({
				anio: params.anio,
				serie: 'A',
				hoja: 'A01',
				hoja_titulo: 'REM-A01. CONTROLES',
				seccion: params.seccion,
				letra: 'A',
				titulo: 'CONTROLES',
				con_manual: false,
				fecha: `${params.anio}-03`,
				fechas: MONTHS.filter((mes) => mes.startsWith(params.anio)).map(source).map(withLink),
				tablas: [{ columnas: [3, 4, 5].map((columna) => ({ columna, niveles: [`Columna ${columna}`] })), filas: FILAS }],
			}),
			evolucion: () => ({ fechas: MONTHS, filas: [] }),
			comparacion: () => ({ anio: 2026, columna: 3, anios: [2025, 2026].map((anio) => ({ anio, ...source(`${anio}-02`) })), filas: [] }),
			fila: () => ({
				anio: params.anio,
				serie: 'A',
				hoja: 'A01',
				seccion: 'A',
				...Object.fromEntries(['fila', 'niveles', 'codigo', 'cerrada'].map((key) => [key, own[key]])),
				fechas: MONTHS.map(source),
				columnas: own.cerrada ? [] : [{ columna: 3, niveles: ['Columna 3'], cifras: MONTHS.map(() => 1), estados: MONTHS.map(() => 'cifra'), no_suma: null, no_suman: MONTHS.map(() => null), antes: null, despues: null }],
				totales: own.cerrada ? [] : [3],
				grupos: [],
				otras: [],
				otras_edades: [],
				marcas: { cosas: [], faltan: [], edades: [] },
			}),
		}[url.split('/').at(-1)]()
		return { data: { ocs: { data } } }
	})
}

async function open(...place) {
	const wrapper = mount(Consult, { props: { place: ['A', 'A01', ...place] } })
	await flushPromises()
	return wrapper
}
const foot = (wrapper) => wrapper.find('.estadistica-consult__fuente').text()
const planilla = (wrapper) => wrapper.findAll('a').find((one) => one.text() === 'Planilla')
const SECCION = 'Formulario de 2026: Serie A, hoja A01, sección A'

enableAutoUnmount(afterEach)

describe('where the figures come from', () => {
	beforeEach(() => {
		saved = { ...SAVED }
		serve()
	})

	it('says a table\'s place, its date and its source once, and opens the planilla of that month in another tab', async () => {
		const wrapper = await open('A', '2026-01')
		expect(foot(wrapper)).toBe(`${SECCION}. Enero de 2026. Planilla del establecimiento, guardada el 3 de febrero de 2026.`)
		expect(wrapper.text().match(/planilla del establecimiento/gi)).toHaveLength(1)
		expect([planilla(wrapper).attributes('href'), planilla(wrapper).attributes('target')]).toEqual(['/index.php/f/2026-01', '_blank'])
	})

	it('has no button where the person cannot open the file, nor for a month of DEIS\'s', async () => {
		const unread = await open('A', '2026-02')
		expect(foot(unread)).toContain('Febrero de 2026. Planilla del establecimiento, guardada el 4 de marzo de 2026.')
		expect(planilla(unread)).toBeUndefined()

		const deis = await open('A', '2026-03')
		expect(foot(deis)).toBe(`${SECCION}. Marzo de 2026. Datos públicos DEIS, con cifras hasta mayo de 2026.`)
		expect(planilla(deis)).toBeUndefined()
	})

	it('names a sección with no letter of its own by the row where it starts', async () => {
		expect(foot(await open('12', '2026-03'))).toContain('hoja A01, sección de la fila 12. Marzo')
	})

	it('says the months of a sum that are of a planilla, and offers no file for several', async () => {
		const wrapper = await open('A', '2026-03', 'desde-enero')
		expect(foot(wrapper)).toBe(`${SECCION}. Enero a marzo de 2026. Planilla del establecimiento en enero y febrero. Datos públicos DEIS en marzo.`)
		expect(planilla(wrapper)).toBeUndefined()

		const own = await open('A', '2026-02', 'desde-enero')
		expect(foot(own)).toContain('Enero a febrero de 2026. Planilla del establecimiento en enero y febrero.')
		expect(planilla(own)).toBeUndefined()

		expect(planilla(await open('A', '2026-01', 'desde-enero')), 'January alone is one file').toBeDefined()
		expect(foot(await open('A', '2025-03', 'desde-enero'))).toContain('Enero a marzo de 2025. Datos públicos DEIS, con cifras hasta mayo de 2025.')
	})

	it('says which years compared are of a planilla, and offers no file', async () => {
		const wrapper = await open('A', 'comparar', '2025,2026', '02', '2026')
		expect(foot(wrapper)).toBe(`${SECCION}. Febrero de cada año. Datos públicos DEIS en 2025. Planilla del establecimiento en 2026.`)
		expect(planilla(wrapper)).toBeUndefined()

		saved['2025-02'] = '2025-03-02'
		expect(foot(await open('A', 'comparar', '2025,2026', '02', '2026'))).toContain('Planilla del establecimiento en 2025 y 2026.')
	})

	it('says a row\'s number and código in the form, the source of the date shown, and which of the others are of a planilla', async () => {
		const wrapper = await open('A', 'fila', '01010101', '2026-01')
		expect(foot(wrapper)).toBe(`${SECCION}, fila 11, código 01010101. Enero de 2026. Planilla del establecimiento, guardada el 3 de febrero de 2026. Otras fechas con planilla del establecimiento: febrero de 2026. Las demás, datos públicos DEIS.`)
		expect(planilla(wrapper).attributes('href')).toBe('/index.php/f/2026-01')

		saved = Object.fromEntries(MONTHS.map((mes) => [mes, '2026-04-01']))
		expect(foot(await open('A', 'fila', '01010101', '2026-02'))).toMatch(/Otras fechas con planilla del establecimiento: de enero de 2025 a enero de 2026 y marzo de 2026\.$/)
		saved = { '2026-01': '2026-02-03' }
		expect(foot(await open('A', 'fila', '01010101', '2026-01'))).toMatch(/guardada el 3 de febrero de 2026\. Las demás fechas, datos públicos DEIS\.$/)
		saved = {}
		expect(foot(await open('A', 'fila', '01010101', '2026-01'))).toMatch(/Enero de 2026\. Datos públicos DEIS, con cifras hasta mayo de 2026\.$/)
	})

	it('says it in the page of a row by years, and since January', async () => {
		expect(foot(await open('A', 'fila', '01010101', 'comparar', '2025,2026', '02', '2026'))).toBe(`${SECCION}, fila 11, código 01010101. Febrero de cada año. Datos públicos DEIS en 2025. Planilla del establecimiento en 2026. Otras fechas con planilla del establecimiento: enero de 2026. Las demás, datos públicos DEIS.`)
		expect(foot(await open('A', 'fila', '01010101', '2026-02', 'desde-enero'))).toMatch(/en enero y febrero\. Las demás fechas, datos públicos DEIS\.$/)

		saved = { ...SAVED, '2026-03': '2026-04-02' }
		expect(foot(await open('A', 'fila', '01010101', 'comparar', '2025,2026', '03', '2026', 'desde-enero'))).toBe(`${SECCION}, fila 11, código 01010101. Enero a marzo de cada año. Datos públicos DEIS en 2025. Planilla del establecimiento en 2026. Las demás fechas, datos públicos DEIS.`)
	})

	it('says that a total is one of the form, and names the rows it adds', async () => {
		const total = async (fila, ...place) => (await open('A', 'fila', String(fila), ...(place.length ? place : ['2026-01']))).find('.estadistica-consult__total').text()
		expect(await total(15)).toBe('Esta fila es un total del formulario y no tiene código. «Total» suma las filas de su tabla: «Uno» y «Dos».')
		expect(await total(16)).toBe('Esta fila es un total del formulario y no tiene código. «Total uno» suma solo estas filas: «Uno».')
		expect(await total(17)).toBe('Esta fila es un total del formulario y no tiene código. «Total desigual» suma las filas de su tabla: «Uno» y «Dos»; y menos en la columna «Columna 4».')
		expect(await total(18)).toBe('Esta fila es un total del formulario y no tiene código.')
		expect(await total(15, 'comparar', '2025,2026', '02', '2026')).toContain('«Uno» y «Dos». Lo que suma cada total es del formulario de 2026; cada año usa la fórmula de su propio formulario.')
		expect(foot(await open('A', 'fila', '15', '2026-01'))).toContain('sección A, fila 15. Enero')
	})

	it('says nothing of a total in a row with a código, nor in a closed one', async () => {
		for (const fila of ['01010101', '13']) {
			const wrapper = await open('A', 'fila', fila, '2026-01')
			expect(foot(wrapper)).toContain('sección A, fila 1')
			expect(wrapper.find('.estadistica-consult__total').exists()).toBe(false)
		}
	})
})

describe('what is open, on paper', () => {
	beforeEach(() => {
		saved = {}
		serve()
		vi.stubGlobal('print', vi.fn())
	})
	afterEach(() => vi.unstubAllGlobals())

	const print = (wrapper) => wrapper.findAll('button').find((one) => one.text() === 'Imprimir')
	const onPaper = (wrapper) => wrapper.find('.estadistica-on-paper').text()

	it('prints a sección and a row, at a date and by years, and says over them the centre, the dates and what its controls chose', async () => {
		for (const [place, words] of [
			[['A', '2026-02'], 'Centro Uno. Febrero de 2026.'],
			[['A', '2026-03', 'desde-enero'], 'Centro Uno. Enero a marzo de 2026.'],
			[['A', 'comparar', '2025,2026', '02', '2026'], 'Centro Uno. Febrero de 2025 y 2026. Columna: Columna 3.'],
			[['A', 'fila', '01010101', '2026-02'], 'Centro Uno. Febrero de 2026.'],
			[['A', 'fila', '01010101', 'comparar', '2025,2026', '02', '2026'], 'Centro Uno. Febrero de 2025 y 2026.'],
		]) {
			window.print.mockClear()
			const wrapper = await open(...place)
			await wrapper.setProps({ centreName: 'Centro Uno' })
			expect(onPaper(wrapper)).toBe(words)
			await print(wrapper).trigger('click')
			expect(window.print).toHaveBeenCalledOnce()
		}
	})

	it('has nothing to print where no sección opens', async () => {
		get.mockImplementation(async (url) => {
			if (url.endsWith('/seccion')) {
				throw Object.assign(new Error(), { response: { status: 404, data: { ocs: { data: { message: 'No existe.' } } } } })
			}
			return { data: { ocs: { data: { anio: 2026, series: [{ serie: 'A', fechas: MONTHS, hojas: [{ hoja: 'A01', titulo: 'REM-A01. CONTROLES', secciones: [] }] }] } } } }
		})
		expect(print(await open('Z', '2026-02'))).toBeUndefined()
	})
})

describe('what is open, as an Excel file', () => {
	const TABLE = { anio: 2026, serie: 'A', hoja: 'A01', seccion: 'A' }
	const excel = (wrapper) => wrapper.findAll('button').find((one) => one.text().endsWith('Excel'))
	const asked = () => get.mock.calls.filter(([url]) => url.endsWith('/rem/excel')).map(([, options]) => options)
	let reply

	beforeEach(() => {
		saved = {}
		serve()
		const read = get.getMockImplementation()
		reply = async () => ({ data: new Blob(['xlsx']), headers: { 'content-disposition': 'attachment; filename=REM-A01-A-2026-02.xlsx' } })
		get.mockClear()
		get.mockImplementation((url, options) => url.endsWith('/rem/excel') ? reply() : read(url, options))
		URL.createObjectURL = vi.fn(() => 'blob:file')
		URL.revokeObjectURL = vi.fn()
		vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
	})
	afterEach(() => {
		vi.restoreAllMocks()
		delete URL.createObjectURL
		delete URL.revokeObjectURL
	})

	it('asks for the table or the row on screen with what its controls chose, and no figure', async () => {
		for (const [place, params] of [
			[['A', '2026-02'], { ...TABLE, mes: 2, con_datos: false }],
			[['A', '2026-03', 'desde-enero'], { ...TABLE, mes: 3, desde_enero: true, con_datos: false }],
			[['A', 'comparar', '2025,2026', '02', '2026'], { ...TABLE, mes: 2, comparar: '2025,2026', columnas: '3', con_datos: false }],
			[['A', 'fila', '01010101', '2026-02'], { ...TABLE, mes: 2, fila: '01010101' }],
			[['A', 'fila', '15', 'comparar', '2025,2026', '02', '2026'], { ...TABLE, mes: 2, fila: '15', comparar: '2025,2026' }],
		]) {
			get.mockClear()
			await excel(await open(...place)).trigger('click')
			expect(asked()).toEqual([{ params: { desde_enero: false, ...params }, responseType: 'blob' }])
		}
	})

	it('asks for the group of columns and the rows with figures the table shows', async () => {
		const read = get.getMockImplementation()
		get.mockImplementation(async (url, options) => {
			const answer = await read(url, options)
			if (url.endsWith('/rem/seccion')) {
				answer.data.ocs.data.tablas[0].columnas = [3, 4, 5, 6, 7, 8].map((columna) => ({ columna, niveles: [columna < 5 ? 'TOTAL' : 'EDAD', `Columna ${columna}`] }))
			}
			return answer
		})
		const wrapper = await open('A', '2026-02')
		await wrapper.findComponent({ name: 'NcCheckboxRadioSwitch' }).vm.$emit('update:modelValue', true)
		await excel(wrapper).trigger('click')
		await flushPromises()
		expect(asked()[0].params).toMatchObject({ columnas: '3,4', con_datos: true })

		await wrapper.findComponent('.estadistica-consult__columnas').vm.$emit('update:modelValue', { id: 'todas' })
		await excel(wrapper).trigger('click')
		expect(asked()[1].params.columnas).toBeUndefined()
	})

	it('saves the file under its name, and waits for it with the button off', async () => {
		let arrive
		const file = await reply()
		reply = () => new Promise((resolve) => {
			arrive = () => resolve(file)
		})
		const wrapper = await open('A', '2026-02')
		await excel(wrapper).trigger('click')
		expect(excel(wrapper).attributes('disabled')).toBeDefined()

		arrive()
		await flushPromises()
		const [link] = HTMLAnchorElement.prototype.click.mock.contexts
		expect([link.download, link.href]).toEqual(['REM-A01-A-2026-02.xlsx', 'blob:file'])
		expect(excel(wrapper).attributes('disabled')).toBeUndefined()
	})

	it('says why there is no file, until another place opens', async () => {
		vi.spyOn(console, 'warn').mockImplementation(() => {})
		const refusal = new Blob([JSON.stringify({ ocs: { data: { message: 'Esa sección no tiene esa columna.' } } })])
		for (const [error, text] of [
			[{ response: { status: 422, data: refusal } }, 'Esa sección no tiene esa columna.'],
			[{}, 'No se pudo crear el archivo de Excel. Revisa la conexión e inténtalo de nuevo.'],
		]) {
			reply = async () => {
				throw Object.assign(new Error(), error)
			}
			const wrapper = await open('A', '2026-02')
			await excel(wrapper).trigger('click')
			await vi.waitFor(() => expect(wrapper.text()).toContain(text))
			expect(excel(wrapper).attributes('disabled')).toBeUndefined()

			await wrapper.setProps({ place: ['A', 'A01', 'A', '2026-03'] })
			await flushPromises()
			expect(wrapper.text()).not.toContain(text)
		}
	})

	it('does not say it of a place left before the answer came', async () => {
		vi.spyOn(console, 'warn').mockImplementation(() => {})
		let fail
		reply = () => new Promise((resolve, reject) => {
			fail = reject
		})
		const wrapper = await open('A', '2026-02')
		await excel(wrapper).trigger('click')
		await wrapper.setProps({ place: ['A', 'A01', 'A', '2026-03'] })
		await flushPromises()
		fail(new Error())
		await flushPromises()
		expect(wrapper.text()).not.toContain('No se pudo crear')
		expect(excel(wrapper).attributes('disabled')).toBeUndefined()
	})
})
