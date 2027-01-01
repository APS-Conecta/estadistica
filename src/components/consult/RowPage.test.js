// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))

const CUTS = ['2024-06', '2024-12', '2025-06', '2026-06']
const DEIS = 'datos públicos DEIS'
const secciones = [{ seccion: 'A.1', letra: 'A.1', titulo: 'EN APS AL CORTE', con_cifras: true }]
function index(anio) {
	return { anio, series: [
		{ serie: 'A', fechas: ['2025-03', '2026-03'], hojas: [] },
		{ serie: 'P', fechas: CUTS, hojas: [{ hoja: 'P6', titulo: 'REM-P6. POBLACIÓN EN CONTROL', secciones }] },
	] }
}

const fila = (fila, codigo, niveles, more = {}) => ({ fila, niveles, codigo, encabezado: false, cerrada: false, total: codigo === null, sin_columna: false, ilegibles: [], suma: [], celdas: [4], cifras: [[1]], ...more })
function seccion(anio) {
	return {
		anio,
		serie: 'P',
		hoja: 'P6',
		hoja_titulo: 'REM-P6. POBLACIÓN EN CONTROL',
		seccion: 'A.1',
		letra: 'A.1',
		titulo: 'EN APS AL CORTE',
		fecha: `${anio}-06`,
		fechas: CUTS.filter((mes) => mes.startsWith(anio)).map((mes) => ({ mes, origen: DEIS, fecha_corte: mes })),
		tablas: [{ columnas: [{ columna: 4, niveles: ['TOTAL'] }], filas: [
			fila(13, 'P6221000', ['TRASTORNOS', 'Personas en control']),
			fila(21, null, ['Cerrada'], { total: false, cerrada: true, celdas: [], cifras: [[]] }),
			fila(30, null, ['TOTAL']),
		] }],
	}
}

/** One of the columnas of GET rem/fila: a figure, null for a blank, or an estado with none. */
function column(columna, niveles, values, more = {}) {
	return {
		columna,
		niveles,
		cifras: values.map((value) => typeof value === 'string' ? null : value),
		estados: values.map((value) => typeof value === 'string' ? value : value === null ? 'sin_informar' : 'cifra'),
		antes: null,
		despues: null,
		...more,
	}
}
const AGES = 'RANGO ETARIO Y SEXO'
/** The row's totals, two ages by sex, two without, and two columns of the rest. */
const ROW = {
	anio: 2026,
	serie: 'P',
	hoja: 'P6',
	seccion: 'A.1',
	fila: 13,
	niveles: ['TRASTORNOS', 'Personas en control'],
	codigo: 'P6221000',
	cerrada: false,
	fechas: CUTS.map((mes) => ({ mes, origen: DEIS, fecha_corte: mes })),
	columnas: [
		column(4, ['T O T A L', 'Ambos sexos'], ['no_comparable', 1440, 1440, 1004], { antes: { anio: 2024, motivo: 'otro_texto', niveles: ['PERSONAS CON TRASTORNOS'] } }),
		column(5, ['T O T A L', 'Hombres'], ['no_comparable', null, 400, 301]),
		column(6, ['T O T A L', 'Mujeres'], ['no_comparable', null, 1040, 703]),
		column(7, [AGES, '0 a 4 años', 'Hombres'], ['no_comparable', null, 602, 100]),
		column(8, [AGES, '0 a 4 años', 'Mujeres'], ['no_comparable', null, null, 0]),
		column(9, [AGES, '5 y más años', 'Hombres'], ['no_comparable', null, 30, 201]),
		column(10, [AGES, '5 y más años', 'Mujeres'], ['no_comparable', null, 500, 301]),
		column(11, ['MIGRANTES', 'Menor de 20 años'], ['no_comparable', null, null, 8]),
		column(12, ['MIGRANTES', '20 y más años'], ['no_comparable', null, null, 4]),
		column(13, ['Gestantes'], ['no_comparable', null, 7, 5]),
		column(14, ['SENAME'], ['no_comparable', 'no_comparable', 'no_comparable', null]),
	],
	totales: [4, 5, 6],
	grupos: [
		{ niveles: [AGES], total: { todos: null, hombres: 5, mujeres: 6 }, edades: [{ edad: '0 a 4 años', todos: null, hombres: 7, mujeres: 8 }, { edad: '5 y más años', todos: null, hombres: 9, mujeres: 10 }] },
		{ niveles: ['MIGRANTES'], total: null, edades: [{ edad: 'Menor de 20 años', todos: 11, hombres: null, mujeres: null }, { edad: '20 y más años', todos: 12, hombres: null, mujeres: null }] },
	],
	otras: [13, 14],
}

const envelope = (data) => ({ data: { ocs: { data } } })
const refusal = (message) => Object.assign(new Error('HTTP 422'), { response: { status: 422, data: { ocs: { data: { message } } } } })
/** @param {Function} row what GET rem/fila answers, or throws, for its params */
function serve(row = () => ROW) {
	return get.mockImplementation(async (url, { params = {} } = {}) => envelope({
		hojas: () => index(params.anio ?? 2026),
		seccion: () => seccion(params.anio),
		evolucion: () => ({ fechas: CUTS, filas: [] }),
		fila: () => row(params),
	}[url.split('/').at(-1)]()))
}
const asked = (route) => get.mock.calls.filter(([url]) => url.endsWith(`/rem/${route}`)).map(([, { params }]) => params)

const PLACE = ['P', 'P6', 'A.1', 'fila', 'P6221000']
async function open(place = PLACE) {
	const wrapper = mount(Consult, { props: { place }, attachTo: document.body })
	await flushPromises()
	return wrapper
}
const button = (wrapper, name) => wrapper.findAll('button').find((one) => one.text() === name)
/** The text of each row of the table with that name. */
const rows = (wrapper, name) => wrapper.find(`table[aria-label="${name}"]`).findAll('tbody tr').map((tr) => tr.findAll('th, td').map((cell) => cell.text()))
/** How long each bar is, of the longest there is: the newest's and the one of a year before. */
const lengths = (wrapper, kind) => wrapper.findAll(`.estadistica-edades__${kind}`).map((bar) => Number(bar.attributes('style').match(/--largo: ([\d.]+)/)[1]))
const dates = (wrapper) => wrapper.findAll('.estadistica-fechas__fecha')

describe('RowPage', () => {
	enableAutoUnmount(afterEach)
	beforeEach(() => {
		get.mockReset()
		serve()
	})

	it('opens from its sección by its código, a total by its number, and a closed one too', async () => {
		const wrapper = await open(['P', 'P6', 'A.1'])
		const names = wrapper.findAll('.estadistica-seccion__fila')
		expect(names.map((one) => one.text())).toEqual(['Personas en control', 'Cerrada', 'Total'])
		for (const name of names) {
			await name.trigger('click')
		}
		expect(wrapper.emitted('open').map(([place]) => place)).toEqual(['P6221000', '21', '30'].map((name) => ['P', 'P6', 'A.1', 'fila', name, '2026-06']))
	})

	it('opens a row at the date on screen while the one chosen is still loading', async () => {
		const wrapper = await open(['P', 'P6', 'A.1', '2026-06'])
		const answer = get.getMockImplementation()
		get.mockImplementation((url, asked) => url.endsWith('/seccion') && asked.params.anio === 2024 ? new Promise(() => {}) : answer(url, asked))
		await wrapper.setProps({ place: ['P', 'P6', 'A.1', '2024-06', '2026'] })
		await flushPromises()
		await wrapper.findAll('.estadistica-seccion__fila').find((one) => one.text() === 'Total').trigger('click')
		expect(wrapper.emitted('open').at(-1)).toEqual([['P', 'P6', 'A.1', 'fila', '30', '2026-06']])
	})

	it('has the whole width, and goes back to its sección at the same date and to the row pressed there', async () => {
		const wrapper = await open([...PLACE, '2025-06', '2026'])
		expect(asked('fila')[0]).toEqual({ anio: 2025, serie: 'P', hoja: 'P6', seccion: 'A.1', fila: 'P6221000', de: 2026 })
		expect(wrapper.find('.estadistica-consult__list').isVisible()).toBe(false)
		expect(wrapper.find('.estadistica-seccion').exists()).toBe(false)
		expect(wrapper.find('h3').text()).toBe('Trastornos: Personas en control')

		const back = wrapper.find('.estadistica-consult__volver')
		expect(back.text()).toBe('P6, Sección A.1: En APS al corte')
		await back.trigger('click')
		expect(wrapper.emitted('open')).toEqual([[['P', 'P6', 'A.1', '2025-06', '2026']]])
		await wrapper.setProps({ place: ['P', 'P6', 'A.1', '2025-06', '2026'] })
		await flushPromises()
		expect(document.activeElement.textContent.trim()).toBe('Personas en control')
		expect(wrapper.find('.estadistica-consult__list').isVisible()).toBe(true)
	})

	it('shows the totals with the year before, and the rest as a table with both dates', async () => {
		const wrapper = await open()
		expect(wrapper.findAll('.estadistica-fila__total').map((one) => one.text().replace(/\s+/g, ' '))).toEqual([
			'1.004 Ambos sexos 1.440 en junio de 2025',
			'301 Hombres 400 en junio de 2025',
			'703 Mujeres 1.040 en junio de 2025',
		])
		expect(rows(wrapper, 'En esta misma fila')).toEqual([['Gestantes', '5', '7'], ['SENAME', '–', 'no comparable']])
	})

	it('draws the ages by sex on one scale for every date, with a light bar for the year before and each number as text', async () => {
		const wrapper = await open()
		expect(rows(wrapper, 'Rango etario y sexo')).toEqual([
			['100; un año antes, 602', '0 a 4 años', '0; un año antes, sin informar'],
			['201; un año antes, 30', '5 y más años', '301; un año antes, 500'],
		])
		// 602 is the longest at any date.
		const round = (values) => values.map((value) => Math.round(value * 602))
		expect(round(lengths(wrapper, 'barra').slice(0, 4))).toEqual([100, 0, 201, 301])
		expect(round(lengths(wrapper, 'antes').slice(0, 3))).toEqual([602, 30, 500])
		expect(rows(wrapper, 'Migrantes')).toEqual([['Menor de 20 años', '8; un año antes, sin informar'], ['20 y más años', '4; un año antes, sin informar']])
	})

	it('says each age as a part of the total of its sex, where the form has it', async () => {
		const wrapper = await open()
		expect(wrapper.findAll('[aria-label="Ver como"]'), 'the group with no total has no percentage').toHaveLength(1)
		await button(wrapper, '% del total').trigger('click')
		expect(rows(wrapper, 'Rango etario y sexo')).toEqual([
			['33,2 %; un año antes, 150,5 %', '0 a 4 años', '0,0 %; un año antes, sin informar'],
			['66,8 %; un año antes, 7,5 %', '5 y más años', '42,8 %; un año antes, 48,1 %'],
		])
	})

	it('offers no percentage where a total is blank or 0 at the date', async () => {
		for (const total of [null, 0]) {
			serve(() => ({ ...ROW, columnas: ROW.columnas.map((one) => one.columna === 6 ? column(6, one.niveles, [null, null, 1040, total]) : one) }))
			const wrapper = await open()
			expect(wrapper.find('[aria-label="Ver como"]').exists()).toBe(false)
		}
	})

	it('has every date as a column that moves the page to it, telling a blank from one that does not compare', async () => {
		const wrapper = await open()
		expect(dates(wrapper).map((one) => one.attributes('aria-label'))).toEqual([
			'30 de junio de 2024: no comparable',
			'31 de diciembre de 2024: 1.440',
			'30 de junio de 2025: 1.440',
			'30 de junio de 2026: 1.004',
		])
		expect(dates(wrapper).map((one) => one.find('.estadistica-fechas__barra').exists())).toEqual([false, true, true, true])
		expect(dates(wrapper).map((one) => one.attributes('aria-pressed'))).toEqual(['false', 'false', 'false', 'true'])
		const text = wrapper.find('.estadistica-fechas').text()
		expect(text, 'of two alike, the newest').toContain('El más alto: 1.440, al 30 de junio de 2025.')
		expect(text).toContain('Se compara desde 2025: en el formulario de 2024 la fila dice «Personas con trastornos».')

		await dates(wrapper)[1].trigger('click')
		expect(wrapper.emitted('open')).toEqual([[['P', 'P6', 'A.1', 'fila', 'P6221000', '2024-12', '2026']]])
	})

	/** ROW with the same values in every column. */
	const as = (values) => ({ ...ROW, columnas: ROW.columnas.map(({ columna, niveles }) => column(columna, niveles, values)) })

	it('opens a row with no figure, and one with only zeros', async () => {
		serve(() => as(CUTS.map(() => null)))
		const blank = await open()
		expect(blank.find('.estadistica-fila__total').text()).toMatch(/^Sin informar/)
		expect(blank.find('.estadistica-fechas').text()).toContain('El centro no tiene cifras en esta fila.')
		expect(blank.findAll('.estadistica-fechas__barra')).toHaveLength(0)
		expect(lengths(blank, 'barra')).toEqual([])

		serve(() => as(CUTS.map(() => 0)))
		const zeros = await open()
		expect(zeros.find('.estadistica-fila__total').text()).toMatch(/^0/)
		expect(zeros.find('.estadistica-fechas').text()).toContain('Todas las cifras informadas son 0.')
		expect(lengths(zeros, 'barra')).toEqual([0, 0, 0, 0, 0, 0])
	})

	it('says of the dates that compare alone that they have no figure, or only zeros', async () => {
		serve(() => as(['no_comparable', 'no_comparable', 'no_comparable', 'ilegible']))
		const unread = await open()
		expect(unread.find('.estadistica-fechas').text()).toContain('Aquí no hay cifras en las fechas que se comparan.')
		expect(dates(unread).map((one) => one.attributes('aria-label').split(': ')[1])).toEqual(['no comparable', 'no comparable', 'no comparable', 'el archivo del DEIS no permite saberlo'])
		expect(unread.find('.estadistica-fechas__anios').text()).toBe('202420252026')
		expect(unread.findAll('.estadistica-fechas__barra')).toHaveLength(0)
		expect(unread.find('.estadistica-fechas').text()).toContain('En gris, las fechas que no se comparan.')

		serve(() => as(['no_comparable', 0, 0, 0]))
		expect((await open()).find('.estadistica-fechas').text()).toContain('Todas las cifras de las fechas que se comparan son 0.')
	})

	it('does not say that a row has no figure when only the column drawn has none', async () => {
		serve(() => ({ ...ROW, totales: [], columnas: [column(4, ['Consultas'], CUTS.map(() => null)), column(13, ['Gestantes'], [null, null, null, 5])], grupos: [], otras: [4, 13] }))
		const text = (await open()).find('.estadistica-fechas').text()
		expect(text).toContain('Aquí no hay cifras en las fechas que se comparan.')
		expect(text).not.toContain('en esta fila')
	})

	it('draws the first column over the dates where the form has no total, and says which it is', async () => {
		serve(() => ({ ...ROW, totales: [], columnas: ROW.columnas.slice(3), grupos: ROW.grupos.map((one) => ({ ...one, total: null })) }))
		const wrapper = await open()
		expect(wrapper.find('.estadistica-fila__total').exists()).toBe(false)
		expect(wrapper.find('.estadistica-fechas').text()).toContain('Rango etario y sexo, 0 a 4 años, Hombres')
	})

	it('says why a row has no column: the form closed it, or DEIS\'s file names none', async () => {
		const bare = { ...ROW, columnas: [], totales: [], grupos: [], otras: [] }
		serve(() => ({ ...bare, codigo: null, cerrada: true }))
		expect((await open()).text()).toContain('El formulario de 2026 tiene cerrada esta fila.')
		serve(() => bare)
		expect((await open()).text()).toContain('El archivo del DEIS de 2026 no dice en qué columna va cada cifra de esta fila.')
	})

	it('says that the year shown does not have the row, and keeps its sección and the slider', async () => {
		serve(({ anio }) => {
			if (anio === 2024) {
				throw refusal('Esa fila no está en la sección del formulario de 2024.')
			}
			return ROW
		})
		const wrapper = await open([...PLACE, '2024-06', '2026'])
		expect(wrapper.text()).toContain('Esa fila no está en la sección del formulario de 2024.')
		expect(wrapper.find('.estadistica-consult__volver').text()).toContain('Sección A.1')
		expect(wrapper.find('.estadistica-fila').exists()).toBe(false)
		await wrapper.setProps({ place: [...PLACE, '2026-06'] })
		await flushPromises()
		expect(wrapper.find('.estadistica-fila').exists()).toBe(true)
	})

	it('drops the answer of a row that is no longer the one open', async () => {
		let answer
		get.mockImplementation((url, { params = {} } = {}) => url.endsWith('/fila') && params.fila === 'P6221000' && params.anio === 2026
			? new Promise((resolve) => {
					answer = () => resolve(envelope(ROW))
				})
			: Promise.resolve(envelope({ hojas: index(2026), seccion: seccion(2026), evolucion: { fechas: CUTS, filas: [] }, fila: { ...ROW, niveles: ['Otra'] } }[url.split('/').at(-1)])))
		const wrapper = await open()
		expect(wrapper.find('.estadistica-fila').exists()).toBe(false)
		await wrapper.setProps({ place: ['P', 'P6', 'A.1', 'fila', 'P6241200'] })
		await flushPromises()
		answer()
		await flushPromises()
		expect(wrapper.find('h3').text()).toBe('Otra')
	})
})
