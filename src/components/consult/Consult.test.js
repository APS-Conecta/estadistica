// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))

const part = (seccion, titulo, isFilled, letra = seccion) => ({ seccion, letra, titulo, con_cifras: isFilled })
/** The dates with a figure: months, and the cuts of Serie P. No December of 2025. */
const MONTHS = ['2025-05', '2025-06', '2026-03', '2026-06']
const CUTS = ['2017-06', '2017-12', '2025-06', '2026-06']
const INDEX = {
	anio: 2026,
	series: [
		{ serie: 'A', fechas: MONTHS, hojas: [] },
		{ serie: 'D', fechas: MONTHS, hojas: [{ hoja: 'D15', titulo: 'REM-D.15 - Programa Nacional', secciones: [] }] },
		{ serie: 'P', fechas: CUTS, hojas: [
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
		total: false,
		sin_columna: false,
		ilegibles: [],
		suma: [],
		celdas: values.map((_, i) => i + 4),
		no_suman: values.map(() => 'existencias'),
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
/** GET rem/evolucion with no row: what the tests of everything else get. */
const LINELESS = { fechas: CUTS, filas: [] }
const serve = (seccion, evolucion = LINELESS) => get.mockImplementation(async (url) => envelope({ hojas: INDEX, seccion, evolucion }[url.split('/').at(-1)]))

/** What each request for one of the four routes asked. */
const asked = (route) => get.mock.calls.filter(([url]) => url.endsWith(`/rem/${route}`)).map(([, { params }]) => params)

async function open(place) {
	const wrapper = mount(Consult, { props: { place } })
	await flushPromises()
	return wrapper
}
/** The headings and the rows, but for «Evolución». */
const heads = (wrapper) => wrapper.findAll('thead tr').map((tr) => tr.findAll('th:not(.estadistica-seccion__evolucion)').map((th) => th.text()))
const lines = (wrapper) => wrapper.findAll('tbody tr').map((tr) => tr.findAll('th, td:not(.estadistica-seccion__evolucion)').map((cell) => cell.text()))
/** Opens the «Columnas» control, or closes it. NcSelect lists its options at the end of the page. */
async function toggle(wrapper) {
	await wrapper.find('.estadistica-consult__columnas .vs__selected-options').trigger('mousedown')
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
	expect(wrapper.find('.estadistica-consult__columnas .vs__selected').text(), 'the choice stays in view').toBe(option)
}

describe('Consult', () => {
	enableAutoUnmount(afterEach)
	beforeEach(() => {
		get.mockReset()
		serve(SECCION)
	})

	it('lists the hojas of a serie, and an open one\'s secciones, saying which have no figure', async () => {
		const wrapper = await open([])
		expect(wrapper.text()).toContain('elige una hoja por su número y título')
		expect(wrapper.find('[aria-pressed="true"]').text(), 'the first serie with a form').toBe('D')
		await wrapper.find('[aria-label="Serie P"]').trigger('click')
		const hojas = () => wrapper.findAll('.estadistica-consult__hoja')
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

	it('opens a hoja of any serie from its select on its first sección with a figure, at the date shown', async () => {
		const hojas = [
			{ hoja: 'P7', titulo: 'REM-P7. FAMILIAS', secciones: [part('12', 'SIN LETRA', false, '')] },
			{ hoja: 'P8', titulo: 'REM-P8. OTRA', secciones: [part('A', 'VACÍA', false), part('B', 'INFORMADA', true)] },
		]
		const index = { anio: 2026, series: [INDEX.series[1], { ...INDEX.series[2], hojas: [...INDEX.series[2].hojas.slice(0, 1), ...hojas] }] }
		get.mockImplementation(async (url) => envelope({ hojas: index, seccion: SECCION, evolucion: LINELESS }[url.split('/').at(-1)]))
		const wrapper = await open(['P', 'P6', 'A.1', '2026-06'])
		const options = async (at) => {
			await wrapper.findAll('.estadistica-lugar .vs__selected-options')[at].trigger('mousedown')
			await flushPromises()
			return wrapper.findAll('.estadistica-lugar [role="option"]')
		}
		const ofHojas = await options(0)
		expect(ofHojas.map((one) => one.text()), 'without the hoja that has no sección').toEqual(['P6 · Población en control', 'P7 · Familias', 'P8 · Otra'])
		await ofHojas[1].trigger('click')
		await (await options(0))[2].trigger('click')
		const secciones = await options(1)
		expect(secciones.map((one) => one.text())).toEqual(['A.1 · En APS al corte', 'B.1 · Especialidad, sin informar'])
		await secciones[1].trigger('click')
		expect(wrapper.emitted('open')).toEqual([[['P', 'P7', '12', '2026-06']], [['P', 'P8', 'B', '2026-06']], [['P', 'P6', 'B.1', '2026-06']]])
	})

	it('has no sección to choose from its select until a hoja is open', async () => {
		const disabled = async (place) => (await open(place)).findAll('.estadistica-lugar input').map((one) => [one.element.labels[0].textContent.trim(), one.element.disabled])
		expect(await disabled([])).toEqual([['Hoja', false], ['Sección', true]])
		expect(await disabled(['P', 'P6', 'A.1'])).toEqual([['Hoja', false], ['Sección', false]])
	})

	it('shows the sección its address names on the first heading group, with the rows under their headings', async () => {
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(asked('seccion')[0]).toEqual({ anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1' })
		expect(wrapper.find('[aria-current]').text()).toBe('A.1En APS al corte')
		expect(wrapper.find('h3').text()).toBe('Sección A.1: En APS al corte')
		expect(wrapper.find('.estadistica-consult__fuente').text()).toBe('Formulario de 2026: Serie P, hoja P6, sección A.1. 30 de junio de 2026. Planilla del establecimiento, guardada el 3 de julio de 2026.')

		expect(heads(wrapper)).toEqual([['Fila', 'Total'], ['Ambos sexos', 'Hombres', 'Mujeres']])
		expect(lines(wrapper)).toEqual([
			['Personas en control', '1.004', '301', '703'],
			['Factores de riesgo'],
			['Violencia física'],
			['Víctima', '5', '2', '3'],
			['Agresor/a', '6', '2', '4'],
			['Abuso sexual (cerrada)', '', '', ''],
		])
		expect(wrapper.text()).toContain('El guion (–) significa «sin informar».')
		expect(wrapper.text()).toContain('En gris, las filas que el formulario tiene cerradas.')
	})

	it('shows another group or every column when the person chooses it; a blank is «–» and a zero 0', async () => {
		const wrapper = await open(['P', 'P6', 'A.1'])
		expect(wrapper.find('.estadistica-consult__columnas label').text()).toBe('Columnas')
		expect(wrapper.find('.estadistica-consult__columnas label').attributes('for')).toBe(wrapper.find('.estadistica-consult__columnas input').attributes('id'))
		expect(wrapper.find('.estadistica-consult__columnas .vs__selected').text()).toBe('Total')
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
		expect(wrapper.find('.estadistica-consult__columnas').exists()).toBe(false)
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
		expect(wrapper.find('.estadistica-consult__columnas').exists()).toBe(false)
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
		held.at(-1).resolve(envelope(SECCION))
		await flushPromises()
		late(held[0])
		await flushPromises()
		expect(wrapper.find('h3').text()).toBe('Sección A.1: En APS al corte')
		expect(wrapper.text()).not.toContain('Vieja')
	})

	/** The page as App.vue holds it: what it emits is its next address. Returns it and the addresses it went through. */
	async function walk(...place) {
		const history = []
		const wrapper = mount(Consult, { props: { place } })
		const go = (how) => (next) => {
			history.push([how, next.join('/')])
			wrapper.setProps({ place: next })
		}
		wrapper.setProps({ onOpen: go('open'), onMove: go('move') })
		await flushPromises()
		return { wrapper, history }
	}
	/** Chooses, in the list of another serie, the first sección of P's first hoja. */
	async function openFirstOfP(wrapper) {
		await wrapper.find('[aria-label="Serie P"]').trigger('click')
		await wrapper.find('.estadistica-consult__hoja').trigger('click')
		await wrapper.find('.estadistica-consult__seccion').trigger('click')
		await flushPromises()
	}
	const slider = (wrapper) => wrapper.find('input[type="range"]')
	/** The drag of a mouse: `input` at each date, by its place among the ticks, and `change` when it is let go. */
	async function drag(wrapper, ...places) {
		for (const at of places) {
			slider(wrapper).element.value = String(at)
			await slider(wrapper).trigger('input')
		}
		await slider(wrapper).trigger('change')
		await flushPromises()
	}
	/** Each year's form and figures: 2017 calls the sección «A», and its row has another text. */
	const FORMS = {
		2017: {
			index: { ...INDEX, anio: 2017, series: [INDEX.series[0], INDEX.series[1], { ...INDEX.series[2], hojas: [{ hoja: 'P6', titulo: 'REM-P6. POBLACIÓN ANTIGUA', secciones: [part('A', 'ANTIGUA', true), part('A.1', 'OTRA', true)] }] }] },
			seccion: { ...SECCION, anio: 2017, seccion: 'A', letra: 'A', titulo: 'ANTIGUA', fecha: '2017-12', fechas: [{ ...SECCION.fechas[0], mes: '2017-06' }, { ...SECCION.fechas[0], mes: '2017-12' }], tablas: [{ columnas: COLUMNS.slice(0, 1), filas: [{ ...fila(9, ['Fila que ya no está'], []), celdas: [4], no_suman: ['existencias'], cifras: [[7], [8]] }] }] },
		},
		2025: { index: { ...INDEX, anio: 2025 }, seccion: { ...SECCION, anio: 2025, fecha: '2025-06', fechas: [{ ...SECCION.fechas[0], mes: '2025-06' }] } },
		2026: { index: INDEX, seccion: SECCION },
	}
	/** Serves them; with no year asked, the newest. */
	const years = (answers = FORMS, newest = 2026) => get.mockImplementation(async (url, { params }) => {
		const route = url.split('/').at(-1)
		const answer = route === 'evolucion' ? LINELESS : answers[params.anio ?? newest][route === 'hojas' ? 'index' : 'seccion']
		if (answer instanceof Error) {
			throw answer
		}
		return envelope(answer)
	})

	it('has a tick for each date and its years below, and says the date in words', async () => {
		years()
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(wrapper.findAll('.estadistica-fecha__ticks span')).toHaveLength(4)
		expect(wrapper.findAll('.estadistica-fecha__years span').map((year) => year.text())).toEqual(['2017', '2025', '2026'])
		expect(slider(wrapper).attributes()).toMatchObject({ min: '0', max: '3', 'aria-label': 'Fecha', 'aria-valuetext': '30 de junio de 2026' })
		expect(slider(wrapper).element.value).toBe('3')
		expect(wrapper.find('[aria-label="Fecha siguiente"]').attributes('disabled'), 'there is no later date').toBeDefined()

		await drag(wrapper, 1)
		expect(slider(wrapper).attributes('aria-valuetext')).toBe('31 de diciembre de 2017')
		expect(wrapper.find('.estadistica-fecha strong').text()).toBe('31 de diciembre de 2017')
	})

	it.each([[2021, false], [2020, true]])('leaves out every other year\'s name where they do not fit, with dates since %i', async (first, many) => {
		const fechas = Array.from({ length: 2027 - first }, (_, i) => `${first + i}-06`)
		years({ ...FORMS, 2026: { index: { ...INDEX, series: INDEX.series.map((one) => ({ ...one, fechas })) }, seccion: SECCION } })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(wrapper.findAll('.estadistica-fecha__years span')).toHaveLength(fechas.length)
		expect(wrapper.find('.estadistica-fecha__years--many').exists()).toBe(many)
	})

	it('says the months of the other series with no day', async () => {
		serve({ ...SECCION, serie: 'D', fecha: '2026-03', fechas: [{ ...SECCION.fechas[0], mes: '2026-03' }] })
		const { wrapper } = await walk('D', 'D15', 'A')
		expect(slider(wrapper).attributes('aria-valuetext'), 'its newest date with a figure, not the serie\'s').toBe('marzo de 2026')
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('Marzo de 2026. Planilla')
	})

	it('shows a date of another year in that year\'s form, in the list and in the table, asking for each year once', async () => {
		years()
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(asked('seccion').map(({ anio, de }) => [anio, de]), 'the year before is asked for ahead').toEqual([[2026, undefined], [2025, 2026]])

		await drag(wrapper, 2, 1, 0)
		expect(wrapper.find('h3').text()).toBe('Sección A: Antigua')
		expect(lines(wrapper)).toEqual([['Fila que ya no está', '7']])
		expect(wrapper.find('.estadistica-consult__list').text()).toContain('Serie P de 2017.')
		expect(wrapper.find('[aria-current]').text(), 'the one that answers, not the one of the same letter').toBe('AAntigua')
		await drag(wrapper, 1)
		expect(lines(wrapper)).toEqual([['Fila que ya no está', '8']])

		await drag(wrapper, 3)
		expect(wrapper.find('h3').text()).toBe('Sección A.1: En APS al corte')
		expect(asked('seccion').map(({ anio }) => anio)).toEqual([2026, 2025, 2017])
		expect(asked('hojas').map(({ anio }) => anio)).toEqual([undefined, 2025, 2017])
	})

	it('keeps the figures shown, dimmed, while a year is on its way', async () => {
		years()
		const { wrapper } = await walk('P', 'P6', 'A.1')
		const release = []
		get.mockImplementation((url, { params }) => new Promise((resolve) => {
			release.push(() => resolve(envelope(FORMS[params.anio][url.endsWith('/rem/hojas') ? 'index' : 'seccion'])))
		}))
		const region = () => wrapper.find('[role="region"]')
		const { element } = region()
		await drag(wrapper, 0)
		expect(slider(wrapper).attributes('aria-valuetext')).toBe('30 de junio de 2017')
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '1.004', '301', '703'])
		expect(wrapper.find('.estadistica-consult__fuente').text(), 'the figures\' own date').toContain('30 de junio de 2026.')
		expect([region().attributes('aria-busy'), region().classes('estadistica-consult__scroll--waiting')]).toEqual(['true', true])

		release.forEach((one) => one())
		await flushPromises()
		expect(lines(wrapper)).toEqual([['Fila que ya no está', '7']])
		expect([region().attributes('aria-busy'), region().classes('estadistica-consult__scroll--waiting')]).toEqual(['false', false])
		expect(region().element, 'the same element, so it stays scrolled').toBe(element)
	})

	it('says that a year\'s form did not have the sección, with the hoja open, and goes on', async () => {
		const sentence = 'La hoja P6 de 2017 no tiene esa sección.'
		const gone = Object.assign(refusal(sentence), {})
		gone.response.status = 422
		years({ ...FORMS, 2017: { ...FORMS[2017], seccion: gone } })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		await drag(wrapper, 0)
		expect(wrapper.find('.notecard--info').text()).toBe(sentence)
		expect(wrapper.find('[aria-expanded="true"]').text()).toBe('P6Población antigua')
		expect(wrapper.find('[aria-current]').exists(), 'none of its secciones is the one').toBe(false)
		expect(wrapper.find('.estadistica-consult__scroll--unseen').exists()).toBe(true)

		await drag(wrapper, 1)
		expect(asked('seccion').filter(({ anio }) => anio === 2017), 'a refusal is kept too').toHaveLength(1)
		await drag(wrapper, 3)
		expect(wrapper.text()).not.toContain(sentence)
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '1.004', '301', '703'])
	})

	it('asks for no other year while the address names no sección of the form', async () => {
		years({ ...FORMS, 2026: { index: INDEX, seccion: refusal('La Serie P de 2026 no tiene esa hoja.') } })
		await walk('P', 'P66', 'A.1')
		expect(asked('seccion').map(({ anio }) => anio)).toEqual([2026])
	})

	it('asks again for a year whose request failed', async () => {
		years({ ...FORMS, 2025: { index: new Error('offline'), seccion: new Error('offline') } })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		await drag(wrapper, 2)
		expect(wrapper.find('.notecard--error').text()).toContain('No se pudo leer la sección.')
		years()
		await drag(wrapper, 3)
		await drag(wrapper, 2)
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('30 de junio de 2025.')
	})

	it('the address follows a drag, which is one step of the history; so is a press on an arrow, and a key held down', async () => {
		years()
		const { wrapper, history } = await walk('P', 'P6', 'A.1')
		await drag(wrapper, 2, 1)
		expect(history).toEqual([
			['move', 'P/P6/A.1/2025-06/2026'],
			['move', 'P/P6/A.1/2017-12/2026'],
			['move', 'P/P6/A.1'],
			['open', 'P/P6/A.1/2017-12/2026'],
		])

		history.length = 0
		await wrapper.find('[aria-label="Fecha siguiente"]').trigger('click')
		await flushPromises()
		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/2025-06/2026'])

		history.length = 0
		await slider(wrapper).trigger('keydown')
		await drag(wrapper, 1)
		await drag(wrapper, 0)
		await slider(wrapper).trigger('keyup')
		expect(history.filter(([how]) => how === 'open')).toEqual([['open', 'P/P6/A.1/2017-06/2026']])
		await slider(wrapper).trigger('blur')
		expect(history.filter(([how]) => how === 'open')).toHaveLength(1)
	})

	it('keeps the date for another sección, or its year where that serie has no such date', async () => {
		years()
		const { wrapper, history } = await walk('P', 'P6', 'A.1', '2017-12', '2026')
		await wrapper.findAll('.estadistica-consult__seccion')[1].trigger('click')
		await flushPromises()
		expect(history.at(-1), 'the sección of the 2017 list').toEqual(['open', 'P/P6/A.1/2017-12'])
		await wrapper.setProps({ place: ['A', 'A01', 'A', '2025-05'] })
		await flushPromises()
		await openFirstOfP(wrapper)
		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/2025'])
		expect(slider(wrapper).attributes('aria-valuetext')).toBe('30 de junio de 2025')
	})

	it('opens a sección with no date, or at a year in which its serie has none, at its own serie\'s dates, named by the year it was chosen in', async () => {
		const series = INDEX.series.map((one) => ({ ...one, fechas: one.serie === 'P' ? ['2017-06', '2017-12', '2026-06', '2026-12'] : [...MONTHS, '2027-01'] }))
		const form = (anio, ...fechas) => ({
			index: { ...INDEX, anio, series },
			seccion: { ...SECCION, anio, fecha: fechas.at(-1) ?? null, fechas: fechas.map((mes) => ({ ...SECCION.fechas[0], mes })) },
		})
		years({ 2017: form(2017, '2017-06', '2017-12'), 2026: form(2026, '2026-06', '2026-12'), 2027: form(2027) }, 2027)
		const place = { serie: 'P', hoja: 'P6', seccion: 'A.1' }
		const isAtTheCutOf2026 = (wrapper) => {
			expect(asked('seccion')[0]).toEqual({ anio: 2026, ...place, de: 2027 })
			expect(slider(wrapper).attributes('aria-valuetext')).toBe('31 de diciembre de 2026')
			expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('31 de diciembre de 2026.')
			expect(wrapper.find('.estadistica-consult__list').text()).toContain('Serie P de 2026.')
		}
		const chosen = await walk('P', 'P6', 'A.1')
		isAtTheCutOf2026(chosen.wrapper)
		get.mockClear()
		await chosen.wrapper.findAll('.estadistica-consult__seccion')[1].trigger('click')
		await flushPromises()
		expect(chosen.history, 'the sección of the 2026 list').toEqual([['open', 'P/P6/B.1/2026']])
		expect(asked('seccion')[0]).toEqual({ anio: 2026, ...place, seccion: 'B.1' })

		const { wrapper, history } = await walk('A', 'A01', 'A', '2027-01')
		get.mockClear()
		await openFirstOfP(wrapper)
		expect(history, 'the sección of the 2027 list').toEqual([['open', 'P/P6/A.1/2027']])
		isAtTheCutOf2026(wrapper)

		for (const de of [2020, 2016]) {
			get.mockClear()
			const { wrapper } = await walk('P', 'P6', 'A.1', String(de))
			expect(asked('seccion')[0]).toEqual({ anio: 2017, ...place, de })
			expect(slider(wrapper).attributes('aria-valuetext')).toBe('31 de diciembre de 2017')
		}
	})

	it.each([
		['2025-12', 'P/P6/A.1/2025-06/2026', 'P/P6/A.1/2026-06'],
		['2026-12', 'P/P6/A.1/2026-06', null],
		['2016-12', null, 'P/P6/A.1/2017-06/2026'],
	])('goes from %s, a date that is no tick, to the nearest tick on each side', async (date, ...reached) => {
		const none = refusal('No hay formulario del REM de 2016.')
		years({ ...FORMS, 2016: { index: none, seccion: none } })
		for (const [i, name] of ['Fecha anterior', 'Fecha siguiente'].entries()) {
			const { wrapper, history } = await walk('P', 'P6', 'A.1', date, '2026')
			const arrow = wrapper.find(`[aria-label="${name}"]`)
			expect(arrow.attributes('disabled') === undefined, `${name} is on`).toBe(reached[i] !== null)
			if (reached[i]) {
				await arrow.trigger('click')
				await flushPromises()
				expect(history.at(-1)).toEqual(['open', reached[i]])
			}
		}
	})

	it.each(['2026-05', '2026-13', 'ayer'])('says that the centre has no figure at the date %s of an address', async (date) => {
		years()
		const { wrapper } = await walk('P', 'P6', 'A.1', date)
		expect(wrapper.find('.notecard--info').text()).toBe('El centro no tiene cifras en esa fecha.')
		expect(slider(wrapper).attributes('aria-valuetext')).toBe('elige una fecha')
		await drag(wrapper, 2)
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('30 de junio de 2025.')
	})

	it('has no slider while the centre has no figure in the serie', async () => {
		get.mockImplementation(async (url) => envelope(url.endsWith('/rem/hojas')
			? { ...INDEX, series: INDEX.series.map((one) => ({ ...one, fechas: [] })) }
			: { ...SECCION, fecha: null, fechas: [] }))
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(asked('seccion'), 'the newest year').toEqual([{ anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1' }])
		expect(slider(wrapper).exists()).toBe(false)
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '–', '–', '–'])
	})

	it('says that the centre did not report the serie of a sección at a date of another one', async () => {
		years({ ...FORMS, 2026: { index: INDEX, seccion: { ...SECCION, serie: 'D' } } })
		const { wrapper } = await walk('D', 'D15', 'A', '2026-03')
		expect(wrapper.find('header').text()).toContain('El centro no informó esta sección en marzo de 2026.')
	})

	it('keeps the columns chosen when the date moves', async () => {
		const other = { ...SECCION.tablas[0], columnas: [{ columna: 3, niveles: ['NUEVA'] }, ...COLUMNS] }
		years({ ...FORMS, 2025: { ...FORMS[2025], seccion: { ...FORMS[2025].seccion, tablas: [other] } } })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		await choose(wrapper, 'Rango etario')
		await drag(wrapper, 2)
		expect(wrapper.find('.estadistica-consult__columnas .vs__selected').text()).toBe('Rango etario')
		await choose(wrapper, 'Todas las columnas (8)')
		await drag(wrapper, 3)
		expect(wrapper.find('.estadistica-consult__columnas .vs__selected').text()).toBe('Todas las columnas (7)')
	})

	it('leaves out, when asked, the rows with no figure and the headings with no row left, at any date and sección', async () => {
		const blank = (n, niveles) => fila(n, niveles, [null, null, null, 9])
		const filas = [
			fila(1, ['NIVEL PRIMARIO'], [], { codigo: null, encabezado: true }),
			fila(2, ['GRUPO UNO'], [], { codigo: null, encabezado: true }),
			fila(3, ['GRUPO UNO', 'Con cero'], [null, 0]),
			blank(4, ['GRUPO UNO', 'Vacía']),
			fila(5, ['GRUPO DOS'], [], { codigo: null, encabezado: true }),
			blank(6, ['GRUPO DOS', 'También vacía']),
			fila(7, ['Fuera de los grupos'], [3]),
			fila(8, ['GRUPO TRES', 'Subgrupo', 'Vacía'], []),
			fila(9, ['GRUPO TRES', 'Otro subgrupo', 'Con cifra'], [4]),
			fila(10, ['Total'], [], { codigo: null, total: true }),
			fila(11, ['Cerrada'], [], { codigo: null, cerrada: true }),
			fila(12, ['LO QUE SIGUE'], [], { codigo: null, encabezado: true }),
			fila(13, ['TOTAL', 'Consulta nueva'], [7], { codigo: null, total: true }),
			fila(14, ['TOTAL', 'Control'], [null], { codigo: null, total: true }),
		]
		const seccion = { ...SECCION, tablas: [{ columnas: COLUMNS, filas }] }
		years({ ...FORMS, 2026: { index: INDEX, seccion } })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		const box = wrapper.find('input[type="checkbox"]')
		expect(wrapper.text()).toContain('Solo filas con datos')
		expect(box.element.checked).toBe(false)
		expect(lines(wrapper)).toHaveLength(18)

		await box.setValue(true)
		expect(lines(wrapper).map(([name]) => name)).toEqual(['Nivel primario', 'Grupo uno', 'Con cero', 'Fuera de los grupos', 'Grupo tres', 'Otro subgrupo', 'Con cifra', 'Lo que sigue', 'Total', 'Consulta nueva'])
		await drag(wrapper, 0)
		await wrapper.setProps({ place: ['P', 'P6', 'B.1'] })
		await flushPromises()
		expect(wrapper.find('input[type="checkbox"]').element.checked).toBe(true)
		expect(lines(wrapper)).toHaveLength(10)
	})

	it('says so when no row has a figure', async () => {
		serve({ ...SECCION, fecha: null, fechas: [] })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		await wrapper.find('input[type="checkbox"]').setValue(true)
		expect(lines(wrapper)).toEqual([['Ninguna fila tiene cifras en esta fecha.']])
	})

	it('marks the rows with a figure DEIS\'s file gives no column, and says why it is blank', async () => {
		const [main, ...rest] = SECCION.tablas[0].filas
		serve({ ...SECCION, tablas: [{ columnas: COLUMNS, filas: [{ ...main, sin_columna: true }, ...rest] }] })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(lines(wrapper).map(([name]) => name).filter((name) => name.includes('†'))).toEqual(['Personas en control †'])
		expect(wrapper.find('header').text()).toContain('En las filas con †, el archivo del DEIS de 2026 no dice en qué columna va una cifra, y esa cifra queda en blanco.')
	})

	const added = (fila, niveles, more = {}) => ({ hoja: 'P6', seccion: 'A.1', fila, niveles, resta: false, columnas: [4], ...more })
	const total = (n, niveles, values, more) => fila(n, niveles, values, { codigo: null, total: true, ...more })
	const notes = (wrapper) => wrapper.findAll('.estadistica-seccion__suma').map((one) => one.text())
	const withRows = (filas) => ({ ...SECCION, tablas: [{ columnas: COLUMNS, filas }] })

	it('shows a total\'s figure, «–» when nobody filled what it adds, and says which cannot be read', async () => {
		serve(withRows([
			fila(1, ['Una'], [1, 2, 3]),
			total(2, ['TOTAL'], [1, null], { ilegibles: [6] }),
			total(3, ['SUBTOTAL'], []),
		]))
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(lines(wrapper)).toEqual([['Una', '1', '2', '3'], ['Total ‡', '1', '–', ''], ['Subtotal ‡', '', '', '']])
		expect(wrapper.find('header').text()).toContain('En los totales con ‡, el archivo del DEIS de 2026 no dice qué cifras se suman, y esa casilla queda en blanco.')
		expect(notes(wrapper), 'each adds every row of its table').toEqual([])
	})

	it('says no reason when every total can be read', async () => {
		serve(withRows([fila(1, ['Una'], [1]), total(2, ['TOTAL'], [1])]))
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(wrapper.find('header').text()).not.toContain('‡')
	})

	it('says which rows a total adds, those that follow each other by the first and the last', async () => {
		const rows = ['Uno', 'Dos', 'Tres', 'Cuatro', 'Cinco'].map((name, i) => fila(i + 1, ['GRUPO', name], [1]))
		const [one, two, three, four, five] = rows.map(({ fila, niveles }) => added(fila, niveles))
		serve(withRows([
			...rows.toSpliced(3, 0, fila(30, ['GRUPO', 'Cerrada'], [], { codigo: null, cerrada: true })),
			total(6, ['TOTAL'], [3], { suma: [one, two, three] }),
			total(7, ['TOTAL'], [4], { suma: [two, three, four, five] }),
			total(8, ['SALDO'], [0], { suma: [{ ...one, resta: true }, two] }),
			total(9, [], [1], { suma: [added(12, ['Otra'], { hoja: 'P7', seccion: 'B' }), added(20, ['Una más'], { hoja: 'P7', seccion: '15' }), one] }),
			fila(10, ['Seis'], [1]),
			total(11, ['TOTAL GENERAL'], [5], { suma: [two, three, four, five, added(10, ['Seis'])] }),
			total(12, ['DE OTRA HOJA'], [5], { suma: [[12, 'Doce'], [13, 'Trece'], [14, 'Catorce'], [15, 'Quince'], [20, 'Veinte']].map(([n, name]) => added(n, [name], { hoja: 'P7', seccion: 'B' })) }),
		]))
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(notes(wrapper)).toEqual([
			'«Total» suma solo estas filas: «Grupo › Uno», «Grupo › Dos» y «Grupo › Tres».',
			'«Total» suma solo estas filas: de «Grupo › Dos» a «Grupo › Cinco».',
			'«Saldo» suma solo estas filas: «Grupo › Dos»; y resta «Grupo › Uno».',
			'La fila 9 suma solo estas filas: «Otra» (hoja P7, sección B); «Una más» (hoja P7, sección de la fila 15); «Grupo › Uno».',
			'«Total general» suma solo estas filas: de «Grupo › Dos» a «Grupo › Cinco» y «Seis».',
			'«De otra hoja» suma solo estas filas: de «Doce» a «Quince» y «Veinte» (hoja P7, sección B).',
		])
	})

	it('says in which columns a total adds fewer rows, those that follow each other by the first and the last', async () => {
		const columnas = [['Total'], ['Hombres'], ['Mujeres'], ['0 a 4 años', 'Hombres'], ['0 a 4 años', 'Mujeres'], ['5 y más'], []].map((niveles, i) => ({ columna: i + 4, niveles }))
		const every = [4, 5, 6, 7, 8, 9, 10]
		const [one, two] = [[1, ['Una']], [2, ['Dos']]].map(([n, niveles]) => (columnas) => added(n, niveles, { columnas }))
		const filas = [
			fila(1, ['Una'], every),
			fila(2, ['Dos'], every),
			fila(3, ['TOTAL'], every, { codigo: null, total: true, suma: [one(every), two([4, 7, 8, 9, 10])] }),
			fila(4, ['CASI TODO'], every, { codigo: null, total: true, suma: [one(every), two([4, 5, 7, 8, 9, 10])] }),
			fila(5, ['MUCHAS'], every, { codigo: null, total: true, suma: [one(every), two([4, 9])] }),
			fila(6, ['SIN CIFRA EN UNA'], every.slice(0, 6), { codigo: null, total: true, ilegibles: [10], suma: [one(every.slice(0, 6)), two(every.slice(1, 6))] }),
			fila(7, ['CON OTRA'], every, { codigo: null, total: true, suma: [one(every), two([4, 5, 7, 8, 9, 10]), added(9, ['Lejana'], { seccion: 'B', columnas: every })] }),
		]
		serve({ ...SECCION, tablas: [{ columnas, filas }, { columnas, filas: [
			fila(11, ['Tres'], every),
			fila(12, ['Cuatro'], every),
			fila(13, ['Cinco'], every),
			fila(14, ['PARTE'], every, { codigo: null, total: true, suma: [added(11, ['Tres'], { columnas: every }), added(12, ['Cuatro'], { columnas: [4, 5, 7, 8, 9, 10] })] }),
		] }] })
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(notes(wrapper)).toEqual([
			'«Total» suma menos filas en las columnas «Hombres» y «Mujeres».',
			'«Casi todo» suma menos filas en la columna «Mujeres».',
			'«Muchas» suma menos filas en las columnas de «Hombres» a «0 a 4 años › Mujeres» y sin título.',
			'«Sin cifra en una» suma menos filas en la columna «Total».',
			'«Con otra» suma solo estas filas: «Una» y «Dos»; «Lejana» (hoja P6, sección B); y menos en la columna «Mujeres».',
			'«Parte» suma solo estas filas: «Tres» y «Cuatro»; y menos en la columna «Mujeres».',
		])
	})

	/** One row of GET rem/evolucion over CUTS. */
	const line = (fila, cifras, more = {}) => ({ fila, cifras, antes: null, despues: null, ...more })
	const stop = (anio, motivo, niveles = []) => ({ anio, motivo, niveles })
	/** The path, the dot and the words of the line of the nth row, headings left out; null with none. */
	function drawn(wrapper, n = 0) {
		const svg = wrapper.findAll('td.estadistica-seccion__evolucion')[n].find('svg')
		const dot = svg.exists() && svg.find('circle')
		return svg.exists() ? { path: svg.find('path').attributes('d'), dot: dot.exists() ? [Math.round(parseFloat(dot.attributes('cx'))), dot.attributes('cy')] : null, words: svg.find('title').text() } : null
	}

	it('draws the first column shown over every date in «Evolución», from 0, and says it in words', async () => {
		serve(SECCION, { fechas: CUTS, filas: [line(13, [500, 251, 750, 1000]), line(15, [])] })
		const wrapper = await open(['P', 'P6', 'A.1'])

		expect(asked('evolucion')).toEqual([{ anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1', columna: 4 }])
		const head = wrapper.find('thead .estadistica-seccion__evolucion')
		expect([head.text(), head.attributes('scope'), head.attributes('rowspan')]).toEqual(['Evolución', 'col', '2'])
		expect(drawn(wrapper)).toEqual({
			path: 'M6 13L65.3 17.5L124.7 8.5L184 4',
			dot: [97, '4'],
			words: 'De 500 (30 de junio de 2017) a 1.000 (30 de junio de 2026). La menor es 251 (31 de diciembre de 2017) y la mayor, 1.000 (30 de junio de 2026). Con cifra comparable en 4 de 4 fechas.',
		})
		expect(wrapper.find('svg.estadistica-evolucion').attributes('role')).toBe('img')
		expect([1, 2, 3].map((n) => drawn(wrapper, n)), 'a row with no figure at any date, one with no line, and a closed one').toEqual([null, null, null])
		expect(wrapper.text()).toContain('La evolución sigue la primera columna de la tabla en todas las fechas: 30 de junio de 2017 a 30 de junio de 2026. Cada línea tiene su propia escala, que parte en 0, y se corta en las fechas sin cifra y cuando la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario.')
	})

	it('leaves a gap in the line at a date with no figure, and a dot where no other date is beside it', async () => {
		serve(SECCION, { fechas: CUTS, filas: [line(13, [1000, null, 0, 500]), line(15, [0, null, 0, null]), line(16, [null, 8, null, null])] })
		const wrapper = await open(['P', 'P6', 'A.1'])

		expect(drawn(wrapper).path).toBe('M6 4h.01M124.7 22L184 13')
		expect(drawn(wrapper, 1)).toMatchObject({ path: 'M6 22h.01M124.7 22h.01', dot: null })
		expect(drawn(wrapper, 2).words).toBe('Una sola cifra: 8 (31 de diciembre de 2017). Con cifra comparable en 1 de 4 fechas.')
	})

	it('draws a total under 0 below it', async () => {
		serve(SECCION, { fechas: CUTS, filas: [line(13, [-10, 0, null, 10])] })

		expect(drawn(await open(['P', 'P6', 'A.1'])).path).toBe('M6 22L65.3 13M184 4h.01')
	})

	it.each([
		[{ antes: stop(2024, 'otro_texto', ['FACTORES DE RIESGO', 'Otra']) }, 'No se compara con 2024 ni antes: en el formulario de 2024 la fila dice «Factores de riesgo › Otra».'],
		[{ antes: stop(2024, 'sin_formulario') }, 'No se compara con 2024 ni antes: la app no tiene el formulario de 2024.'],
		[{ antes: stop(2024, 'sin_fila') }, 'No se compara con 2024 ni antes: el formulario de 2024 no tiene esta fila.'],
		[{ antes: stop(2024, 'fila_repetida') }, 'No se compara con 2024 ni antes: el formulario de 2024 tiene más de una fila que podría ser esta.'],
		[{ despues: stop(2027, 'sin_columna') }, 'No se compara con 2027 ni después: el formulario de 2027 no tiene esta columna.'],
		[{ despues: stop(2027, 'columna_repetida') }, 'No se compara con 2027 ni después: el formulario de 2027 tiene más de una columna con este título.'],
	])('says from which year a row does not compare, and why: %j', async (more, sentence) => {
		serve(SECCION, { fechas: CUTS, filas: [line(13, [null, null, 5, 6], more)] })

		expect(drawn(await open(['P', 'P6', 'A.1'])).words.endsWith(` Con cifra comparable en 2 de 4 fechas. ${sentence}`)).toBe(true)
	})

	it('asks for the evolución of another first column once, and not again at another date of the year', async () => {
		const two = { ...SECCION, fechas: [{ ...SECCION.fechas[0], mes: '2026-06' }, { ...SECCION.fechas[0], mes: '2026-12' }] }
		get.mockImplementation(async (url, { params }) => envelope({
			hojas: { ...INDEX, series: INDEX.series.map((one) => ({ ...one, fechas: ['2026-06', '2026-12'] })) },
			seccion: two,
			evolucion: { fechas: ['2026-06', '2026-12'], filas: [line(13, params.columna === 4 ? [1, 2] : [30, 10])] },
		}[url.split('/').at(-1)]))
		const { wrapper } = await walk('P', 'P6', 'A.1')
		expect(drawn(wrapper).dot).toEqual([3, '13'])
		await drag(wrapper, 1)
		expect(drawn(wrapper).dot, 'the dot goes to the date').toEqual([97, '4'])
		expect(asked('evolucion')).toHaveLength(1)

		await choose(wrapper, 'Rango etario')
		expect(drawn(wrapper).words).toContain('De 30 (30 de junio de 2026) a 10 (31 de diciembre de 2026).')
		await choose(wrapper, 'Total')
		await choose(wrapper, 'Todas las columnas (7)')
		expect(asked('evolucion').map(({ columna }) => columna)).toEqual([4, 7])
	})

	it('asks for each year\'s own form, with the first column of each table where no group is offered', async () => {
		years()
		const { wrapper } = await walk('P', 'P6', 'A.1')
		await drag(wrapper, 0)

		expect(asked('evolucion')).toEqual([
			{ anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1', columna: 4 },
			{ anio: 2017, serie: 'P', hoja: 'P6', seccion: 'A' },
		])
	})

	it('drops the line of a column that is no longer the first shown', async () => {
		const held = []
		get.mockImplementation((url, { params }) => url.endsWith('/rem/evolucion')
			? new Promise((resolve) => held.push(() => resolve(envelope({ fechas: CUTS, filas: [line(13, [params.columna, null, null, null])] }))))
			: Promise.resolve(envelope(url.endsWith('/rem/hojas') ? INDEX : SECCION)))
		const wrapper = await open(['P', 'P6', 'A.1'])
		await choose(wrapper, 'Rango etario')
		held[1]()
		await flushPromises()
		held[0]()
		await flushPromises()

		expect(drawn(wrapper).words).toContain('Una sola cifra: 7 (')
	})

	it('drops the failure of a column that is no longer the first shown', async () => {
		const held = []
		get.mockImplementation((url) => url.endsWith('/rem/evolucion')
			? new Promise((resolve, reject) => held.push(() => reject(new Error('Network Error'))))
			: Promise.resolve(envelope(url.endsWith('/rem/hojas') ? INDEX : SECCION)))
		const wrapper = await open(['P', 'P6', 'A.1'])
		await choose(wrapper, 'Rango etario')
		held[1]()
		await flushPromises()
		expect(wrapper.text()).toContain('No se pudo leer la evolución.')
		held[0]()
		await flushPromises()

		expect(wrapper.text()).toContain('No se pudo leer la evolución.')
	})

	it('shows the table without its lines when they cannot be read, and says so', async () => {
		get.mockImplementation(async (url) => {
			if (url.endsWith('/rem/evolucion')) {
				throw new Error('Network Error')
			}
			return envelope(url.endsWith('/rem/hojas') ? INDEX : SECCION)
		})
		const wrapper = await open(['P', 'P6', 'A.1'])

		expect(lines(wrapper)[0]).toEqual(['Personas en control', '1.004', '301', '703'])
		expect(wrapper.text()).toContain('No se pudo leer la evolución.')
		expect(wrapper.text()).not.toContain('La evolución sigue')
	})

	it('says nothing of an evolución with no date: the figures went while the page was open', async () => {
		serve(SECCION, { fechas: [], filas: [line(13, [])] })
		const wrapper = await open(['P', 'P6', 'A.1'])

		expect(wrapper.text()).toContain('El guion (–) significa «sin informar».')
		expect(wrapper.text()).not.toContain('evolución')
	})

	it('asks for no evolución where there is no date, or no row with a código', async () => {
		get.mockImplementation(async (url) => envelope(url.endsWith('/rem/hojas') ? { ...INDEX, series: INDEX.series.map((one) => ({ ...one, fechas: [] })) } : SECCION))
		await open(['P', 'P6', 'A.1'])
		serve({ ...SECCION, tablas: [] })
		await open(['P', 'P6', 'A.1'])

		expect(asked('evolucion')).toEqual([])
	})

	/** «Comparar años» over years of Serie P with a June, and two of them with a December too. */
	const COMPARED_CUTS = ['2019-06', '2019-12', '2020-06', '2025-06', '2025-12', '2026-06']
	const COMPARED_INDEX = { ...INDEX, series: INDEX.series.map((one) => ({ ...one, fechas: one.serie === 'P' ? COMPARED_CUTS : MONTHS })) }
	const DEIS = 'datos públicos DEIS'
	/**
	 * One row of GET rem/comparacion: a number is its figure, and a word its estado.
	 *
	 * @param fila
	 * @param years
	 * @param cambio
	 * @param antes
	 */
	const row = (fila, years, cambio = null, antes = null) => ({
		fila,
		cifras: years.map((one) => typeof one === 'number' ? one : null),
		estados: years.map((one) => typeof one === 'number' ? 'cifra' : one),
		faltan: years.map(() => []),
		no_suman: years.map(() => null),
		cambio,
		antes,
	})
	/**
	 * Serves the comparison of any years: each row's figure is the year, but for what `filas` says.
	 *
	 * @param filas
	 * @param more
	 * @param seccion
	 */
	function serveComparison(filas = null, more = {}, seccion = SECCION) {
		get.mockImplementation(async (url, { params }) => {
			const route = url.split('/').at(-1)
			if (route === 'hojas') {
				return envelope({ ...COMPARED_INDEX, anio: params.anio ?? 2026 })
			}
			if (route === 'seccion') {
				return envelope({ ...seccion, anio: params.anio, seccion: params.anio === 2020 ? 'A' : params.seccion })
			}
			if (route === 'evolucion') {
				return envelope({ fechas: COMPARED_CUTS, filas: [line(13, [1, 2, 3, 4, 5, 6])] })
			}
			const anios = params.anios.split(',').map(Number)
			return envelope({
				anio: anios.at(-1),
				serie: params.serie,
				hoja: params.hoja,
				seccion: params.seccion,
				columna: params.columna ?? null,
				mes: params.mes,
				anios: anios.map((anio) => ({ anio, origen: DEIS, fecha_corte: `${anio}-12` })),
				filas: filas ?? [row(13, anios, anios.length > 1 ? anios.at(-1) - anios[0] : null)],
				...more,
			})
		})
	}
	const button = (wrapper, text) => wrapper.findAll('button').find((one) => one.text() === text)
	/** The years of the strip, each with whether it is pressed; those that cannot be, in parentheses. */
	const strip = (wrapper) => wrapper.findAll('[aria-label="Años que se comparan"] button').map((one) => {
		const text = `${one.text()}${one.attributes('aria-pressed') === 'true' ? ' on' : ''}`
		return one.attributes('disabled') === undefined ? text : `(${text})`
	})
	/** Chooses an option of the control of that class. */
	async function pick(wrapper, name, option) {
		await wrapper.find(`.estadistica-consult__${name} .vs__selected-options`).trigger('mousedown')
		await flushPromises()
		const options = [...document.querySelectorAll('[role="option"]')]
		const texts = options.map((one) => one.textContent)
		options.find((one) => one.textContent === option).click()
		await flushPromises()
		return texts
	}

	it('goes from a date to every year of the serie at its cut, side by side, and back to the newest one chosen', async () => {
		serveComparison()
		const { wrapper, history } = await walk('P', 'P6', 'A.1', '2019-06', '2026')
		expect(button(wrapper, 'Una fecha').attributes('aria-pressed')).toBe('true')
		await button(wrapper, 'Comparar años').trigger('click')
		await flushPromises()

		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/comparar/2019,2020,2025,2026/06/2026'])
		expect([button(wrapper, 'Una fecha'), button(wrapper, 'Comparar años')].map((one) => one.attributes('aria-pressed'))).toEqual(['false', 'true'])
		expect(slider(wrapper).exists()).toBe(false)
		expect(strip(wrapper)).toEqual(['2019 on', '2020 on', '2025 on', '2026 on'])
		expect(asked('comparacion')).toEqual([{ anios: '2019,2020,2025,2026', mes: 6, serie: 'P', hoja: 'P6', seccion: 'A.1' }])
		expect(heads(wrapper)).toEqual([['Fila', '2019', '2020', '2025', '2026', 'Cambio 2019 a 2026']])
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '2.019', '2.020', '2.025', '2.026', '+7'])
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('30 de junio de cada año. Datos públicos DEIS.')
		expect(drawn(wrapper).dot, 'the newest date compared').toEqual([97, '4'])
		expect(wrapper.text()).toContain('La evolución sigue la columna que se compara en todas las fechas')

		await button(wrapper, 'Una fecha').trigger('click')
		await flushPromises()
		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/2026-06'])
		expect(heads(wrapper)[0]).toEqual(['Fila', 'Total'])
	})

	it('switches a year on or off, always with one left, and the rows are of the newest', async () => {
		serveComparison()
		const { wrapper, history } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2020', '06', '2026')
		expect(strip(wrapper)).toEqual(['2019 on', '2020 on', '2025', '2026'])
		expect(asked('seccion'), 'the form of 2020, and no other year ahead').toEqual([{ anio: 2020, serie: 'P', hoja: 'P6', seccion: 'A.1', de: 2026 }])
		expect(asked('comparacion')[0]).toEqual({ anios: '2019,2020', mes: 6, serie: 'P', hoja: 'P6', seccion: 'A.1', de: 2026 })
		expect(wrapper.find('.estadistica-consult__list').text()).toContain('Serie P de 2020.')

		await button(wrapper, '2025').trigger('click')
		await flushPromises()
		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/comparar/2019,2020,2025/06/2026'])
		await button(wrapper, '2020').trigger('click')
		await flushPromises()
		await button(wrapper, '2019').trigger('click')
		await flushPromises()
		expect(heads(wrapper), 'one year alone has no change').toEqual([['Fila', '2025']])
		const before = history.length
		await button(wrapper, '2025').trigger('click')
		await flushPromises()
		expect(history).toHaveLength(before)
		expect(strip(wrapper)).toEqual(['2019', '2020', '2025 on', '2026'])
	})

	it('chooses the cut; a year with no figure then cannot be chosen, and comes back with the other cut', async () => {
		serveComparison()
		const { wrapper, history } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2025,2026', '06', '2026')
		expect(wrapper.find('.estadistica-consult__mes label').text()).toBe('Corte')
		expect(await pick(wrapper, 'mes', '31 de diciembre')).toEqual(['30 de junio', '31 de diciembre'])

		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/comparar/2019,2025,2026/12/2026'])
		expect(strip(wrapper)).toEqual(['2019 on', '(2020 (sin cifras))', '2025 on', '(2026 (sin publicar))'])
		expect(asked('comparacion').at(-1)).toMatchObject({ anios: '2019,2025', mes: 12 })
		await button(wrapper, '2019').trigger('click')
		await flushPromises()
		expect(history.at(-1)[1]).toBe('P/P6/A.1/comparar/2025,2026/12/2026')
		await pick(wrapper, 'mes', '30 de junio')
		expect(strip(wrapper)).toEqual(['2019', '2020', '2025 on', '2026 on'])
	})

	it('chooses the month in the other series', async () => {
		serveComparison(null, {}, { ...SECCION, serie: 'D' })
		const { wrapper } = await walk('D', 'D15', 'A', 'comparar', '2025,2026', '06', '2026')
		expect(wrapper.find('.estadistica-consult__mes label').text()).toBe('Mes')
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('Junio de cada año.')
		expect(await pick(wrapper, 'mes', 'Mayo'), 'the months with a figure in some year').toEqual(['Marzo', 'Mayo', 'Junio'])
		expect(strip(wrapper)).toEqual(['2025 on', '(2026 (sin cifras))'])
	})

	it('compares the column the person chooses, which the address names with the form it is of', async () => {
		serveComparison()
		const { wrapper, history } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2026', '06', '2026')
		expect(wrapper.find('.estadistica-consult__columnas label').text()).toBe('Columna')
		expect(wrapper.find('.estadistica-consult__columnas .vs__selected').text()).toBe('Total, Ambos sexos')
		const names = await pick(wrapper, 'columnas', 'Rango etario, 0 a 4 años, Mujeres')
		expect(names).toHaveLength(7)

		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/comparar/2019,2026/06/2026/8'])
		expect(asked('comparacion').at(-1)).toMatchObject({ columna: 8 })
		expect(asked('evolucion').at(-1)).toMatchObject({ columna: 8 })
		expect(wrapper.find('.estadistica-consult__columnas .vs__selected').text()).toBe('Rango etario, 0 a 4 años, Mujeres')

		await button(wrapper, '2020').trigger('click')
		await button(wrapper, '2026').trigger('click')
		await flushPromises()
		expect(history.at(-1)[1], 'still the column 8 of 2026').toBe('P/P6/A.1/comparar/2019,2020/06/2026/8')
		await pick(wrapper, 'columnas', 'Total, Hombres')
		expect(history.at(-1)[1], 'its name and its number in the form shown').toBe('P/P6/A/comparar/2019,2020/06/2020/5')
	})

	it('keeps the view, the years and the cut for another sección, and each serie\'s own years', async () => {
		serveComparison()
		const { wrapper, history } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2026', '06', '2026', '8')
		await wrapper.findAll('.estadistica-consult__seccion')[1].trigger('click')
		await flushPromises()
		expect(history.at(-1), 'the column is another sección\'s').toEqual(['open', 'P/P6/B.1/comparar/2019,2026/06/2026'])

		await wrapper.setProps({ place: ['D', 'D15', 'A', 'comparar', '2019,2026', '06', '2026'] })
		await flushPromises()
		expect(strip(wrapper), '2019 is not one of the serie').toEqual(['2025', '2026 on'])
		await openFirstOfP(wrapper)
		expect(history.at(-1)).toEqual(['open', 'P/P6/A.1/comparar/2019,2026/06/2026'])
	})

	it.each([
		['no years', ['comparar'], '2019,2020,2025,2026', 6],
		['years with no figure', ['comparar', '2018,ayer', '12', '2026'], '2019,2025', 12],
		['a month with no figure', ['comparar', '2019,2025', '13', '2026'], '2019,2025', 6],
	])('compares what there is for an address with %s', async (what, rest, anios, mes) => {
		serveComparison()
		await walk('P', 'P6', 'A.1', ...rest)
		expect(asked('comparacion')[0]).toMatchObject({ anios, mes })
	})

	it('completes an address with no years nor month when the person chooses a column', async () => {
		serveComparison()
		const { wrapper, history } = await walk('P', 'P6', 'A.1', 'comparar')
		await pick(wrapper, 'columnas', 'Total, Hombres')
		expect(history.at(-1)[1]).toBe('P/P6/A.1/comparar/2019,2020,2025,2026/06/2026/5')
	})

	it('keeps the figures shown, dimmed, while other years are on their way, and drops an answer that comes late', async () => {
		serveComparison()
		const served = get.getMockImplementation()
		const { wrapper } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2026', '06', '2026')
		const release = {}
		get.mockImplementation((url, options) => url.endsWith('/rem/comparacion')
			? new Promise((resolve) => {
					release[options.params.anios] = () => resolve(served(url, options))
				})
			: served(url, options))
		await button(wrapper, '2020').trigger('click')
		await button(wrapper, '2025').trigger('click')
		await flushPromises()
		expect(heads(wrapper)).toEqual([['Fila', '2019', '2026', 'Cambio 2019 a 2026']])
		expect(wrapper.find('[role="region"]').attributes('aria-busy')).toBe('true')
		release['2019,2020,2025,2026']()
		await flushPromises()
		release['2019,2020,2026']()
		await flushPromises()
		expect(heads(wrapper)[0].slice(1, -1)).toEqual(['2019', '2020', '2025', '2026'])
		expect(wrapper.find('[role="region"]').attributes('aria-busy')).toBe('false')
	})

	it('says what each year of a row is: a blank, a grey one and why, a closed row, and one that cannot be read', async () => {
		const antes = stop(2020, 'otro_texto', ['FACTORES DE RIESGO', 'Otra'])
		const filas = [
			row(13, [1234.5, 'sin_informar', 1004], -230.5),
			row(15, ['no_comparable', 'no_comparable', 0], null, antes),
			row(16, ['ilegible', 'sin_celda', 3]),
			row(21, ['cerrada', 'cerrada', 'cerrada']),
		]
		serveComparison(filas)
		const { wrapper } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2020,2026', '06', '2026')

		expect(lines(wrapper)).toEqual([
			['Personas en control', '1.234,5', '–', '1.004', '−230,5'],
			['Factores de riesgo'],
			['Violencia física'],
			['Víctima', 'no comparable', 'no comparable', '0', ''],
			['Agresor/a', '‡', '', '3', ''],
			['Abuso sexual (cerrada)', '', '', '', ''],
		])
		const grey = wrapper.findAll('.estadistica-seccion__gris')
		expect(grey.map((one) => one.attributes('title'))).toEqual(Array(2).fill('No se compara con 2020 ni antes: en el formulario de 2020 la fila dice «Factores de riesgo › Otra».'))
		expect(grey[0].find('.hidden-visually').text()).toBe('no comparable')
		expect(wrapper.text()).toContain('En gris, un año que no se compara: en él, o en uno entre ese y 2026, la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario.')
		expect(wrapper.find('header').text()).toContain('Donde dice ‡, el archivo del DEIS de ese año no permite saber la cifra.')

		await wrapper.find('input[type="checkbox"]').setValue(true)
		expect(lines(wrapper).map(([name]) => name), 'a figure in any year').toEqual(['Personas en control', 'Factores de riesgo', 'Violencia física', 'Víctima', 'Agresor/a'])
	})

	it('explains neither the grey nor the ‡ when there is none, and says when no year has a figure', async () => {
		serveComparison([row(13, ['sin_informar', 'sin_informar'])])
		const { wrapper } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2026', '06', '2026')
		expect(wrapper.text()).not.toContain('En gris, un año')
		expect(wrapper.find('header').text()).not.toContain('‡')
		expect(wrapper.find('header').text()).toContain('El centro no informó esta sección en esos años.')
		await wrapper.find('input[type="checkbox"]').setValue(true)
		expect(lines(wrapper)).toEqual([['Ninguna fila tiene cifras en esos años.']])
	})

	it('says which years are of a planilla and which of DEIS', async () => {
		serveComparison(null, { anios: [{ anio: 2019, origen: DEIS }, { anio: 2020, origen: null }, { anio: 2025, origen: DEIS }, { anio: 2026, origen: 'planilla del establecimiento' }].map((one) => ({ fecha_corte: null, ...one })) })
		const { wrapper } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2020,2025,2026', '06', '2026')
		expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('30 de junio de cada año. Datos públicos DEIS en 2019 y 2025. Planilla del establecimiento en 2026.')
	})

	it('names the column over the years where there is none to choose, and whose formula the totals\' note tells', async () => {
		const [tabla] = SECCION.tablas
		const suma = [{ hoja: 'P6', seccion: 'A.1', fila: 13, niveles: ['Personas en control'], resta: false, columnas: [4] }]
		serveComparison(null, {}, { ...SECCION, tablas: [
			{ ...tabla, filas: [...tabla.filas, fila(40, ['TOTAL'], [1], { codigo: null, total: true, suma })] },
			{ columnas: [{ columna: 4, niveles: ['OTRA'] }], filas: [fila(30, ['Otra'], [9])] },
		] })
		const { wrapper } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2026', '06', '2026')
		expect(wrapper.findAll('thead').map((one) => one.findAll('tr').map((tr) => tr.findAll('th').map((th) => th.text())))).toEqual([
			[['Fila', 'Total', 'Cambio 2019 a 2026', 'Evolución'], ['Ambos sexos'], ['2019', '2026']],
			[['Fila', 'Otra', 'Cambio 2019 a 2026', 'Evolución'], ['2019', '2026']],
		])
		expect(wrapper.find('.estadistica-consult__columnas').exists()).toBe(false)
		expect(wrapper.text()).toContain('Lo que suma cada total es del formulario de 2026; cada año usa la fórmula de su propio formulario.')
	})

	it('shows the server\'s sentence for a column the form does not have, and lets the person choose another', async () => {
		serveComparison()
		const served = get.getMockImplementation()
		get.mockImplementation((url, options) => {
			if (options.params.columna === 99) {
				const gone = refusal('El formulario de 2026 no tiene esa columna.')
				gone.response.status = 422
				return Promise.reject(gone)
			}
			return served(url, options)
		})
		const { wrapper } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2026', '06', '2025', '99')
		expect(wrapper.find('.notecard--info').text()).toBe('El formulario de 2026 no tiene esa columna.')
		expect(wrapper.find('.estadistica-consult__scroll--unseen').exists()).toBe(true)
		await pick(wrapper, 'columnas', 'Total, Hombres')
		expect(wrapper.find('.notecard--info').exists()).toBe(false)
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '2.019', '2.026', '+7'])
	})

	it('offers no comparison while the centre has no figure in the serie', async () => {
		get.mockImplementation(async (url) => envelope(url.endsWith('/rem/hojas')
			? { ...INDEX, series: INDEX.series.map((one) => ({ ...one, fechas: [] })) }
			: { ...SECCION, fecha: null, fechas: [] }))
		const { wrapper } = await walk('P', 'P6', 'A.1', 'comparar', '2019,2026', '06', '2026')
		expect(button(wrapper, 'Comparar años')).toBeUndefined()
		expect(asked('comparacion')).toEqual([])
		expect(lines(wrapper)[0]).toEqual(['Personas en control', '–', '–', '–'])
	})
})
