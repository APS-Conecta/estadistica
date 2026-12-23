import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import QueryBuilder from './QueryBuilder.vue'
import Visualization from './Visualization.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))

const OCS = '/ocs/v2.php/apps/estadistica/api/v1'

const ok = (data) => Promise.resolve({ data: { ocs: { meta: { status: 'ok' }, data } } })

/** GET fuentes (Sources::all): Serie A with 2025 whole and 2026 to August, and the register. */
const FUENTES = [
	{
		id: 'rem-a',
		nombre: 'REM Serie A',
		origen: 'datos públicos DEIS',
		fecha_corte: '2026-08',
		filas: 9,
		estado: 'ok',
		anios: [
			{ anio: 2026, fecha_corte: '2026-08', filas: 5, estado: 'ok', sin_descripcion: 0, etiquetas_de: 2026 },
			{ anio: 2025, fecha_corte: '2025-12', filas: 4, estado: 'ok', sin_descripcion: 0, etiquetas_de: 2025 },
		],
	},
	{ id: 'rem-p', nombre: 'REM Serie P', origen: 'datos públicos DEIS', fecha_corte: null, filas: 0, estado: 'sin datos', anios: [] },
	{ id: 'establecimientos', nombre: 'Establecimientos de salud (Base de Establecimientos)', origen: 'datos públicos DEIS', fecha_corte: '2025', filas: 3, estado: 'ok', anios: [] },
]

/**
 * Catalog::tree of `anio`: A03 with one sección, whose title the 2025 dictionary words differently,
 * and A01, whose second sección holds the controles.
 */
function catalogo(anio) {
	const seccion = anio === 2026 ? 'SECCIÓN A: EVALUACIONES' : 'SECCIÓN A. EVALUACIONES'
	return {
		anio,
		etiquetas_de: anio,
		diccionario: `DICCIONARIO SA_${anio}`,
		hojas: [{
			hoja: 'A03',
			titulo: 'REM-A03',
			secciones: [{
				seccion,
				columnas: [{ col: 'col08', etiqueta: '20-24' }, { col: 'col09', etiqueta: '25-29' }],
				prestaciones: [{ codigo: '02010420', etiqueta: 'Test' }],
			}],
		}, {
			hoja: 'A01',
			titulo: 'REM-A01',
			secciones: [{
				seccion: 'SECCIÓN A: CONSULTAS',
				columnas: [{ col: 'col01', etiqueta: 'Total' }],
				prestaciones: [{ codigo: '01010101', etiqueta: 'Consulta de morbilidad' }],
			}, {
				seccion: 'SECCIÓN B: CONTROLES',
				columnas: [{ col: 'col01', etiqueta: 'Total' }, { col: 'col02', etiqueta: 'Hombres' }],
				prestaciones: [
					{ codigo: '01080008', etiqueta: 'Control de salud del niño' },
					{ codigo: '01080011', etiqueta: 'Control de lactancia' },
				],
			}],
		}],
	}
}

const REGISTER = { tipos: [{ valor: 'CESFAM', establecimientos: 2 }], servicios: [{ valor: 'Servicio X', establecimientos: 3 }] }

function serve(fuentes = FUENTES) {
	axios.get.mockImplementation((url, { params } = {}) => {
		if (url === `${OCS}/fuentes`) {
			return ok(fuentes)
		}
		if (url === `${OCS}/fuentes/rem-a`) {
			return ok({ ...FUENTES[0], catalogo: catalogo(params.anio) })
		}
		if (url === `${OCS}/fuentes/establecimientos`) {
			return ok({ ...FUENTES[2], catalogo: REGISTER })
		}
		return Promise.reject(new Error(`unexpected GET ${url}`))
	})
}

/** The builder, once the fuentes and the catálogo have arrived. Visualization is stubbed: Visualization.test.js covers what it draws. */
async function builder(establishment = { deisCode: '900001', type: '', comunaCut: '', configured: true }) {
	const wrapper = mount(QueryBuilder, { props: { establishment }, global: { stubs: { Visualization: true } } })
	await flushPromises()
	return wrapper
}

/** The NcSelect a person finds by its label. */
function selectNamed(wrapper, label) {
	const found = wrapper.findAllComponents(NcSelect).find((select) => select.props('inputLabel') === label)
	if (found === undefined) {
		throw new Error(`no select labelled «${label}»`)
	}
	return found
}

/** Types into a select's search box and reads the options its dropdown (in document.body) lists. */
async function typeInto(select, text) {
	await select.find('input').trigger('focus')
	await select.find('input').setValue(text)
	await flushPromises()
	return [...document.body.querySelectorAll('.vs__dropdown-option')].map((option) => option.textContent.trim())
}

beforeEach(() => {
	axios.get.mockReset()
	axios.post.mockReset()
	serve()
})

describe('QueryBuilder — Datos → Filtrar → Resumir → Visualizar (a7, a22)', () => {
	it('posts the spec the four steps chose, with no chart type and no establishment in it', async () => {
		const wrapper = await builder()
		const vm = wrapper.vm

		// Filtrar: the only sección is taken with its hoja.
		vm.chooseHoja('A03')
		expect(vm.state.filtrar.seccion).toBe('SECCIÓN A: EVALUACIONES')
		vm.state.filtrar.columnas = ['col09', 'col08']
		// Resumir: by month and column.
		vm.state.resumir.agrupar = ['mes', 'columna']
		// Visualizar: lines.
		vm.state.visualizar.tipo = 'linea'

		axios.post.mockReturnValueOnce(ok({ series: { local: [], nacional: null, pares: null }, etiquetas: { local: '900001', pares: null, codigos: [] }, fuente: FUENTES[0] }))
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(`${OCS}/consultas`, {
			consulta: {
				fuente: 'rem-a',
				periodo: { desde: '2026-01', hasta: '2026-08' },
				filtros: { hoja: 'A03', seccion: 'SECCIÓN A: EVALUACIONES', columnas: ['col08', 'col09'] },
				agrupar: ['mes', 'columna'],
				metrica: 'suma',
			},
		})
		expect(wrapper.findComponent(Visualization).props('tipo')).toBe('linea')
		wrapper.unmount()
	})

	it('finds a prestación in the catálogo by its código or a word of its label, and choosing one picks its hoja and sección', async () => {
		const wrapper = await builder()
		const search = selectNamed(wrapper, 'Buscar una prestación')

		expect(await typeInto(search, '0108')).toStrictEqual([
			'Control de salud del niño (01080008) — A01',
			'Control de lactancia (01080011) — A01',
		])
		expect(await typeInto(search, 'nino')).toStrictEqual(['Control de salud del niño (01080008) — A01'])
		expect(await typeInto(search, 'lactancia')).toStrictEqual(['Control de lactancia (01080011) — A01'])

		document.body.querySelector('.vs__dropdown-option').click()
		await flushPromises()

		expect(selectNamed(wrapper, 'Hoja del REM').text()).toContain('A01 — REM-A01')
		expect(selectNamed(wrapper, 'Sección').text()).toContain('SECCIÓN B: CONTROLES')
		expect(selectNamed(wrapper, 'Prestaciones (vacío: todas las de la sección)').text()).toContain('Control de lactancia (01080011)')
		wrapper.unmount()
	})

	it('asks the same spec whether a prestación was found by the search or chosen step by step', async () => {
		const asked = async (choose) => {
			const wrapper = await builder()
			await choose(wrapper)
			wrapper.vm.state.filtrar.columnas = ['col02']
			axios.post.mockReturnValueOnce(ok({ series: { local: [], nacional: null, pares: null }, etiquetas: { local: '900001', pares: null, codigos: [] }, fuente: FUENTES[0] }))
			await wrapper.find('form').trigger('submit')
			await flushPromises()
			wrapper.unmount()
			return axios.post.mock.calls.at(-1)
		}

		const stepByStep = await asked(async ({ vm }) => {
			vm.chooseHoja('A01')
			vm.chooseSeccion('SECCIÓN B: CONTROLES')
			vm.state.filtrar.codigos = ['01080011']
		})
		const found = await asked(async (wrapper) => {
			await typeInto(selectNamed(wrapper, 'Buscar una prestación'), '01080011')
			document.body.querySelector('.vs__dropdown-option').click()
			await flushPromises()
		})

		expect(found).toStrictEqual(stepByStep)
		expect(found[1].consulta.filtros).toStrictEqual({ hoja: 'A01', seccion: 'SECCIÓN B: CONTROLES', codigos: ['01080011'], columnas: ['col02'] })
	})

	it('shows each fuente with its origen and fecha de corte, and the register', async () => {
		const wrapper = await builder()

		expect(wrapper.text()).toContain('REM Serie A')
		expect(wrapper.text()).toContain('datos públicos DEIS, 2025 a 2026, con cifras hasta agosto de 2026.')
		expect(wrapper.text()).toContain('datos públicos DEIS: todavía no hay cifras cargadas.')
		expect(wrapper.text()).toContain('Base de Establecimientos (datos públicos DEIS, 2025): 3 establecimientos')
		wrapper.unmount()

		serve(FUENTES.map((fuente) => fuente.id === 'establecimientos' ? { ...fuente, filas: 0 } : fuente))
		const empty = await builder()
		expect(empty.text()).toContain('Base de Establecimientos: todavía no se ha cargado.')
		empty.unmount()
	})

	it('offers no country, no pares and no choice of metric', async () => {
		const wrapper = await builder()

		for (const gone of ['Comparar con', 'Todo el país', 'Pares:', 'Métrica', 'Promedio por establecimiento', 'se eligen los pares']) {
			expect(wrapper.text()).not.toContain(gone)
		}
		expect(wrapper.findAllComponents(NcSelect).map((select) => select.props('inputLabel'))).not.toContain('Tipo de establecimiento')
		wrapper.unmount()
	})

	it('offers no trait to group by once a fuente is chosen', async () => {
		const wrapper = await builder()
		wrapper.vm.state.resumir.agrupar = ['mes', 'comuna']
		wrapper.vm.chooseFuente('rem-a')
		await flushPromises()

		expect(wrapper.vm.state.resumir.agrupar).toStrictEqual(['mes'])
		expect(selectNamed(wrapper, 'Agrupar por (hasta 2)').props('options').map((option) => option.label))
			.toStrictEqual(['Año', 'Mes', 'Prestación', 'Columna'])
		wrapper.unmount()
	})

	it('without a configured establishment says what is missing and asks nothing', async () => {
		const wrapper = await builder({ deisCode: '', type: '', comunaCut: '', configured: false })
		wrapper.vm.chooseHoja('A03')
		wrapper.vm.state.filtrar.columnas = ['col08']
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(wrapper.text()).toContain('Falta configurar el establecimiento de esta instalación')
		expect(axios.post).not.toHaveBeenCalled()
		wrapper.unmount()
	})

	it('reads the catálogo of the periodo\'s last year, and lets go of a sección that year words differently', async () => {
		const wrapper = await builder()
		expect(axios.get).toHaveBeenCalledWith(`${OCS}/fuentes/rem-a`, { params: { anio: 2026 } })

		wrapper.vm.chooseHoja('A03')
		wrapper.vm.state.filtrar.columnas = ['col08']
		wrapper.vm.choosePeriod('hasta', '2025-12')
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith(`${OCS}/fuentes/rem-a`, { params: { anio: 2025 } })
		expect(wrapper.vm.state.filtrar).toMatchObject({ hoja: 'A03', seccion: null, columnas: [] })
		expect(wrapper.vm.reason).toBe('El periodo termina antes de empezar.')
		wrapper.unmount()
	})

	it('keeps the catálogo of the last choice when an earlier one answers late', async () => {
		const wrapper = await builder()
		let late
		axios.get.mockReturnValueOnce(new Promise((resolve) => {
			late = resolve
		}))
		wrapper.vm.choosePeriod('hasta', '2025-12')
		wrapper.vm.choosePeriod('hasta', '2024-12')
		await flushPromises()
		expect(wrapper.vm.catalogo.anio).toBe(2024)

		late({ data: { ocs: { meta: { status: 'ok' }, data: { ...FUENTES[0], catalogo: catalogo(2025) } } } })
		await flushPromises()

		expect(wrapper.vm.catalogo.anio).toBe(2024)
		wrapper.unmount()
	})

	it('replaces the last answer with the server\'s Spanish refusal', async () => {
		const wrapper = await builder()
		wrapper.vm.chooseHoja('A03')
		wrapper.vm.state.filtrar.columnas = ['col08']
		axios.post.mockReturnValueOnce(ok({ series: { local: [], nacional: null, pares: null }, etiquetas: { local: '900001', pares: null, codigos: [] }, fuente: FUENTES[0] }))
		await wrapper.vm.ask()
		await flushPromises()
		expect(wrapper.findComponent(Visualization).exists()).toBe(true)

		axios.post.mockRejectedValueOnce({
			message: 'Request failed with status code 422',
			response: { status: 422, data: { ocs: { meta: { status: 'failure' }, data: { message: 'La consulta tardó más de 10 s y se canceló.' } } } },
		})
		await wrapper.vm.ask()
		await flushPromises()

		expect(wrapper.text()).toContain('La consulta tardó más de 10 s y se canceló.')
		expect(wrapper.findComponent(Visualization).exists()).toBe(false)
		wrapper.unmount()
	})

	it('saves the answer on screen as a pregunta, warning it is visible to all the staff (a8, a22)', async () => {
		const wrapper = await builder()
		wrapper.vm.chooseHoja('A03')
		wrapper.vm.state.filtrar.columnas = ['col08']
		axios.post.mockReturnValueOnce(ok({ series: { local: [], nacional: null, pares: null }, etiquetas: { local: '900001', pares: null, codigos: [] }, fuente: FUENTES[0] }))
		await wrapper.vm.ask()
		await flushPromises()
		const asked = axios.post.mock.calls[0][1].consulta
		expect(wrapper.text()).toContain('Lo que guardes queda visible para todo el personal.')

		// What was asked is saved, even if a step changed since.
		wrapper.vm.state.filtrar.columnas = ['col09']
		wrapper.vm.state.visualizar.tipo = 'tabla'
		await wrapper.find('form.estadistica-builder__save input[type="text"]').setValue('Evaluaciones de 20 a 24 años')
		axios.post.mockImplementationOnce((url, body) => ok({ id: 5, titulo: body.titulo, consulta: body.consulta, tipo: body.tipo }))
		await wrapper.find('form.estadistica-builder__save').trigger('submit')
		await flushPromises()

		expect(axios.post).toHaveBeenLastCalledWith(`${OCS}/preguntas`, { titulo: 'Evaluaciones de 20 a 24 años', consulta: asked, tipo: 'tabla' })
		expect(asked.filtros.columnas).toStrictEqual(['col08'])
		expect(wrapper.text()).toContain('«Evaluaciones de 20 a 24 años» quedó guardada en Preguntas.')
		wrapper.unmount()
	})

	it('says there are no REM figures yet when none is loaded', async () => {
		serve(FUENTES.map((fuente) => ({ ...fuente, filas: 0, anios: [] })))
		const wrapper = await builder()

		expect(wrapper.text()).toContain('Todavía no hay cifras REM')
		expect(axios.post).not.toHaveBeenCalled()
		wrapper.unmount()
	})
})
