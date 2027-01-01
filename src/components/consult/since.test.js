// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))

/** January to April of 2026 with no March, and January and April of 2025. */
const MONTHS = ['2025-01', '2025-04', '2026-01', '2026-02', '2026-04']
const DEIS = 'datos públicos DEIS'
const PLANILLA = 'planilla del establecimiento'
const dates = (anio) => MONTHS.filter((mes) => mes.startsWith(anio)).map((mes) => mes === '2026-04' ? { mes, origen: PLANILLA, fecha_corte: '2026-05-04' } : { mes, origen: DEIS, fecha_corte: mes })
const INDEX = {
	anio: 2026,
	series: [
		{ serie: 'A', fechas: MONTHS, hojas: [{ hoja: 'A21', titulo: 'REM-A21. QUIRÓFANOS', secciones: [
			{ seccion: 'H', letra: 'H', titulo: 'SUMA', con_cifras: true },
			{ seccion: 'I', letra: 'I', titulo: 'NO SUMA', con_cifras: true },
		] }] },
	],
}
const COLUMNS = [{ columna: 3, niveles: ['Horas'] }, { columna: 4, niveles: ['Camas'] }]
const row = (fila, name, reasons, ...cifras) => ({ fila, niveles: [name], codigo: `2150${fila}`, encabezado: false, cerrada: false, total: false, sin_columna: false, ilegibles: [], suma: [], celdas: [3, 4], no_suman: reasons, cifras })
const SECCION = {
	anio: 2026,
	serie: 'A',
	hoja: 'A21',
	hoja_titulo: 'REM-A21. QUIRÓFANOS',
	seccion: 'H',
	letra: 'H',
	titulo: 'SUMA',
	fecha: '2026-04',
	fechas: dates(2026),
	tablas: [{ columnas: COLUMNS, filas: [
		row(1, 'Completa', [null, 'capacidad'], [1, 8], [2, 8], [4, 8]),
		row(2, 'Con un vacío', [null, 'capacidad'], [0.1, 8], [null, 8], [0.2, 8]),
		row(3, 'Sin cifras', [null, 'capacidad'], [null, null], [null, null], [null, null]),
		row(4, 'Agregada', ['nueva', 'nueva'], [5, 1], [5, 1], [5, 1]),
	] }],
}
const ONLY_MONTHS = { ...SECCION, seccion: 'I', letra: 'I', titulo: 'NO SUMA', tablas: [{ columnas: COLUMNS, filas: [row(1, 'Camas', ['capacidad', 'capacidad'], [1, 8], [2, 8], [4, 8])] }] }

/** A column of a row at MONTHS. */
const column = (columna, niveles, reason, cifras) => ({ columna, niveles, cifras, estados: cifras.map((value) => value === null ? 'sin_informar' : 'cifra'), no_suma: reason, no_suman: cifras.map(() => reason), antes: null, despues: null })
const ROW = {
	anio: 2026,
	serie: 'A',
	hoja: 'A21',
	seccion: 'H',
	fila: 1,
	niveles: ['Completa'],
	codigo: '21501',
	cerrada: false,
	fechas: MONTHS.flatMap((mes) => dates(mes.slice(0, 4)).filter((one) => one.mes === mes)),
	columnas: [
		column(3, ['TOTAL'], null, [10, 20, 100, 200, 400]),
		column(4, ['EDAD', '0 a 4 años'], null, [4, null, 25, 50, null]),
		column(5, ['EDAD', '5 y más años'], null, [6, 20, 75, 150, 400]),
		column(6, ['Camas'], 'capacidad', [8, 8, 8, 8, 8]),
	],
	totales: [3],
	grupos: [{ niveles: ['EDAD'], total: { todos: 3, hombres: null, mujeres: null }, edades: [{ edad: '0 a 4 años', todos: 4, hombres: null, mujeres: null }, { edad: '5 y más años', todos: 5, hombres: null, mujeres: null }] }],
	otras: [6],
	otras_edades: [],
	marcas: { cosas: [], faltan: [], edades: [] },
}
const compared = (more) => ({ fila: 1, cifras: [30, 7], estados: ['cifra', 'cifra'], faltan: [[2, 3], [3]], no_suman: [null, null], cambio: -23, antes: null, ...more })
const COMPARISON = { anio: 2026, serie: 'A', hoja: 'A21', seccion: 'H', columna: 3, mes: 4, anios: [{ anio: 2025, origen: DEIS, fecha_corte: '2025-04' }, { anio: 2026, origen: `${DEIS} y ${PLANILLA}`, fecha_corte: '2026-05-04' }], filas: [
	compared(),
	compared({ fila: 2, cifras: [5, 0.3], faltan: [[2, 3], [2, 3]], cambio: -4.7 }),
	compared({ fila: 3, cifras: [null, null], estados: ['sin_informar', 'sin_informar'], faltan: [[], []], cambio: null }),
	compared({ fila: 4, cifras: [null, null], estados: ['no_se_suma', 'no_se_suma'], faltan: [[], []], no_suman: ['nueva', 'nueva'], cambio: null }),
] }

const envelope = (data) => ({ data: { ocs: { data } } })
function serve(fila = ROW, more = {}) {
	return get.mockImplementation(async (url, { params = {} } = {}) => envelope({
		hojas: INDEX,
		seccion: params.seccion === 'I' ? ONLY_MONTHS : SECCION,
		evolucion: { fechas: MONTHS, filas: [] },
		comparacion: { ...COMPARISON, seccion: params.seccion },
		fila,
		...more,
	}[url.split('/').at(-1)]))
}
const asked = (route) => get.mock.calls.filter(([url]) => url.endsWith(`/rem/${route}`)).map(([, { params }]) => params)

async function open(...place) {
	const wrapper = mount(Consult, { props: { place: ['A', 'A21', ...place] }, attachTo: document.body })
	await flushPromises()
	return wrapper
}
const button = (wrapper, name) => wrapper.findAll('button').find((one) => one.text() === name)
const last = (wrapper) => wrapper.emitted('open').at(-1)[0]
const pressed = (wrapper) => wrapper.findAll('[aria-label="Meses"] [aria-pressed="true"]').map((one) => one.text())
/** The cells of each row of the first table, but for «Evolución». */
const cells = (wrapper, table = 'table') => wrapper.find(table).findAll('tbody tr').map((tr) => tr.findAll('td:not(.estadistica-seccion__evolucion)').map((td) => td.text()))
const titles = (wrapper, table = 'table') => wrapper.find(table).findAll('tbody tr').map((tr) => tr.findAll('td:not(.estadistica-seccion__evolucion)').map((td) => td.attributes('title')))
const CAPACITY = 'Sus meses no se suman: es la capacidad disponible, no lo que se hizo en el mes.'
const NOT_REVIEWED = 'Sus meses no se suman: la fila o la columna no es la misma en los formularios revisados para sumar meses.'
const MARCH = 'Meses sin cifra, que no suman nada: marzo de 2026.'

describe('the months added since January', () => {
	enableAutoUnmount(afterEach)
	beforeEach(() => {
		get.mockReset()
		serve()
	})

	it('opens an address without the choice on the month, and offers it', async () => {
		const wrapper = await open('H')
		expect(pressed(wrapper)).toEqual(['Solo el mes'])
		expect(cells(wrapper)).toEqual([['4', '8'], ['0,2', '8'], ['–', '–'], ['5', '1']])
		expect(titles(wrapper).flat().filter(Boolean)).toEqual([])
		expect(wrapper.text()).not.toContain('Meses sin cifra')

		await button(wrapper, 'Desde enero').trigger('click')
		expect(last(wrapper)).toEqual(['A', 'A21', 'H', 'desde-enero'])
	})

	it('adds the months of each cell in the sección, and says which have no figure and why a cell is not added', async () => {
		const wrapper = await open('H', '2026-04', 'desde-enero')
		expect(pressed(wrapper)).toEqual(['Desde enero'])
		expect(cells(wrapper)).toEqual([['7', '– no se suma'], ['0,3', '– no se suma'], ['–', '– no se suma'], ['– no se suma', '– no se suma']])
		expect(titles(wrapper)[0]).toEqual([MARCH, CAPACITY])
		expect(titles(wrapper)[1][0]).toBe('Meses sin cifra, que no suman nada: febrero de 2026 y marzo de 2026.')
		expect(titles(wrapper)[2][0], 'a cell nobody filled is blank, and not 0').toBeUndefined()
		expect(titles(wrapper)[3][0]).toBe('Sus meses no se suman: la fila es nueva en el formulario de ese año, y falta revisar si se pueden sumar.')
		expect(wrapper.find('.estadistica-seccion__suma').text(), 'the month nobody has').toBe(MARCH)
		expect(wrapper.find('.estadistica-consult__fuente').text()).toBe('Formulario de 2026: Serie A, hoja A21, sección H. Enero a abril de 2026. Datos públicos DEIS en enero y febrero. Planilla del establecimiento en abril.')
		expect(wrapper.text()).toContain('También va un guion donde los meses no se suman')

		await button(wrapper, 'Solo el mes').trigger('click')
		expect(last(wrapper)).toEqual(['A', 'A21', 'H', '2026-04'])
	})

	it('marks a row the form has for the first time', async () => {
		const wrapper = await open('H')
		expect(wrapper.findAll('tbody tr').filter((tr) => tr.find('.estadistica-seccion__nueva').exists()).map((tr) => tr.find('button').text())).toEqual(['Agregada'])

		serve({ ...ROW, columnas: ROW.columnas.map((one) => ({ ...one, no_suma: 'nueva' })) })
		const page = await open('H', 'fila', '21504', '2026-04', 'desde-enero')
		expect(page.find('h3').text()).toMatch(/Nueva$/)
		expect(pressed(page), 'it has the month alone').toEqual([])
		expect(page.find('.estadistica-fila__total strong').text()).toBe('400')
	})

	it('keeps the choice in every address, and shows the month where a sección adds nothing', async () => {
		const wrapper = await open('H', '2026-04', 'desde-enero')
		await wrapper.find('[data-fila="21501"]').trigger('click')
		expect(last(wrapper)).toEqual(['A', 'A21', 'H', 'fila', '21501', '2026-04', 'desde-enero'])
		await button(wrapper, 'Comparar años').trigger('click')
		expect(last(wrapper)).toEqual(['A', 'A21', 'H', 'comparar', '2025,2026', '04', '2026', 'desde-enero'])
		await wrapper.findAll('.estadistica-consult__seccion')[1].trigger('click')
		expect(last(wrapper)).toEqual(['A', 'A21', 'I', '2026-04', 'desde-enero'])

		const other = await open('I', '2026-04', 'desde-enero')
		expect(other.find('[aria-label="Meses"]').exists()).toBe(false)
		expect(cells(other)).toEqual([['4', '8']])
		expect(other.find('.estadistica-consult__fuente').text()).toContain('Abril de 2026.')
		await open('I', 'comparar', '2025,2026', '04', '2026', 'desde-enero')
		expect(asked('comparacion')).toEqual([{ anios: '2025,2026', mes: 4, serie: 'A', hoja: 'A21', seccion: 'I' }])
	})

	it('compares what each year adds up to the month', async () => {
		const wrapper = await open('H', 'comparar', '2025,2026', '04', '2026', '3', 'desde-enero')
		expect(asked('comparacion')).toEqual([{ anios: '2025,2026', mes: 4, serie: 'A', hoja: 'A21', seccion: 'H', columna: 3, desde_enero: true }])
		expect(cells(wrapper)).toEqual([['30', '7', '−23'], ['5', '0,3', '−4,7'], ['–', '–', ''], ['– no se suma', '– no se suma', '']])
		expect(titles(wrapper)[0][1]).toBe(MARCH)
		expect(wrapper.find('.estadistica-seccion__suma').text()).toBe('Meses sin cifra, que no suman nada: febrero de 2025, marzo de 2025 y marzo de 2026.')
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('Enero a abril de cada año.')
	})

	it('adds the months of a row, its ages and its percentages, and leaves its dates month by month', async () => {
		const wrapper = await open('H', 'fila', '21501', '2026-02', 'desde-enero')
		expect(wrapper.find('.estadistica-fila__total').text()).toBe('300 Total')
		expect(cells(wrapper, '.estadistica-edades table')).toEqual([['75'], ['225']])
		await button(wrapper, '% del total').trigger('click')
		expect(cells(wrapper, '.estadistica-edades table')).toEqual([['25,0 %'], ['75,0 %']])
		expect(wrapper.find('.estadistica-edades__hint').text()).toContain('Enero a febrero de 2026')
		expect(cells(wrapper, 'table[aria-label="En esta misma fila"]')).toEqual([['– no se suma']])
		expect(wrapper.find('.estadistica-fila__fechas').text(), 'the month of the date').toContain('200')

		await wrapper.setProps({ place: ['A', 'A21', 'H', 'fila', '21501', '2026-04', 'desde-enero'] })
		await flushPromises()
		expect(wrapper.find('.estadistica-fila__total').text()).toContain('700 Total 30 de enero a abril de 2025')
		expect(wrapper.find('.estadistica-fila__total').text()).toContain('febrero de 2025, marzo de 2025 y marzo de 2026.')
		expect(button(wrapper, '% del total'), 'no percentage of a total that is not whole').toBeUndefined()
	})

	it('compares a row\'s years since January', async () => {
		const wrapper = await open('H', 'fila', '21501', 'comparar', '2025,2026', '04', '2026', 'desde-enero')
		expect(cells(wrapper)).toEqual([['30', '700', '+670']])
		expect(wrapper.find('.estadistica-fila__hint').text()).toContain('Meses sin cifra, que no suman nada: febrero de 2025, marzo de 2025 y marzo de 2026.')
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('Datos públicos DEIS en 2025. Datos públicos DEIS y planilla del establecimiento en 2026.')
	})

	it('adds a total only in the years whose own form lets it, and says why of the others', async () => {
		const total = { ...ROW, columnas: ROW.columnas.map((one) => one.columna === 3 ? { ...one, no_suman: ['sin_revisar', 'sin_revisar', null, null, null] } : one) }
		const added = { ...SECCION, tablas: [{ columnas: [COLUMNS[0]], filas: [{ ...row(1, 'TOTAL', [null], [1], [2], [4]), celdas: [3] }] }] }
		const comparacion = { ...COMPARISON, filas: [compared({ cifras: [null, 7], estados: ['no_se_suma', 'cifra'], faltan: [[], [3]], no_suman: ['sin_revisar', null], cambio: null })] }
		serve(total, { seccion: added, comparacion })

		const years = await open('H', 'comparar', '2025,2026', '04', '2026', '3', 'desde-enero')
		expect(cells(years)).toEqual([['– no se suma', '7', '']])
		expect(titles(years)).toEqual([[NOT_REVIEWED, MARCH, undefined]])
		expect(years.text()).toContain('También va un guion donde los meses no se suman')

		const page = await open('H', 'fila', '21501', 'comparar', '2025,2026', '04', '2026', 'desde-enero')
		expect(cells(page)).toEqual([['– no se suma', '700', '']])
		expect(titles(page)).toEqual([[NOT_REVIEWED, MARCH, undefined]])

		const date = await open('H', 'fila', '21501', '2026-04', 'desde-enero')
		expect(date.find('.estadistica-fila__total').text()).toBe(`700 Total no se suma de enero a abril de 2025${MARCH}`)
		expect(date.find('.estadistica-fila__total small').attributes('title')).toBe(NOT_REVIEWED)
	})
})
