// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'
import trials from '../../../tests/fixtures/preguntas-rem.json'
import { absentInWords, placeAsked, readInWords } from './asked.js'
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
		pedidas: [],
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
const FILA = { anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1', fila: 25, niveles: ['Depresión leve'], codigo: 'P6221600', cerrada: false, fechas: [{ mes: '2026-06', origen: 'datos públicos DEIS', fecha_corte: '2026-06' }], columnas: [], totales: [], grupos: [], otras: [], otras_edades: [], marcas: { cosas: [], faltan: [], edades: [] } }

const envelope = (data) => ({ data: { ocs: { data } } })
const NOTHING = { edades: [], sexo: null, anios: [], desde: null, hasta: null, mes: null, desde_enero: false, compara: false }
const answer = (filas, more = {}) => envelope({ lugar: null, abre: false, pide: NOTHING, filas, ...more })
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

enableAutoUnmount(afterEach)

describe('the search of Consult', () => {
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
		expect(rows[1].slice(1)).toEqual(['Ingresos: TotalSección B.1: Población en control en APS al corte', 'Sin informar Total, Ambos sexos', ''])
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
		await examples[4].trigger('click')
		await flushPromises()
		expect(post.mock.calls[0][1]).toEqual({ pregunta: 'Embarazadas en control' })
		expect(wrapper.find('input[type="search"]').element.value).toBe('Embarazadas en control')
	})
})

describe('what a question sets of its row', () => {
	beforeEach(() => {
		get.mockReset()
		post.mockReset()
		get.mockImplementation(async (url) => envelope({ hojas: INDEX, seccion: SECCION, fila: FILA, evolucion: { fechas: FECHAS, filas: [] } }[url.split('/').at(-1)]))
	})

	const ROW = ['P', 'P6', 'A.1', 'fila', 'P6221600']
	const status = (wrapper) => wrapper.find('[role="status"]').text()

	it('opens it at its date with what to mark, asks for the marks, and says what it read while the row is open', async () => {
		const pide = { ...NOTHING, edades: ['15 a 19 anos'], sexo: 'mujeres', anios: [2024], mes: 6 }
		post.mockResolvedValue(answer([found({ pedidas: [[45, 46]] }), TOTAL], { abre: true, pide }))
		const wrapper = await open()
		await ask(wrapper, 'migrantes de 15 a 19 años')
		expect(wrapper.emitted('open').at(-1)).toEqual([[...ROW, '2024-06', '2026', 'marcar', '15-a-19-anos,mujeres,45.46']])
		await follow(wrapper)

		expect(get.mock.calls.find(([url]) => url.endsWith('/rem/fila'))[1].params).toEqual({ anio: 2024, serie: 'P', hoja: 'P6', seccion: 'A.1', fila: 'P6221600', de: 2026, marcar: '15 a 19 anos,mujeres,45.46' })
		expect(status(wrapper)).toContain('Leí en tu pregunta: 15 a 19 años, mujeres, junio, 2024.')
		await wrapper.find('.estadistica-consult__otras button').trigger('click')
		expect(wrapper.emitted('open').at(-1)[0].slice(-3), 'the other rows too').toEqual(['2026', 'marcar', '15-a-19-anos,mujeres'])
		await wrapper.setProps({ place: ['P', 'P6', 'A.1'] })
		expect(wrapper.text()).not.toContain('Leí en tu pregunta')
	})

	it('keeps the marks at another date and in years side by side, and leaves them in the sección', async () => {
		const wrapper = await open([...ROW, '2026-06', 'marcar', 'mujeres'])
		const press = async (name) => {
			await wrapper.findAll('button').find((one) => one.text() === name).trigger('click')
			return wrapper.emitted('open').at(-1)[0]
		}
		expect(await press('Comparar años')).toEqual([...ROW, 'comparar', '2024,2026', '06', '2026', 'marcar', 'mujeres'])
		await follow(wrapper)
		expect(await press('Una fecha')).toEqual([...ROW, '2026-06', 'marcar', 'mujeres'])
		await wrapper.find('.estadistica-consult__volver').trigger('click')
		expect(wrapper.emitted('open').at(-1)[0]).not.toContain('marcar')
	})

	it('says it over a list, whose rows open with it', async () => {
		post.mockResolvedValue(answer(LIST, { pide: { ...NOTHING, anios: [2024], desde_enero: true } }))
		const wrapper = await open()
		await ask(wrapper, 'depresión 2024')
		await follow(wrapper)
		expect(status(wrapper)).toBe('Leí en tu pregunta: 2024.')
		await wrapper.find('.estadistica-halladas tbody button').trigger('click')
		expect(wrapper.emitted('open').at(-1)).toEqual([[...ROW, '2024-12', '2026']])
	})

	const place = (pide, more = {}) => placeAsked({ ...found(more), pide: { ...NOTHING, ...pide } }).slice(5).join('/')
	const absent = (pide, more = {}) => absentInWords({ ...found(more), pide: { ...NOTHING, ...pide } })
	const MONTHLY = { serie: 'A', hoja: 'A06', fechas: ['2025-11', '2025-12', '2026-01', '2026-02', '2026-03'], cifras: [1, 2, 3, 4, null], mes: '2026-02' }

	it('goes to the newest date with a figure of the year and the month named', () => {
		expect(place({})).toBe('2026-06')
		expect(place({ anios: [2026] }), 'not December, which is blank').toBe('2026-06')
		expect(place({ anios: [2024] })).toBe('2024-12/2026')
		expect(place({ mes: 12 })).toBe('2024-12/2026')
		expect(place({ anios: [2026], mes: 12 }), 'the one there is').toBe('2026-12')
		expect(place({ anios: [2026], desde_enero: true }), 'a cut has no months to add').toBe('2026-06')
		expect(place({ anios: [2026], desde_enero: true }, MONTHLY)).toBe('2026-02/desde-enero')
		expect(place({ anios: [2026], mes: 1 }, MONTHLY)).toBe('2026-01')
	})

	it('compares the years there are, at the cut of the newest figure among them or the one named', () => {
		expect(place({ anios: [2024, 2026], compara: true })).toBe('comparar/2024,2026/06/2026')
		expect(place({ anios: [2024, 2026], compara: true, mes: 12 }), 'the one there is').toBe('comparar/2024,2026/12/2026')
		expect(place({ compara: true })).toBe('comparar/2024,2026/06/2026')
		expect(place({ desde: 2025, compara: true })).toBe('comparar/2026/06/2026')
		expect(place({ hasta: 2025, compara: true })).toBe('comparar/2024/12/2026')
		expect(place({ anios: [2025, 2026], compara: true, desde_enero: true }, MONTHLY)).toBe('comparar/2025,2026/02/2026/desde-enero')
	})

	it('says the years and the months the centre has no date of, and opens what there is', () => {
		expect([place({ anios: [2027] }), absent({ anios: [2027] })]).toEqual(['2026-06', 'El centro no tiene cifras de la Serie P en 2027.'])
		expect([place({ anios: [2026], mes: 3 }), absent({ anios: [2026], mes: 3 })]).toEqual(['2026-06', 'El centro no tiene cifras de la Serie P en marzo de 2026.'])
		expect([place({ mes: 3 }), absent({ mes: 3 })]).toEqual(['2026-06', 'El centro no tiene cifras de la Serie P en marzo.'])
		expect(absent({ anios: [2022, 2023, 2024, 2025, 2026], compara: true })).toBe('El centro no tiene cifras de la Serie P en 2022, 2023 y 2025.')
		expect(absent({ desde: 2024, compara: true })).toBe('El centro no tiene cifras de la Serie P en 2025.')
		expect(absent({ anios: [2025, 2026], compara: true }, MONTHLY)).toBe('El centro no tiene cifras de la Serie A en febrero de 2025.')
		expect(absent({ anios: [2024, 2026], compara: true })).toBe('')
		expect(absent({ compara: true })).toBe('')
		expect([place({ anios: [2026] }, { fechas: [], cifras: [], mes: null }), absent({ anios: [2026] }, { fechas: [], cifras: [], mes: null })]).toEqual(['2026', 'El centro no tiene cifras de la Serie P en 2026.'])
	})

	it.each([
		[{}, ''],
		[{ edades: ['menor de 1 ano', '80 anos y mas', '1 mes a 2 anos'] }, 'menor de 1 año, 80 años y más, 1 mes a 2 años'],
		[{ anios: [2019, 2020, 2021, 2024, 2026], compara: true }, '2019 a 2021, 2024 y 2026'],
		[{ desde: 2019, compara: true }, 'desde 2019'],
		[{ hasta: 2022, compara: true }, 'hasta 2022'],
		[{ compara: true, desde_enero: true }, 'todos los años'],
		[{ desde_enero: true }, 'desde enero'],
		[{ mes: 6, desde_enero: true, anios: [2025] }, 'enero a junio, 2025'],
	])('says what was read of %j', (pide, words) => {
		expect(readInWords({ ...NOTHING, ...pide })).toBe(words && `Leí en tu pregunta: ${words}.`)
	})
})

describe('a found row with no figure, of the form of 2027, when those of its serie end in 2026', () => {
	const MONTHS = ['2026-02', '2026-03']
	const NOWHERE = { mes: null, cifra: null, origen: null, fecha_corte: null, cifras: [], anio: 2027, serie: 'A', fechas: MONTHS }
	const NEW = found({ ...NOWHERE, hoja: 'A05', seccion: 'Y', letra: 'Y', fila: 418, codigo: '05992016', niveles: ['Total Ingresos'], antes: { anio: 2026, motivo: 'sin_fila', niveles: [] } })
	const FAMILY = 'con problemas y/o trastornos de salud mental'
	const REWORDED = found({ ...NOWHERE, hoja: 'A26', seccion: 'A', letra: 'A', fila: 31, codigo: '26300110', niveles: [`Familia con niños/as de 0 a 9 años ${FAMILY}`], antes: { anio: 2026, motivo: 'otro_texto', niveles: [`Familia con niños/as de 5 a 9 años ${FAMILY}`] } })
	const SAME = found({ ...NOWHERE, serie: 'P', hoja: 'P1', seccion: 'G', letra: 'G', fila: 115, codigo: null, niveles: ['Total'], fechas: FECHAS })

	/** What GET rem/fila was asked for first. */
	const asked = () => get.mock.calls.find(([url]) => url.endsWith('/rem/fila'))[1].params

	/** Asks for the row, and opens it in a page whose answers are of the year asked. */
	async function opened(row) {
		const { hoja, seccion, letra, serie, codigo, fila } = row
		const index = { anio: 2026, series: [{ serie: 'A', fechas: MONTHS, hojas: [{ hoja, titulo: hoja, secciones: [] }] }, { ...INDEX.series[1] }] }
		const fechas = row.fechas.map((mes) => ({ mes, origen: 'datos públicos DEIS', fecha_corte: '2026-03' }))
		const columnas = [{ columna: 3, niveles: ['TOTAL'], cifras: row.fechas.map(() => null), estados: row.fechas.map(() => 'no_comparable'), no_suma: null, no_suman: row.fechas.map(() => null), antes: row.antes, despues: null }]
		get.mockReset()
		get.mockImplementation(async (url, { params: { anio = 2026 } }) => envelope({
			hojas: { ...index, anio },
			seccion: { ...SECCION, anio, serie, hoja, seccion, letra, fecha: anio === 2026 ? row.fechas.at(-1) : null, fechas: anio === 2026 ? fechas : [] },
			fila: { ...FILA, anio, serie, hoja, seccion, fila, codigo, niveles: anio === 2026 && row.antes ? row.antes.niveles : row.niveles, fechas, columnas, totales: [3] },
			evolucion: { fechas: row.fechas, filas: [] },
		}[url.split('/').at(-1)]))
		post.mockResolvedValue(answer([row], { abre: true }))
		const wrapper = await open()
		await ask(wrapper, 'algo')
		const [place] = wrapper.emitted('open').at(-1)
		await follow(wrapper)
		return { wrapper, place }
	}

	it.each([['that the form of 2026 has not', NEW], ['that it has with another text', REWORDED]])('opens one %s in its own form, and goes back to its sección there', async (_, row) => {
		const { wrapper, place } = await opened(row)

		const seccion = ['A', row.hoja, row.seccion]
		expect(place).toEqual([...seccion, 'fila', row.codigo, '2027', '2027'])
		expect(asked()).toEqual({ anio: 2027, serie: 'A', hoja: row.hoja, seccion: row.seccion, fila: row.codigo })
		expect(wrapper.find('.estadistica-consult__header h3').text()).toBe(row.niveles[0])
		expect(wrapper.text()).toContain('El centro no tiene cifras de la Serie A en 2027.')
		expect(wrapper.find('[aria-label="Fecha"]').attributes('aria-valuetext'), 'the slider still goes to the dates there are').toBe('elige una fecha')

		await wrapper.find('.estadistica-consult__volver').trigger('click')
		expect(wrapper.emitted('open').at(-1)).toEqual([[...seccion, '2027', '2027']])
	})

	it('opens a row from a sección with no figure in that same form', async () => {
		const { wrapper } = await opened(NEW)
		const answers = get.getMockImplementation()
		get.mockImplementation(async (url, config) => {
			const given = await answers(url, config)
			if (url.endsWith('/rem/seccion')) {
				given.data.ocs.data.tablas = [{ columnas: [{ columna: 3, niveles: ['TOTAL'] }], filas: [{ fila: 419, niveles: ['Otra'], codigo: '05992017', encabezado: false, cerrada: false, total: false, sin_columna: false, ilegibles: [], suma: [], celdas: [3], no_suman: [null], cifras: [] }] }]
			}
			return given
		})
		await wrapper.setProps({ place: ['A', 'A05', 'X', '2027', '2027'] })
		await flushPromises()
		expect(wrapper.text()).not.toContain('El centro no tiene cifras en esa fecha.')
		await wrapper.find('[data-fila="05992017"]').trigger('click')
		expect(wrapper.emitted('open').at(-1)[0].slice(-3)).toEqual(['05992017', '2027', '2027'])
	})

	it('opens one that is the same in the last year with a date there: its other columns may have figures', async () => {
		const { place } = await opened(SAME)

		expect(place).toEqual(['P', 'P1', 'G', 'fila', '115', '2027'])
		expect(asked()).toEqual({ anio: 2026, serie: 'P', hoja: 'P1', seccion: 'G', fila: '115', de: 2027 })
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

	it('is in its own form when the last year with a date has not the same row', () => {
		const own = ['2026', '2026']
		const at = (more) => placeOf({ ...OLD, anio: 2026, hasta: null, mes: null, fechas: ['2023-06', '2024-06'], ...more }).slice(5)
		const stop = (anio, motivo) => ({ anio, motivo, niveles: [] })
		expect(at({ antes: stop(2025, 'sin_formulario') }), 'before it').toEqual(own)
		expect(at({ antes: stop(2024, 'otro_texto') }), 'at it').toEqual(own)
		expect(at({ antes: stop(2023, 'sin_fila') }), 'after it').toEqual(['2026'])
		expect(at({ antes: stop(2024, 'sin_columna') }), 'the row is the same without its first column').toEqual(['2026'])
		expect(at({ antes: stop(2024, 'sin_columna'), codigo: null }), 'a total is found by its columns').toEqual(own)
		expect(at({ fechas: [] }), 'a serie with no date').toEqual(['2026'])
		expect(at({ fechas: ['2027-06'], despues: stop(2027, 'sin_formulario') }), 'every date is later').toEqual(own)
		expect(at({ hasta: 2026, antes: stop(2024, 'sin_fila') }), 'only an earlier form had it').toEqual(own)
	})

	it('is the same row at any date', () => {
		expect(isAt(found(), ['P', 'P6', 'A.1', 'fila', 'P6221600', '2024-06'])).toBe(true)
		expect(isAt(found(), ['P', 'P6', 'A.1', 'fila', 'P6221700', '2026-06'])).toBe(false)
	})

	it('has the headings above it in its name, and its number with no text', () => {
		expect(nameOf(found({ niveles: [] }))).toBe('Fila 25')
	})
})
