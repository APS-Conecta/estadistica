// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'
import DateColumns from './DateColumns.vue'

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

const fila = (fila, codigo, niveles, more = {}) => ({ fila, niveles, codigo, encabezado: false, cerrada: false, total: codigo === null, sin_columna: false, ilegibles: [], suma: [], celdas: [4], no_suman: ['existencias'], cifras: [[1]], ...more })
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
			fila(21, null, ['Cerrada'], { total: false, cerrada: true, celdas: [], no_suman: [], cifras: [[]] }),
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
		no_suma: 'existencias',
		no_suman: values.map(() => 'existencias'),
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
	otras_edades: [],
	marcas: { cosas: [], faltan: [], edades: [] },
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
		comparacion: () => ({ anio: 2026, columna: params.columna ?? null, anios: params.anios.split(',').map((anio) => ({ anio: Number(anio), origen: DEIS })), filas: [] }),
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
		expect(names.map((one) => one.text())).toEqual(['Personas en control', 'Cerrada (cerrada)', 'Total'])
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
		expect(unread.find('.estadistica-fechas').text()).toContain('Aquí no hay cifras que se puedan leer. El archivo del DEIS no permite saber la cifra de 2026.')
		expect(dates(unread).map((one) => one.attributes('aria-label').split(': ')[1])).toEqual(['no comparable', 'no comparable', 'no comparable', 'el archivo del DEIS no permite saberlo'])
		expect(unread.find('.estadistica-fechas__anios').text()).toBe('202420252026')
		expect(unread.findAll('.estadistica-fechas__barra')).toHaveLength(0)
		expect(unread.find('.estadistica-fechas').text()).toContain('En gris, las fechas que no se comparan.')

		serve(() => as(['no_comparable', 0, 0, 0]))
		expect((await open()).find('.estadistica-fechas').text()).toContain('Todas las cifras de las fechas que se comparan son 0.')
	})

	const FILE = 'El archivo del DEIS no permite saber la cifra de 2018, 2021, 2022 y 2024.'
	it.each([
		[[1040000, 1059791], `El más alto de las fechas que se pueden leer: 1.059.791, en febrero de 2026. ${FILE}`],
		[[0, 0], `Todas las cifras de las fechas que se pueden leer son 0. ${FILE}`],
		[['no_comparable', 0], `Todas las cifras de las fechas que se comparan y se pueden leer son 0. ${FILE}`],
		[[null, null], `Aquí no hay cifras que se puedan leer. ${FILE}`],
	])('says what it knows of the dates that can be read alone, and names the years that cannot: %j', (values, text) => {
		const fechas = ['2018-02', '2018-03', '2021-02', '2022-02', '2024-02', '2025-02', '2026-02']
		const columna = column(3, ['TOTAL'], [...Array(5).fill('ilegible'), ...values])
		const wrapper = mount(DateColumns, { props: { columna, fechas, at: 6, serie: 'A', isBlank: false } })
		expect(wrapper.find('.estadistica-fechas > p').text()).toBe(text)
	})

	it('does not say that a row has no figure when only the column drawn has none', async () => {
		serve(() => ({ ...ROW, totales: [], columnas: [column(4, ['Consultas'], CUTS.map(() => null)), column(13, ['Gestantes'], [null, null, null, 5])], grupos: [], otras: [4, 13] }))
		const text = (await open()).find('.estadistica-fechas').text()
		expect(text).toContain('Aquí no hay cifras en las fechas que se comparan.')
		expect(text).not.toContain('en esta fila')
	})

	it('says at one date why a cell is grey', async () => {
		const wrapper = await open([...PLACE, '2024-06', '2026'])
		expect(wrapper.find('.estadistica-fila__otras').text()).toContain('En gris, un año que no se compara: en él, o en uno entre ese y 2026, la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario.')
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

	describe('what the question asked of it', () => {
		const MARKED = [...PLACE, '2026-06', 'marcar', 'algo']
		const note = (wrapper) => wrapper.find('.estadistica-fila__pedido').text().replace(/\s+/g, ' ')
		const marked = (wrapper, cells) => wrapper.findAll(cells).map((one) => one.text().replace(/;? .*$/, ''))
		const asking = (marcas, more = {}) => serve(() => ({ ...ROW, ...more, marcas: { cosas: [], faltan: [], edades: [], ...marcas } }))

		it('has no note with nothing asked', async () => {
			expect((await open()).find('.estadistica-fila__pedido').exists()).toBe(false)
		})

		it('says its figures on top, and has them in bold below', async () => {
			asking({ cosas: [[7, 8]] })
			const wrapper = await open(MARKED)
			expect(note(wrapper)).toBe('Lo que preguntaste. 0 a 4 años: 100 hombres y 0 mujeres.')
			expect(marked(wrapper, 'td.estadistica-edades__pedida')).toEqual(['100', '0'])
			expect(wrapper.find('th.estadistica-edades__pedida').text()).toBe('0 a 4 años')

			asking({ cosas: [[5, 13]] })
			const other = await open(MARKED)
			expect(note(other)).toBe('Lo que preguntaste. Total: 301 hombres. Gestantes: 5.')
			expect(other.find('.estadistica-fila__total--pedido').text()).toContain('301')
			expect(other.find('.estadistica-celdas__pedida').text()).toContain('Gestantes')
		})

		it('says both figures of what the form does not cross, and estimates nothing', async () => {
			asking({ cosas: [[9, 10], [13]] })
			expect(note(await open(MARKED))).toBe('El REM no cruza esos dos datos. Los cuenta en columnas separadas, y la app no estima lo que falta. 5 y más años: 201 hombres y 301 mujeres. Gestantes: 5.')
			asking({ cosas: [[9], [13], [11]] })
			expect(note(await open(MARKED))).toContain('El REM no cruza esos datos.')
		})

		it('says that the form has no such age, with the ones it has, and what it does not tell apart', async () => {
			asking({ faltan: ['12 a 13 anos'], edades: ['0 a 4 años', '5 y más años'] })
			expect(note(await open(MARKED))).toBe('Lo que preguntaste no está en esta fila. El formulario de 2026 no tiene en esta fila la edad «12 a 13 años». Las que tiene son: 0 a 4 años y 5 y más años.')
			asking({ faltan: ['mujeres'] })
			expect(note(await open(MARKED))).toBe('Lo que preguntaste. El formulario de 2026 no separa esta fila por sexo.')
			asking({ cosas: [[13]], faltan: ['12 anos', 'mujeres', '45.46'] })
			expect(note(await open(MARKED))).toBe('Lo que preguntaste. Gestantes: 5. El formulario de 2026 no separa esta fila por edad. El formulario de 2026 no separa esta fila por sexo. El formulario de 2026 no tiene en esta fila, con el mismo título, una columna que pediste.')
		})

		it('says a blank is one, and one person in the singular', async () => {
			asking({ cosas: [[7, 8]] }, { columnas: ROW.columnas.map((one) => one.columna === 7 ? column(7, one.niveles, [null, null, null, null]) : one.columna === 8 ? column(8, one.niveles, [null, null, null, 1]) : one) })
			expect(note(await open(MARKED))).toBe('Lo que preguntaste. 0 a 4 años: hombres, sin informar; 1 mujer.')
		})

		it('has the figures of the newest of several years, whose rows are in bold', async () => {
			asking({ cosas: [[7, 8]] })
			const wrapper = await open([...PLACE, 'comparar', '2025,2026', '06', '2026', 'marcar', 'algo'])
			expect(note(wrapper)).toBe('Lo que preguntaste. En junio de 2026, 0 a 4 años: 100 hombres y 0 mujeres.')
			expect(wrapper.findAll('.estadistica-celdas__pedida th').map((one) => one.text())).toEqual(['0 a 4 años', '0 a 4 años'])
		})

		it('says why what an address marks is not understood', async () => {
			serve(() => {
				throw refusal('La app no entiende qué marcar en esa fila.')
			})
			expect((await open(MARKED)).text()).toContain('La app no entiende qué marcar en esa fila.')
		})
	})

	describe('comparing years', () => {
		const JUNES = ['comparar', '2024,2025,2026', '06', '2026']
		const YEARS = [...PLACE, ...JUNES]
		const heads = (wrapper, name) => wrapper.find(`table[aria-label="${name}"]`).findAll('thead th').map((th) => th.text())
		/** How dark each cell of that table is, of its highest; undefined with no shade. */
		const shades = (wrapper, name) => wrapper.find(`table[aria-label="${name}"]`).findAll('td').map((td) => td.attributes('style')?.match(/--tono: ([\d.]+)/)?.[1])
		const pressed = (wrapper) => dates(wrapper).map((one) => one.attributes('aria-pressed') === 'true')

		it('goes from its sección to a row and back with the years, the cut and the column', async () => {
			const wrapper = await open(['P', 'P6', 'A.1', ...JUNES, '4'])
			await wrapper.findAll('.estadistica-seccion__fila').find((one) => one.text() === 'Total').trigger('click')
			expect(wrapper.emitted('open')).toEqual([[['P', 'P6', 'A.1', 'fila', '30', ...JUNES, '4']]])

			await wrapper.setProps({ place: ['P', 'P6', 'A.1', 'fila', '30', ...JUNES, '4'] })
			await flushPromises()
			expect(asked('fila')).toEqual([{ anio: 2026, serie: 'P', hoja: 'P6', seccion: 'A.1', fila: '30' }])
			expect(wrapper.find('.estadistica-consult__fuente').text()).toContain('30 de junio de cada año. Datos públicos DEIS.')
			expect(wrapper.find('.estadistica-consult__columnas').exists(), 'a row shows all its columns').toBe(false)
			await wrapper.find('.estadistica-consult__volver').trigger('click')
			expect(wrapper.emitted('open').at(-1)).toEqual([['P', 'P6', 'A.1', ...JUNES, '4']])
		})

		it('goes from a date to every year of the serie, and back to the newest one chosen', async () => {
			const wrapper = await open([...PLACE, '2025-06', '2026'])
			await button(wrapper, 'Comparar años').trigger('click')
			expect(wrapper.emitted('open')).toEqual([[YEARS]])
			get.mockClear()
			wrapper.unmount()
			const older = await open([...PLACE, 'comparar', '2024,2025', '06', '2026'])
			expect(asked('fila')[0], 'the form of the newest one').toEqual({ anio: 2025, serie: 'P', hoja: 'P6', seccion: 'A.1', fila: 'P6221000', de: 2026 })
			expect(asked('comparacion'), 'the row has every date already').toEqual([])
			await button(older, 'Una fecha').trigger('click')
			expect(older.emitted('open')).toEqual([[[...PLACE, '2025-06', '2026']]])
		})

		it('changes the years and the cut, and keeps the last year', async () => {
			const wrapper = await open(YEARS)
			await button(wrapper, '2024').trigger('click')
			expect(wrapper.emitted('open').at(-1)).toEqual([[...PLACE, 'comparar', '2025,2026', '06', '2026']])
			await wrapper.setProps({ place: [...PLACE, 'comparar', '2026', '06', '2026'] })
			await flushPromises()
			expect(heads(wrapper, 'Total por año')).toEqual(['Total', '2026'])
			const before = wrapper.emitted('open').length
			await button(wrapper, '2026').trigger('click')
			expect(wrapper.emitted('open')).toHaveLength(before)
		})

		it('has the totals by year with their change, and the rest, a year that does not compare grey in each', async () => {
			const wrapper = await open(YEARS)
			expect(heads(wrapper, 'Total por año')).toEqual(['Total', '2024', '2025', '2026', 'Cambio'])
			expect(rows(wrapper, 'Total por año')).toEqual([
				['Ambos sexos', 'no comparable', '1.440', '1.004', ''],
				['Hombres', 'no comparable', '400', '301', ''],
				['Mujeres', 'no comparable', '1.040', '703', ''],
			])
			expect(heads(wrapper, 'En esta misma fila')).toEqual(['En esta misma fila', '2024', '2025', '2026'])
			expect(rows(wrapper, 'En esta misma fila')).toEqual([['Gestantes', 'no comparable', '7', '5'], ['SENAME', 'no comparable', 'no comparable', '–']])
			for (const table of wrapper.findAll('.estadistica-celdas')) {
				expect(table.find('tbody tr td').classes()).toContain('estadistica-celdas__gris')
			}
			expect(wrapper.find('.estadistica-celdas__gris').attributes('title')).toBe('No se compara con 2024 ni antes: en el formulario de 2024 la fila dice «Personas con trastornos».')
			expect(wrapper.find('.estadistica-fila__otras').text()).toContain('En gris, un año que no se compara: en él, o en uno entre ese y 2026, la fila o la columna no existía o tenía otro texto, o la app no tiene el formulario.')

			await wrapper.setProps({ place: [...PLACE, 'comparar', '2025,2026', '06', '2026'] })
			await flushPromises()
			expect(rows(wrapper, 'Total por año').map((row) => row.at(-1))).toEqual(['−436', '−99', '−337'])
		})

		it('has the ages of each sex in a table of its own, each darker up to its highest figure, and one where the form has no sex', async () => {
			const wrapper = await open(YEARS)
			expect(wrapper.find('.estadistica-edades__barra').exists()).toBe(false)
			expect(heads(wrapper, 'Rango etario y sexo, hombres, por año')).toEqual(['Hombres', '2024', '2025', '2026'])
			expect(rows(wrapper, 'Rango etario y sexo, hombres, por año')).toEqual([['0 a 4 años', 'no comparable', '602', '100'], ['5 y más años', 'no comparable', '30', '201']])
			expect(rows(wrapper, 'Rango etario y sexo, mujeres, por año')).toEqual([['0 a 4 años', 'no comparable', '–', '0'], ['5 y más años', 'no comparable', '500', '301']])
			expect(rows(wrapper, 'Migrantes, por año')).toEqual([['Menor de 20 años', 'no comparable', '–', '8'], ['20 y más años', 'no comparable', '–', '4']])

			expect(shades(wrapper, 'Rango etario y sexo, hombres, por año').map((one) => one && Math.round(one * 602))).toEqual([undefined, 602, 100, undefined, 30, 201])
			expect(shades(wrapper, 'Rango etario y sexo, mujeres, por año'), 'neither a blank nor a 0 has one').toEqual([undefined, undefined, undefined, undefined, '1', '0.602'])
			expect(shades(wrapper, 'Total por año').filter(Boolean)).toEqual([])
		})

		it('says each age as a part of its total in every year, and only where every year has it', async () => {
			const wrapper = await open([...PLACE, 'comparar', '2024,2025,2026', '06', '2026'])
			expect(wrapper.findAll('[aria-label="Ver como"]')).toHaveLength(1)
			await button(wrapper, '% del total').trigger('click')
			expect(rows(wrapper, 'Rango etario y sexo, mujeres, por año')).toEqual([['0 a 4 años', 'no comparable', '–', '0,0 %'], ['5 y más años', 'no comparable', '48,1 %', '42,8 %']])
			expect(wrapper.find('.estadistica-edades').text()).toContain('Cada porcentaje es del total de su sexo.')

			serve(() => ({ ...ROW, columnas: ROW.columnas.map((one) => one.columna === 6 ? column(6, one.niveles, [null, null, null, 703]) : one) }))
			const without = await open(YEARS)
			expect(without.find('[aria-label="Ver como"]').exists(), '2025 has women and no total of them').toBe(false)
			serve(() => ({ ...ROW, columnas: ROW.columnas.map((one) => column(one.columna, one.niveles, CUTS.map(() => null))) }))
			expect((await open(YEARS)).find('[aria-label="Ver como"]').exists(), 'no year has a figure').toBe(false)
		})

		it('marks the years compared over their columns, where a press adds or takes away one of the same cut', async () => {
			const wrapper = await open([...PLACE, 'comparar', '2025,2026', '06', '2026'])
			expect(pressed(wrapper)).toEqual([false, false, true, true])
			expect(dates(wrapper).map((one) => one.find('.estadistica-fechas__marca').exists())).toEqual([false, false, true, true])
			expect(dates(wrapper).map((one) => one.attributes('disabled') === undefined)).toEqual([true, false, true, true])
			expect(wrapper.find('.estadistica-fechas').text()).toContain('Con ▼, los años que comparas.')
			await dates(wrapper)[0].trigger('click')
			expect(wrapper.emitted('open').at(-1)).toEqual([YEARS])
			await dates(wrapper)[3].trigger('click')
			expect(wrapper.emitted('open').at(-1)).toEqual([[...PLACE, 'comparar', '2025', '06', '2026']])
		})

		it('says in words which of the years compared had ages the form in use does not', async () => {
			serve(() => ({ ...ROW, otras_edades: [2018, 2024, 2025] }))
			const wrapper = await open([...PLACE, 'comparar', '2025,2026', '06', '2026'])
			expect(wrapper.find('.estadistica-fila__edades').text()).toContain('El formulario de 2025 tenía otras edades, que aquí no se muestran: las filas son las del formulario de 2026.')
			await wrapper.setProps({ place: YEARS })
			await flushPromises()
			expect(wrapper.find('.estadistica-fila__edades').text()).toContain('Los formularios de 2024 y 2025 tenían otras edades')
			await wrapper.setProps({ place: [...PLACE, '2026-06'] })
			await flushPromises()
			expect(wrapper.find('.estadistica-fila__edades').text()).not.toContain('otras edades')
		})

		it('tells a cell with no figure from one it cannot read and from one the form does not have', async () => {
			serve(() => ({ ...ROW, totales: [], grupos: [], otras: [4], columnas: [column(4, ['Consultas'], ['ilegible', null, 'sin_celda', 1004])] }))
			const wrapper = await open(YEARS)
			expect(wrapper.find('table[aria-label="Total por año"]').exists()).toBe(false)
			expect(rows(wrapper, 'En esta misma fila')).toEqual([['Consultas', '‡', '', '1.004']])
			expect(wrapper.find('.estadistica-fila__otras').text()).toContain('Donde dice ‡, el archivo del DEIS de ese año no permite saber la cifra.')
		})

		it('says that the newest year does not have the row, and keeps the years to choose others', async () => {
			serve(() => {
				throw refusal('Esa fila no está en la sección del formulario de 2026.')
			})
			const wrapper = await open(YEARS)
			expect(wrapper.text()).toContain('Esa fila no está en la sección del formulario de 2026.')
			expect(button(wrapper, '2026').attributes('aria-pressed')).toBe('true')
			expect(wrapper.find('.estadistica-fila').exists()).toBe(false)
		})
	})
})
