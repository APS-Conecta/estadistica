// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'
import trials from '../../../tests/fixtures/preguntas-rem.json'
import { isAt, nameOf, placeOf } from './found.js'

const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get, post } }))

const FECHAS = ['2024-06', '2024-12', '2026-06', '2026-12']
function found(more = {}) {
	return {
		anio: 2026,
		serie: 'P',
		hoja: 'P6',
		seccion: 'A.1',
		letra: 'A.1',
		titulo: 'POBLACIÓN EN CONTROL EN APS AL CORTE',
		fila: 25,
		niveles: ['FACTORES DE RIESGO Y CONDICIONANTES', 'Depresión leve'],
		codigo: 'P6221600',
		hasta: null,
		columna: ['TOTAL', 'Ambos sexos'],
		mes: '2026-06',
		cifra: 1060,
		origen: 'datos públicos DEIS',
		fecha_corte: '2026-06',
		fechas: FECHAS,
		cifras: [40, 50, 1060, null],
		antes: null,
		despues: null,
		...more,
	}
}
const TOTAL = found({ seccion: 'B.1', letra: 'B.1', fila: 75, codigo: null, niveles: ['Ingresos', 'TOTAL'], mes: null, cifra: null, origen: null, fecha_corte: null, cifras: [] })
const OLD = found({ hoja: 'P12', seccion: 'B', letra: 'B', fila: 42, codigo: 'P1200', niveles: ['PAP vigente'], anio: 2024, hasta: 2024, mes: '2024-06', cifra: 7 })

const INDEX = { anio: 2026, series: [
	{ serie: 'A', fechas: [], hojas: [] },
	{ serie: 'P', fechas: FECHAS, hojas: [{ hoja: 'P6', titulo: 'REM-P6. POBLACIÓN EN CONTROL', secciones: [{ seccion: 'A.1', letra: 'A.1', titulo: 'EN APS', con_cifras: true }] }] },
] }
const SECCION = { anio: 2026, serie: 'P', hoja: 'P6', hoja_titulo: 'REM-P6. POBLACIÓN', seccion: 'A.1', letra: 'A.1', titulo: 'EN APS', fecha: '2026-06', fechas: [{ mes: '2026-06', origen: 'datos públicos DEIS', fecha_corte: '2026-06' }], tablas: [] }
const FILA = { anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1', fila: 25, niveles: ['Depresión leve'], codigo: 'P6221600', cerrada: false, fechas: [{ mes: '2026-06', origen: 'datos públicos DEIS', fecha_corte: '2026-06' }], columnas: [], totales: [], grupos: [], otras: [], otras_edades: [] }

const envelope = (data) => ({ data: { ocs: { data } } })
const answer = (filas, more = {}) => envelope({ lugar: null, abre: false, filas, ...more })
const LIST = [found(), TOTAL]

async function open(place = []) {
	// Attached, so an element can have the focus.
	const wrapper = mount(Consult, { props: { place }, attachTo: document.body })
	await flushPromises()
	return wrapper
}
async function ask(wrapper, question) {
	await wrapper.find('input[type="search"]').setValue(question)
	await wrapper.find('form').trigger('submit')
	await flushPromises()
}
/** Follows the last address the page asked for, as App.vue does. */
async function follow(wrapper) {
	await wrapper.setProps({ place: wrapper.emitted('open').at(-1)[0] })
	await flushPromises()
}

describe('the search of Consult', () => {
	enableAutoUnmount(afterEach)
	beforeEach(() => {
		get.mockReset()
		post.mockReset()
		get.mockImplementation(async (url) => envelope({ hojas: INDEX, seccion: SECCION, fila: FILA, evolucion: { fechas: FECHAS, filas: [] } }[url.split('/').at(-1)]))
		post.mockResolvedValue(answer(LIST))
	})

	it('asks in the body of a POST, and the address never has the question', async () => {
		const wrapper = await open()
		expect(wrapper.find('label').text()).toBe('Pregunta al REM')
		await ask(wrapper, '  depresión leve  ')

		expect(post.mock.calls).toEqual([['/ocs/v2.php/apps/estadistica/api/v1/rem/buscar', { pregunta: 'depresión leve' }]])
		expect(wrapper.emitted('open')).toEqual([[['buscar']]])
		await ask(wrapper, '   ')
		expect(post, 'nothing to ask').toHaveBeenCalledTimes(1)
	})

	it('lists the rows with their newest figure, its date and its evolución, and opens one', async () => {
		const wrapper = await open()
		await ask(wrapper, 'depresión')
		await follow(wrapper)

		const title = wrapper.find('.estadistica-halladas h3')
		expect(title.text()).toBe('2 filas calzan con «depresión»')
		expect(document.activeElement, 'it is read, and the rows come next').toBe(title.element)
		expect(wrapper.text()).toContain('La app no las suma.')
		const rows = wrapper.findAll('.estadistica-halladas tbody tr').map((tr) => tr.findAll('td, th').map((cell) => cell.text()))
		expect(rows[0].slice(0, 2)).toEqual(['P6', 'Factores de riesgo y condicionantes: Depresión leveSección A.1: Población en control en APS al corte'])
		expect(rows[0][2]).toBe('1.06030 de junio de 2026Total, Ambos sexos')
		expect(rows[0][3]).toContain('1.060')
		expect(rows[1].slice(1)).toEqual(['Ingresos: TotalSección B.1: Población en control en APS al corte', 'Sin informar', ''])
		expect(wrapper.find('input[type="search"]').element.value, 'the box keeps its text').toBe('depresión')

		await wrapper.find('.estadistica-halladas tbody button').trigger('click')
		expect(wrapper.emitted('open').at(-1)).toEqual([['P', 'P6', 'A.1', 'fila', 'P6221600', '2026-06']])
		await follow(wrapper)
		expect(wrapper.text()).not.toContain('Otras filas que calzan')
		await wrapper.setProps({ place: ['buscar'] })
		expect(wrapper.find('.estadistica-halladas h3').text(), 'Back').toBe('2 filas calzan con «depresión»')
		expect(post).toHaveBeenCalledTimes(1)
	})

	it('says how many fit: one, ten as the best ones, and none with the ways on', async () => {
		const wrapper = await open(['buscar'])
		expect(wrapper.text(), 'a reload keeps no answer').toContain('¿Qué quieres saber del REM?')
		const title = async (filas) => {
			post.mockResolvedValue(answer(filas))
			await ask(wrapper, 'algo')
			return wrapper.find('.estadistica-halladas h3').text()
		}
		expect(await title([found()])).toBe('1 fila calza con «algo»')
		expect(await title(Array.from({ length: 10 }, (_, i) => found({ codigo: `P${i}` })))).toBe('Las 10 filas que mejor calzan con «algo»')
		expect(await title([])).toBe('No encontré esas palabras en el REM')
		expect(wrapper.text()).toContain('elige la hoja en la lista, por su número y título')
		expect(wrapper.find('.estadistica-halladas table').exists()).toBe(false)
		expect(wrapper.find('.estadistica-consult__hoja').text()).toBe('P6Población en control')
	})

	it('opens at once the row clearly better, with the others that fit, until another question', async () => {
		post.mockResolvedValue(answer([found(), TOTAL, OLD], { abre: true }))
		const wrapper = await open()
		await ask(wrapper, 'depresión leve')
		expect(wrapper.emitted('open')).toEqual([[['P', 'P6', 'A.1', 'fila', 'P6221600', '2026-06']]])
		await follow(wrapper)
		expect(wrapper.find('[role="status"]').text()).toBe('Se abrió la fila Factores de riesgo y condicionantes: Depresión leve. Más abajo hay otras filas que calzan.')

		const others = wrapper.find('.estadistica-consult__otras')
		expect(others.find('h4').text()).toBe('Otras filas que calzan')
		expect(others.findAll('button').map((one) => one.text())).toEqual(['P6 · Ingresos: Total', 'P12 · PAP vigente'])
		expect(others.text()).toContain('hasta el de 2024')
		await others.findAll('button')[1].trigger('click')
		expect(wrapper.emitted('open').at(-1)).toEqual([['P', 'P12', 'B', 'fila', 'P1200', '2024-12']])

		post.mockResolvedValue(answer(LIST))
		await ask(wrapper, 'otra')
		expect(wrapper.find('.estadistica-consult__otras').exists()).toBe(false)
		expect(wrapper.find('[role="status"]').text(), 'the title of a list takes the focus').toBe('')
	})

	it('goes to the hoja or the sección a question names', async () => {
		const wrapper = await open()
		post.mockResolvedValue(answer([], { lugar: { anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1' } }))
		await ask(wrapper, 'P6')
		expect(wrapper.find('[role="status"]').text()).toBe('Se abrió la hoja P6.')
		post.mockResolvedValue(answer([], { lugar: { anio: 2027, serie: 'A', hoja: 'A05', seccion: 'N' } }))
		await ask(wrapper, 'A05 sección N')

		expect(wrapper.emitted('open')).toEqual([[['P', 'P6', 'A.1']], [['A', 'A05', 'N', '2027']]])
	})

	it('drops the answer of an earlier question, and says why there is none', async () => {
		const wrapper = await open()
		let late
		post.mockReturnValueOnce(new Promise((resolve) => {
			late = resolve
		}))
		await ask(wrapper, 'primera')
		expect(wrapper.find('form button').attributes('aria-busy')).toBe('true')
		await ask(wrapper, 'segunda')
		late(answer([found()], { abre: true }))
		await flushPromises()
		expect(wrapper.emitted('open')).toEqual([[['buscar']]])

		post.mockRejectedValueOnce(Object.assign(new Error('HTTP 422'), { response: { status: 422, data: { ocs: { data: { message: 'Tu pregunta es muy larga.' } } } } }))
		await ask(wrapper, 'larga')
		expect(wrapper.text()).toContain('Tu pregunta es muy larga.')
		post.mockRejectedValueOnce(new Error('Network Error'))
		await ask(wrapper, 'otra')
		expect(wrapper.text()).toContain('No se pudo buscar. Revisa la conexión e inténtalo de nuevo.')
		expect(wrapper.find('form button').attributes('aria-busy')).toBe('false')
		await ask(wrapper, 'otra')
		expect(wrapper.text()).not.toContain('No se pudo buscar')
	})

	it('offers six questions the trials answer, and asks the one chosen', async () => {
		const wrapper = await open()
		const examples = wrapper.findAll('.estadistica-consult__start button')
		expect(examples).toHaveLength(6)
		for (const example of examples) {
			const trial = trials.find(({ pregunta }) => pregunta.toLowerCase() === example.text().toLowerCase())
			expect(trial, example.text()).toBeDefined()
			expect([trial.ninguna, trial.falta], example.text()).toEqual([undefined, undefined])
		}
		await examples[3].trigger('click')
		await flushPromises()
		expect(post.mock.calls[0][1]).toEqual({ pregunta: 'Embarazadas en control' })
		expect(wrapper.find('input[type="search"]').element.value).toBe('Embarazadas en control')
	})
})

describe('the place of a found row', () => {
	it('is its newest figure, with the year of its form when it is another', () => {
		expect(placeOf(found())).toEqual(['P', 'P6', 'A.1', 'fila', 'P6221600', '2026-06'])
		expect(placeOf(found({ anio: 2027 }))).toEqual(['P', 'P6', 'A.1', 'fila', 'P6221600', '2026-06', '2027'])
	})

	it('is its number with no código, and the year of its form with no figure', () => {
		expect(placeOf(TOTAL)).toEqual(['P', 'P6', 'B.1', 'fila', '75', '2026'])
	})

	it('is the last date of its last year when only an earlier form had it', () => {
		expect(placeOf(OLD)).toEqual(['P', 'P12', 'B', 'fila', 'P1200', '2024-12'])
		expect(placeOf({ ...OLD, anio: 2025, hasta: 2025, mes: null })).toEqual(['P', 'P12', 'B', 'fila', 'P1200', '2025'])
	})

	it('is the same row at any date', () => {
		expect(isAt(found(), ['P', 'P6', 'A.1', 'fila', 'P6221600', '2024-06'])).toBe(true)
		expect(isAt(found(), ['P', 'P6', 'A.1', 'fila', 'P6221700', '2026-06'])).toBe(false)
	})

	it('has the headings above it in its name, and its number with no text', () => {
		expect(nameOf(found({ niveles: [] }))).toBe('Fila 25')
	})
})
