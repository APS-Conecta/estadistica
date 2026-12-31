// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import Consult from './Consult.vue'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))

const part = (seccion, titulo, isFilled, letra = seccion) => ({ seccion, letra, titulo, con_cifras: isFilled })
const INDEX = {
	anio: 2026,
	series: [
		{ serie: 'A', hojas: [] },
		{ serie: 'D', hojas: [{ hoja: 'D15', titulo: 'REM-D.15 - Programa Nacional', secciones: [] }] },
		{ serie: 'P', hojas: [
			{ hoja: 'P6', titulo: 'REM-P6. POBLACIÓN EN CONTROL', secciones: [part('A.1', 'EN APS AL CORTE', true), part('B.1', 'ESPECIALIDAD', false)] },
			{ hoja: 'P7', titulo: 'REM-P7. FAMILIAS', secciones: [part('12', 'SIN LETRA', false, '')] },
		] },
	],
}

/** Seven columns under two headings. */
const COLUMNS = [
	['T O T A L', 'Ambos sexos'],
	['T O T A L', 'Hombres'],
	['T O T A L', 'Mujeres'],
	['RANGO ETARIO', '0 a 4 años', 'Hombres'],
	['RANGO ETARIO', '0 a 4 años', 'Mujeres'],
	['RANGO ETARIO', '5 a 9 años', 'Hombres'],
	['RANGO ETARIO', '5 a 9 años', 'Mujeres'],
].map((niveles, i) => ({ columna: i + 4, niveles }))
function fila(fila, niveles, values, more = {}) {
	return {
		fila,
		niveles,
		codigo: 'P1',
		encabezado: false,
		cerrada: false,
		celdas: values.map((_, i) => i + 4),
		cifras: [values],
		...more,
	}
}
const SECCION = {
	anio: 2026,
	serie: 'P',
	hoja: 'P6',
	hoja_titulo: 'REM-P6. POBLACIÓN EN CONTROL',
	seccion: 'A.1',
	letra: 'A.1',
	titulo: 'EN APS AL CORTE',
	fecha: '2026-06',
	fechas: [{ mes: '2026-06', origen: 'planilla del establecimiento', fecha_corte: '2026-07-03' }],
	tablas: [{ columnas: COLUMNS, filas: [
		fila(13, ['Personas en control'], [1004, 301, 703, null, 0, 1, 2]),
		fila(14, ['FACTORES DE RIESGO'], [], { codigo: null, encabezado: true }),
		fila(15, ['FACTORES DE RIESGO', 'Violencia física', 'Víctima'], [5, 2, 3]),
		fila(16, ['FACTORES DE RIESGO', 'Violencia física', 'Agresor/a'], [6, 2, 4]),
		fila(21, ['FACTORES DE RIESGO', 'Abuso sexual'], [], { codigo: null, cerrada: true }),
	] }],
}

const envelope = (data) => ({ data: { ocs: { data } } })
const refusal = (message) => Object.assign(new Error('HTTP 422'), { response: { data: { ocs: { data: { message } } } } })
const serve = (seccion) => get.mockImplementation(async (url) => envelope(url.endsWith('/rem/hojas') ? INDEX : seccion))

async function open(place) {
	const wrapper = mount(Consult, { props: { place } })
	await flushPromises()
	return wrapper
}
const heads = (wrapper) => wrapper.findAll('thead tr').map((tr) => tr.findAll('th').map((th) => th.text()))
const lines = (wrapper) => wrapper.findAll('tbody tr').map((tr) => tr.findAll('th, td').map((cell) => cell.text()))
/** Opens the «Columnas» control, or closes it. NcSelect lists its options at the end of the page. */
async function toggle(wrapper) {
	await wrapper.find('.vs__selected-options').trigger('mousedown')
	await flushPromises()
	return [...document.querySelectorAll('[role="option"]')]
}
async function choices(wrapper) {
	const texts = (await toggle(wrapper)).map((one) => one.textContent)
	await toggle(wrapper)
	return texts
}
async function choose(wrapper, option) {
	(await toggle(wrapper)).find((one) => one.textContent === option).click()
	await flushPromises()
	expect(wrapper.find('.vs__selected').text(), 'the choice stays in view').toBe(option)
}

describe('Consult', () => {
	enableAutoUnmount(afterEach)
	beforeEach(() => {
		get.mockReset()
		serve(SECCION)
	})

	it('lists the hojas of a serie, and an open one\'s secciones, saying which have no figure', async () => {
		const wrapper = await open([])
		expect(wrapper.text()).toContain('Elige una hoja y una sección')
		expect(wrapper.find('[aria-pressed="true"]').text(), 'the first serie with a form').toBe('D')
		await wrapper.find('[aria-label="Serie P"]').trigger('click')
		const hojas = () => wrapper.findAll('[aria-expanded]')
		expect(hojas().map((one) => one.text())).toEqual(['P6Población en control', 'P7Familias'])

		await hojas()[0].trigger('click')
		const secciones = wrapper.findAll('.estadistica-consult__seccion')
		expect(secciones.map((one) => one.text())).toEqual(['A.1En APS al corte', 'B.1Especialidad, sin informar'])
		expect(secciones.map((one) => one.classes('estadistica-consult__seccion--vacia'))).toEqual([false, true])
		await secciones[0].trigger('click')
		expect(wrapper.emitted('open')).toEqual([[['P', 'P6', 'A.1']]])

		await hojas()[1].trigger('click')
		expect(wrapper.findAll('.estadistica-consult__seccion').map((one) => one.text())).toEqual(['Sin letra, sin informar'])
		await hojas()[1].trigger('click')
		expect(wrapper.find('.estadistica-consult__seccion').exists()).toBe(false)
	})

	it('shows the sección its address names on the first heading group, with the rows under their headings', async () => {
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(get).toHaveBeenLastCalledWith('/ocs/v2.php/apps/estadistica/api/v1/rem/seccion', { params: { anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1' } })
		expect(wrapper.find('[aria-current]').text()).toBe('A.1En APS al corte')
		expect(wrapper.find('h3').text()).toBe('Sección A.1: En APS al corte')
		expect(wrapper.find('header').text()).toContain('Junio de 2026. Planilla del establecimiento, guardada el 3 de julio de 2026.')

		expect(heads(wrapper)).toEqual([['Fila', 'Total'], ['Ambos sexos', 'Hombres', 'Mujeres']])
		expect(lines(wrapper)).toEqual([
			['Personas en control', '1.004', '301', '703'],
			['Factores de riesgo'],
			['Violencia física'],
			['Víctima', '5', '2', '3'],
			['Agresor/a', '6', '2', '4'],
			['Abuso sexual', '', '', ''],
		])
		expect(wrapper.text()).toContain('El guion (–) significa «sin informar».')
		expect(wrapper.text()).toContain('En gris, las filas que el formulario tiene cerradas.')
	})

	it('shows another group or every column when the person chooses it; a blank is «–» and a zero 0', async () => {
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(wrapper.find('header label').text()).toBe('Columnas')
		expect(wrapper.find('header label').attributes('for')).toBe(wrapper.find('header input').attributes('id'))
		expect(wrapper.find('.vs__selected').text()).toBe('Total')
		expect(wrapper.find('.vs__clear').isVisible(), 'a choice cannot be cleared').toBe(false)
		expect(await choices(wrapper)).toEqual(['Total', 'Rango etario', 'Todas las columnas (7)'])

		await choose(wrapper, 'Rango etario')
		expect(heads(wrapper)).toEqual([['Fila', 'Rango etario'], ['0 a 4 años', '5 a 9 años'], ['Hombres', 'Mujeres', 'Hombres', 'Mujeres']])
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '–', '0', '1', '2'])
		expect(lines(wrapper)[3], 'cells DEIS\'s file has no column for').toEqual(['Víctima', '', '', '', ''])

		await choose(wrapper, 'Todas las columnas (7)')
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '1.004', '301', '703', '–', '0', '1', '2'])
		const total = wrapper.findAll('thead tr')[1].findAll('th').slice(0, 3)
		expect(total.map((th) => th.attributes('rowspan')), 'a heading with no levels below reaches the figures').toEqual(['2', '2', '2'])
	})

	it.each([
		['its columns fit', { columnas: COLUMNS.slice(0, 5) }],
		['it has one group', { columnas: COLUMNS.map((column) => ({ ...column, niveles: ['TOTAL', ...column.niveles] })) }],
	])('offers no choice of columns when %s', async (why, tabla) => {
		serve({ ...SECCION, tablas: [{ ...SECCION.tablas[0], ...tabla }] })
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(wrapper.findComponent(NcSelect).exists()).toBe(false)
		expect(lines(wrapper)[0]).toHaveLength(tabla.columnas.length + 1)
	})

	it('opens on the first group from the sixth column on', async () => {
		serve({ ...SECCION, tablas: [{ ...SECCION.tablas[0], columnas: COLUMNS.slice(0, 6) }] })
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(await choices(wrapper)).toEqual(['Total', 'Rango etario', 'Todas las columnas (6)'])
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '1.004', '301', '703'])
	})

	it('shows both tables of a sección that has two, whole', async () => {
		serve({ ...SECCION, tablas: [SECCION.tablas[0], { columnas: COLUMNS.slice(0, 1), filas: [fila(30, ['Otra'], [9])] }] })
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(wrapper.findComponent(NcSelect).exists()).toBe(false)
		expect(lines(wrapper)[0]).toHaveLength(8)
		expect(lines(wrapper).at(-1)).toEqual(['Otra', '9'])
	})

	it('says when the centre has no figure in the sección, and shows its form', async () => {
		serve({ ...SECCION, letra: '', fecha: null, fechas: [] })
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(wrapper.find('h3').text()).toBe('En APS al corte')
		expect(wrapper.find('header').text()).toContain('El centro no informó esta sección en 2026.')
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '–', '–', '–'])
	})

	it('says when the form has no rows in the sección', async () => {
		serve({ ...SECCION, fecha: null, tablas: [] })
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(wrapper.text()).toContain('El formulario no tiene filas con código en esta sección.')
		expect(wrapper.text()).not.toContain('El guion')
	})

	it('shows the server\'s sentence for an address the form does not have, and keeps the list', async () => {
		get.mockImplementation(async (url) => {
			if (url.endsWith('/rem/hojas')) {
				return envelope(INDEX)
			}
			throw refusal('Esa serie no existe: elige A, BM, BS, D o P.')
		})
		const wrapper = await open(['Z'])
		expect(wrapper.text()).toContain('Esa serie no existe: elige A, BM, BS, D o P.')
		expect(wrapper.find('[aria-label="Serie D"]').attributes('aria-pressed')).toBe('true')
	})

	it('shows the server\'s sentence when there is no form to list', async () => {
		get.mockRejectedValue(refusal('No hay formulario del REM de 2026.'))
		const wrapper = await open([])
		expect(wrapper.text()).toBe('No hay formulario del REM de 2026.')
	})

	it.each([
		['answers', (one) => one.resolve(envelope({ ...SECCION, titulo: 'VIEJA' }))],
		['fails', (one) => one.reject(refusal('Vieja.'))],
	])('drops an earlier sección that %s after a later one was asked', async (how, late) => {
		const held = []
		get.mockImplementation((url) => url.endsWith('/rem/hojas')
			? Promise.resolve(envelope(INDEX))
			: new Promise((resolve, reject) => held.push({ resolve, reject })))
		const wrapper = await open(['P', 'P6', 'B.1'])
		await wrapper.setProps({ place: ['P', 'P6', 'A.1'] })
		await flushPromises()
		held[1].resolve(envelope(SECCION))
		await flushPromises()
		late(held[0])
		await flushPromises()
		expect(wrapper.find('h3').text()).toBe('Sección A.1: En APS al corte')
		expect(wrapper.text()).not.toContain('Vieja')
	})
})
