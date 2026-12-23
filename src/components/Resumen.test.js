import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import Resumen from './Resumen.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))

const RESUMEN = '/ocs/v2.php/apps/estadistica/api/v1/resumen'

const ok = (data) => Promise.resolve({ data: { ocs: { meta: { status: 'ok' }, data } } })

function refused(status, message) {
	return Promise.reject(Object.assign(new Error(`HTTP ${status}`), {
		response: { status, data: { ocs: { meta: { status: 'failure' }, data: message === undefined ? [] : { message } } } },
	}))
}

function meta(codigo, fields) {
	return {
		codigo,
		nombre: `La meta ${codigo}`,
		indicador: 'Un indicador',
		meta_nacional: 90,
		meta_comprometida: null,
		manual: false,
		estado: null,
		mes: null,
		datos_al: null,
		numerador: null,
		denominador: null,
		porcentaje: null,
		cumple: null,
		historico: [],
		origen: null,
		fecha_corte: null,
		meta_minima: null,
		...fields,
	}
}

/** GET resumen for 900001: cumple against a commitment, misses the nacional, a Serie P figure older than its month, both estados (II has counted its numerador), sin informar and Meta VIII. */
function answer() {
	return {
		anio: 2026,
		nombre: 'Metas Sanitarias 2026',
		referencia: 'MINSAL, Orientaciones Técnicas Metas Sanitarias 2026, Anexo 3.',
		establecimiento: '900001',
		metas: [
			meta('I', {
				nombre: 'Recuperación del desarrollo psicomotor',
				meta_comprometida: 50,
				mes: '2026-10',
				datos_al: '2026-10',
				numerador: 7,
				denominador: 12,
				porcentaje: 58.33,
				cumple: true,
				origen: 'datos públicos DEIS',
				fecha_corte: '2026-11',
			}),
			meta('V', { meta_nacional: 45, mes: '2026-06', datos_al: '2026-06', numerador: 1287, denominador: 3500.5, porcentaje: 36.77, cumple: false, origen: 'datos públicos DEIS', fecha_corte: '2026-11' }),
			meta('VII', { meta_nacional: 55, mes: '2026-11', datos_al: '2026-06', numerador: 30, denominador: 60, porcentaje: 50, cumple: false }),
			meta('II', { estado: 'falta el denominador oficial de 2026', historico: [year(2026, [[40, null, null], [140, null, null], [null, null, null]])] }),
			meta('IV.A', { estado: 'falta el denominador oficial de 2026' }),
			meta('VI'),
			meta('VIII', { manual: true, meta_nacional: 100, porcentaje: 100, cumple: true }),
		],
		nota: null,
	}
}

/** GET planillas of June 2026: Serie A read, P and BM not. */
function planillas() {
	const cell = (mes, estado) => ({ mes, estado })
	return { anio: 2026, mes: 6, series: [
		{ serie: 'A', meses: [cell(5, 'leida'), cell(6, 'leida')] },
		{ serie: 'P', meses: [cell(6, 'falta'), cell(12, null)] },
		{ serie: 'BM', meses: [cell(6, 'rechazada')] },
	] }
}

async function shown(response = ok(answer()), options = {}) {
	// GET resumen is asked first, then GET planillas.
	axios.get.mockReturnValueOnce(response).mockReturnValueOnce(ok(planillas()))
	const wrapper = mount(Resumen, options)
	await flushPromises()
	return wrapper
}

/** A judged or waiting meta's row, by its código: its name starts «I. ». */
const row = (wrapper, codigo) => wrapper.findAll('.estadistica-resumen__meta').find((li) => li.text().startsWith(`${codigo}. `))

/** A section's heading and the códigos of its rows, in the order shown. */
const sections = (wrapper) => wrapper.findAll('.estadistica-resumen__grupo').map((section) => [section.find('h3').text(), section.findAll('.estadistica-resumen__meta').map((li) => li.text().split('. ')[0])])

/** The counts at the top, as read. */
const counts = (wrapper) => wrapper.findAll('.estadistica-resumen__cuentas li').map((li) => li.text().replace(/\s+/g, ' '))

/** A row's name, which opens its detail. */
const title = (wrapper, codigo) => row(wrapper, codigo).find('button')

beforeEach(() => {
	axios.get.mockReset()
})

describe('Resumen — what is below, above and missing (#196)', () => {
	it('counts no planillas when GET planillas fails', async () => {
		axios.get.mockReturnValueOnce(ok(answer())).mockReturnValueOnce(refused(500))
		const wrapper = mount(Resumen)
		await flushPromises()

		expect(counts(wrapper)).toEqual(['2 bajo la meta', '2 sobre la meta', '3 esperan un dato'])
		wrapper.unmount()
	})

	it('counts the metas below, above and waiting, and the planillas of the month read', async () => {
		const wrapper = await shown()

		expect(axios.get).toHaveBeenCalledTimes(2)
		expect(axios.get).toHaveBeenNthCalledWith(1, RESUMEN, { params: {} })
		expect(wrapper.find('h2').text()).toBe('Metas Sanitarias 2026')
		expect(counts(wrapper)).toEqual(['2 bajo la meta', '2 sobre la meta', '3 esperan un dato', '1 de 3 planillas de junio de 2026 leídas'])
		wrapper.unmount()
	})

	it('lists the metas by distance to their goal, the furthest first, then the ones waiting', async () => {
		const data = answer()
		// Meta VII, served after V, is further from its goal: 30 points against V's 8,2.
		Object.assign(data.metas[2], { porcentaje: 25, numerador: 15 })
		const wrapper = await shown(ok(data))

		expect(sections(wrapper)).toEqual([
			['Bajo la meta', ['VII', 'V']],
			['Sobre la meta', ['VIII', 'I']],
			['Esperan un dato', ['II', 'IV.A', 'VI']],
		])
		wrapper.unmount()
	})

	it('writes each judged meta with its percentage, a bar and the people missing', async () => {
		const wrapper = await shown()

		expect(row(wrapper, 'V').text()).toContain('36,8 %')
		expect(row(wrapper, 'V').text()).toContain('Faltan 289 personas para llegar a la meta nacional (45 %).')
		expect(row(wrapper, 'I').text()).toContain('Alcanzada: llega a la meta comprometida (50 %).')
		const meter = row(wrapper, 'I').find('[role="meter"]')
		expect(meter.attributes('aria-valuetext')).toBe('58,3 %; meta comprometida 50 %')
		wrapper.unmount()

		const data = answer()
		Object.assign(data.metas[1], { numerador: 1575, denominador: 3501 })
		Object.assign(data.metas[6], { porcentaje: 80, cumple: false })
		const short = await shown(ok(data))
		expect(row(short, 'V').text()).toContain('Falta 1 persona para llegar a la meta nacional (45 %).')
		expect(row(short, 'VIII').text()).toContain('Bajo la meta nacional (100 %).')
		short.unmount()
	})

	it('says which figure each waiting meta lacks and its people, never a percentage', async () => {
		const data = answer()
		data.metas.push(
			meta('III', { historico: [year(2026, [[null, 40, null]])] }),
			meta('IX', { historico: [year(2026, [[1, null, null]])] }),
			meta('X', { historico: [year(2026, [[null, 4, null], [1, null, null]])] }),
			meta('XI', { historico: [year(2026, [[6, 0, null], [null, 0, null]])] }),
		)
		Object.assign(data.metas[6], { porcentaje: null, cumple: null })
		const wrapper = await shown(ok(data))

		expect(row(wrapper, 'II').text()).toContain('Falta el denominador oficial de 2026.')
		expect(row(wrapper, 'II').text()).toContain('140 personas ya contadas.')
		expect(row(wrapper, 'IV.A').text()).not.toContain('personas')
		expect(row(wrapper, 'VI').text()).toContain('Faltan el numerador y el denominador.')
		expect(row(wrapper, 'III').text()).toContain('Falta el numerador.')
		expect(row(wrapper, 'IX').text()).toContain('Falta el denominador.')
		expect(row(wrapper, 'IX').text()).toContain('1 persona ya contada.')
		expect(row(wrapper, 'X').text()).toContain('Falta el denominador.')
		expect(row(wrapper, 'XI').text()).toContain('El denominador es 0.')
		expect(row(wrapper, 'XI').text()).toContain('6 personas ya contadas.')
		expect(row(wrapper, 'VIII').text()).toContain('Falta el cumplimiento que informa quien administra Estadística.')
		for (const codigo of ['II', 'III', 'IV.A', 'VI', 'VIII', 'IX', 'X', 'XI']) {
			expect(row(wrapper, codigo).text(), `Meta ${codigo}`).not.toContain('%')
			expect(row(wrapper, codigo).find('[role="meter"]').exists(), `Meta ${codigo}`).toBe(false)
		}
		wrapper.unmount()
	})

	it('draws an evolution per meta with figures, in percentages or else in people', async () => {
		const data = withHistorico()
		data.metas[3].historico = [year(2026, [[40, null, null]])]
		const wrapper = await shown(ok(data))

		const charts = wrapper.findAll('.estadistica-resumen__evolucion > div')
		expect(charts.map((chart) => chart.find('h4').text().split('. ')[0])).toEqual(['I', 'II'])
		expect(charts[0].find('figure').text()).toContain('Meta comprometida (50 %)')
		expect(charts[1].find('figure').text()).not.toContain('%')
		wrapper.unmount()
	})

	it('says once for the page up to which month each REM series has data, Serie P as its corte', async () => {
		const wrapper = await shown(ok(withSources()))

		expect(wrapper.text()).toContain('REM Serie A: datos a octubre de 2026 · REM Serie P: corte de junio de 2026')
		wrapper.unmount()
	})

	it('says when the figures are of an earlier year than the metas, and that there are none yet', async () => {
		const earlier = await shown(ok({ ...withHistorico(), anio: 2027 }))
		expect(earlier.text()).toContain('Las Metas Sanitarias 2027 se calculan con las cifras de 2026, hasta que se lean planillas de 2027.')
		earlier.unmount()

		const none = await shown(ok({ ...answer(), anio: 2027, nombre: 'Metas Sanitarias 2027', metas: [meta('I'), meta('VIII', { manual: true, meta_nacional: 100 })] }))
		expect(none.find('h2 + p').text()).toBe('Metas Sanitarias 2027: sin cifras todavía')
		expect(none.text()).not.toContain('se calculan con')
		expect(counts(none)).toEqual(['0 bajo la meta', '0 sobre la meta', '2 esperan un dato', '1 de 3 planillas de junio de 2026 leídas'])
		expect(sections(none)).toEqual([['Esperan un dato', ['I', 'VIII']]])
		expect(none.find('.estadistica-resumen__evolucion').exists()).toBe(false)
		none.unmount()
	})

	it('writes one meta waiting in the singular', async () => {
		const wrapper = await shown(ok({ ...answer(), metas: [meta('I')] }))

		expect(counts(wrapper)).toEqual(['0 bajo la meta', '0 sobre la meta', '1 espera un dato', '1 de 3 planillas de junio de 2026 leídas'])
		wrapper.unmount()
	})

	it('says when no metas are loaded, and a failure in the API\'s own words', async () => {
		const missing = await shown(refused(404))
		expect(missing.text()).toContain('Todavía no hay Metas Sanitarias cargadas.')
		missing.unmount()

		const failed = await shown(refused(422, 'La consulta tardó más de 10 s y se canceló.'))
		expect(failed.findComponent({ name: 'NcNoteCard' }).props('type')).toBe('error')
		expect(failed.text()).toContain('La consulta tardó más de 10 s y se canceló.')
		failed.unmount()
	})
})

/** One year of a histórico: each month's [numerador, denominador, porcentaje], null where sin informar. */
function year(anio, figures, fields = {}) {
	return {
		anio,
		estado: null,
		cierre: null,
		meses: figures.map(([numerador, denominador, porcentaje], i) => ({ mes: `${anio}-${String(i + 1).padStart(2, '0')}`, numerador, denominador, porcentaje })),
		...fields,
	}
}

/** Meta I's histórico: 2024 does not compare, 2025 is whole with its cierre, 2026 runs to October with February sin informar. */
function withHistorico() {
	const resumen = answer()
	resumen.metas[0].historico = [
		year(2024, [], { estado: 'sin datos comparables' }),
		year(2025, Array.from({ length: 12 }, (_, i) => [i + 1, 10, (i + 1) * 10]), { cierre: 120 }),
		year(2026, [[1, 4, 25], [null, null, null], [3, 6, 50], ...Array.from({ length: 7 }, () => [7, 12, 58.33])]),
	]
	return resumen
}

/** A código as that year's diccionario labels it (QueryExecutor's Etiqueta). */
function etiqueta(codigo, prestacion, fields) {
	return {
		codigo,
		hoja: 'A03',
		seccion: 'SECCIÓN C: EVALUACIÓN DEL DESARROLLO PSICOMOTOR',
		prestacion,
		columnas: { col08: '7 a 11 meses', col09: '12 a 17 meses' },
		nota: null,
		...fields,
	}
}

/** Meta I's ruta moved onto `anio`, its first código labelled `prestacion` by that year's diccionario. */
function rutaI(anio, prestacion) {
	return {
		numerador: {
			fuente: 'rem-a',
			nombre: 'REM Serie A',
			desde: `${anio}-01`,
			hasta: `${anio}-12`,
			restar: [],
			// A código no diccionario names: «sin descripción», and no hoja.
			sumar: [[etiqueta('02010420', prestacion), { codigo: '09000001', hoja: '', seccion: '', prestacion: 'sin descripción', columnas: { col08: 'sin descripción' }, nota: null }]],
		},
		denominador: {
			fuente: 'rem-a',
			nombre: 'REM Serie A',
			desde: `${anio - 1}-10`,
			hasta: `${anio}-09`,
			sumar: [[etiqueta('02010321', 'Con rezago'), etiqueta('02010322', 'Con riesgo', { columnas: { col10: '18 a 23 meses' } })]],
			restar: [[etiqueta('03500331', 'Trasladados', { hoja: 'A05', seccion: 'SECCIÓN B: EGRESOS', nota: 'etiqueta de 2027' })]],
		},
	}
}

/** withHistorico() with its sources: each month's origen, each year's ruta (2025's diccionario writes capitals), and Meta V over FONASA's inscritos. */
function withSources() {
	const resumen = withHistorico()
	const [i, v] = resumen.metas
	for (const one of i.historico) {
		one.ruta = rutaI(one.anio, one.anio === 2025 ? 'RECUPERADOS' : 'Recuperados')
		one.meses.forEach((mes) => Object.assign(mes, { origen: 'datos públicos DEIS', fecha_corte: one.anio === 2025 ? '2025-12' : '2026-11' }))
	}
	v.historico = [year(2026, [], {
		meses: [{ mes: '2026-06', numerador: 1287, denominador: 3500.5, porcentaje: 36.77, origen: 'datos públicos DEIS', fecha_corte: '2026-11' }],
		ruta: {
			numerador: { fuente: 'rem-p', nombre: 'REM Serie P', desde: '2026-01', hasta: '2026-12', sumar: [[etiqueta('P4150602', 'Con HbA1c bajo 7 %', { hoja: 'P4', seccion: 'SECCIÓN B: METAS', columnas: { col01: 'Total' } })]], restar: [] },
			denominador: { fuente: 'piv', nombre: 'Población inscrita validada (FONASA)', desde: null, hasta: null, sumar: [], restar: [] },
		},
	})]
	return resumen
}

describe('Resumen — a meta\'s detail beside the rows: Avance, Por mes and Cálculo (#86, #195)', () => {
	// The panel is its own chunk. Compiling it on the first click can take longer than vi.waitFor's 1 s on a loaded
	// host, so it is loaded once here: the waits below then cover only the click and the render.
	beforeAll(() => import('./DetailSidebar.vue'))

	beforeEach(() => {
		// NcContent's root, where the app sidebar sits beside the content.
		document.body.innerHTML = '<div id="content-vue"><div id="resumen"></div></div>'
	})

	const mounted = (resumen = withSources()) => shown(ok(resumen), { attachTo: '#resumen' })

	const panel = (wrapper) => wrapper.findComponent(NcAppSidebar)

	/** The panel's selected tab, by its name, and the content it shows. */
	const selected = (wrapper) => panel(wrapper).find('[role="tab"][aria-selected="true"]').text()
	const showing = (wrapper) => panel(wrapper).findAll('[role="tabpanel"]').find((tab) => tab.attributes('aria-hidden') !== 'true')

	const opened = async (wrapper, button) => {
		button.element.focus()
		await button.trigger('click')
		// The panel is its own chunk, fetched on the first click.
		await vi.waitFor(() => expect(panel(wrapper).exists()).toBe(true))
		await flushPromises()
		return panel(wrapper)
	}

	/** Opens a meta's panel from its row, then presses a tab. */
	const onTab = async (wrapper, codigo, name) => {
		await opened(wrapper, title(wrapper, codigo))
		await panel(wrapper).findAll('[role="tab"]').find((tab) => tab.text() === name).trigger('click')
	}

	it('opens on Avance from a row\'s name, in the app sidebar beside the content, with the figure and the status', async () => {
		const wrapper = await mounted()

		const sidebar = await opened(wrapper, title(wrapper, 'I'))
		expect(sidebar.element.parentElement.id).toBe('content-vue')
		expect(sidebar.props('name')).toBe('Meta I 2026')
		expect(selected(wrapper)).toBe('Avance')
		const text = showing(wrapper).text().replace(/\s+/g, ' ')
		expect(text).toContain('58,3 % 7 de 12')
		expect(text).toContain('Cumple')
		expect(showing(wrapper).find('svg[role="img"]').attributes('aria-label')).toBe('Meta I por mes y año; sus valores están en «Por mes».')
		wrapper.unmount()
	})

	it('writes in Por mes every month with its source, and Cálculo names the REM sheet, never its códigos', async () => {
		const wrapper = await mounted()

		await onTab(wrapper, 'I', 'Por mes')
		const rows = showing(wrapper).findAll('tbody tr').map((row) => row.findAll('th, td').map((cell) => cell.text()))
		expect(rows[0]).toEqual(['octubre de 2026', '58,3 % (7 de 12)', 'datos públicos DEIS, con cifras hasta noviembre de 2026'])

		await panel(wrapper).findAll('[role="tab"]').find((tab) => tab.text() === 'Cálculo').trigger('click')
		const text = showing(wrapper).text()
		expect(text).toContain('Se cuenta en el REM A03.')
		expect(text).toContain('Se cuenta en el REM A03, A05.')
		expect(text).toContain('Referencia: MINSAL, Orientaciones Técnicas Metas Sanitarias 2026, Anexo 3.')
		expect(text).not.toMatch(/02010420|casilla|c[oó]digo/i)

		await onTab(wrapper, 'V', 'Cálculo')
		expect(showing(wrapper).text()).toContain('Se cuenta en el REM P4.')
		expect(showing(wrapper).text(), 'a denominador not counted in the REM').toContain('Población inscrita validada (FONASA).')
		await onTab(wrapper, 'VIII', 'Cálculo')
		expect(showing(wrapper).text()).toContain('Lo informa quien administra Estadística: no se cuenta en el REM.')
		wrapper.unmount()
	})

	it('says a month a planilla covers came from it, with the day its file was saved (docs/adr/0010)', async () => {
		const resumen = withSources()
		Object.assign(resumen.metas[0].historico[2].meses[9], { origen: 'planilla del establecimiento', fecha_corte: '2026-11-09' })
		const wrapper = await mounted(resumen)

		await onTab(wrapper, 'I', 'Por mes')
		const october = showing(wrapper).findAll('tbody tr')[0].findAll('th, td').map((cell) => cell.text())
		expect(october[0]).toBe('octubre de 2026')
		expect(october[2]).toBe('planilla del establecimiento, guardada el 9 de noviembre de 2026')
		wrapper.unmount()
	})

	it('charts one line per comparable year, says why a year does not compare, and Por mes holds every charted value', async () => {
		const wrapper = await mounted(withHistorico())
		await opened(wrapper, title(wrapper, 'I'))

		expect(showing(wrapper).text()).toContain('2024: sin datos comparables.')
		const chart = showing(wrapper).find('figure')
		expect(chart.findAll('li').map((key) => key.text())).toEqual(['2025', '2026 (más reciente)', 'Meta comprometida (50 %)'])
		expect(chart.findAll('svg[role="img"] text').map((label) => label.text())).toContain('Meta comprometida 50 %')

		// What is drawn: 2024 draws no line, and 2026's February, sin informar, is a gap, never a 0 (docs/adr/0009).
		const lines = chart.find('svg[role="img"]').findAll('g').filter((group) => !group.classes('estadistica-chart__grid'))
		expect(lines.map((line) => line.classes()), '2025 and 2026, in legend order').toEqual([['estadistica-chart__line--context'], ['estadistica-chart__line--emphasis']])
		const [context, newest] = lines
		expect(context.findAll('path')).toHaveLength(1)
		// Each month's x, read off 2025's twelve dots, so the test holds at any width.
		const xs = context.findAll('circle').map((dot) => Number(dot.attributes('cx')))
		expect(xs).toHaveLength(12)
		const paths = newest.findAll('path')
		expect(paths, 'January alone is a dot, March to October one line').toHaveLength(1)
		const vertices = paths[0].attributes('d').match(/[ML][^ML]+/g).map((step) => [step[0], ...step.slice(1).trim().split(' ').map(Number)])
		expect(vertices.map(([command]) => command).join('')).toBe('MLLLLLLL')
		vertices.forEach(([, x], k) => expect(x, `vertex ${k} at month ${k + 3}`).toBeCloseTo(xs[k + 2], 1))
		const dots = newest.findAll('circle').map((dot) => [Number(dot.attributes('cx')), Number(dot.attributes('cy'))])
		expect(dots.map(([x]) => x), 'no dot at February, November or December').toEqual(xs.filter((_, i) => ![1, 10, 11].includes(i)))
		const [january] = dots
		expect(vertices.some(([, x, y]) => Math.abs(x - january[0]) < 0.1 && Math.abs(y - january[1]) < 0.1), 'January is on no path').toBe(false)
		const rows = panel(wrapper).find('table').findAll('tbody tr').map((row) => row.findAll('th, td').map((cell) => cell.text()))
		// 12 months of 2025 and 10 of 2026, the newest first; December 2025 is its cierre.
		expect(rows).toHaveLength(22)
		expect(rows.map(([month]) => month).slice(9, 11)).toEqual(['enero de 2026', 'diciembre de 2025'])
		expect(rows[8].slice(0, 2)).toEqual(['febrero de 2026', 'sin informar'])
		expect(rows[10].slice(0, 2)).toEqual(['diciembre de 2025', '120 % (12 de 10)'])

		const plot = showing(wrapper).find('svg[role="img"]')
		await plot.trigger('focus')
		const byMonth = new Map(rows.map(([month, value]) => [month, value.split(' (')[0]]))
		const names = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']
		for (let month = 11; month >= 0; month--) {
			const charted = showing(wrapper).findAll('[aria-live="polite"] span strong').map((value) => value.text()).slice(0, 2)
			charted.forEach((value, line) => {
				const said = byMonth.get(`${names[month]} de ${2025 + line}`)
				// The fixture's 2026 stops at October: November and December have no row.
				const absent = line === 1 && month >= 10 ? [undefined] : []
				expect(value === '—' ? ['sin informar', ...absent] : [value], `${names[month]} ${2025 + line}`).toContain(said)
			})
			await plot.trigger('keydown', { key: 'ArrowLeft' })
		}
		wrapper.unmount()
	})

	it('closes with Escape or its close button and gives the focus back to the button that opened it, each opening a panel of its own', async () => {
		const wrapper = await mounted()
		const charted = wrapper.find('.estadistica-resumen__evolucion h4 button')

		const first = await opened(wrapper, title(wrapper, 'V'))
		for (const [button, close] of [[title(wrapper, 'I'), 'Escape'], [charted, 'button'], [title(wrapper, 'IV.A'), 'button']]) {
			expect(button.element.tagName).toBe('BUTTON')
			await opened(wrapper, button)
			expect(first.exists(), 'each opening opens a panel of its own').toBe(false)
			expect(panel(wrapper).element.contains(document.activeElement), 'the focus moves into the panel').toBe(true)
			if (close === 'Escape') {
				await panel(wrapper).find('aside').trigger('keydown', { key: 'Escape' })
			} else {
				await panel(wrapper).find('.app-sidebar__close').trigger('click')
			}
			await flushPromises()

			expect(panel(wrapper).exists(), `${close} closes the panel`).toBe(false)
			expect(document.activeElement, `the focus is back on «${button.text()}»`).toBe(button.element)
		}
		wrapper.unmount()
	})

	it('opens from a press anywhere on a row, a meta with no histórico on «Todavía no hay cifras»', async () => {
		const wrapper = await mounted()

		row(wrapper, 'IV.A').element.click()
		await vi.waitFor(() => expect(panel(wrapper).exists()).toBe(true))
		await flushPromises()
		expect(panel(wrapper).props('name')).toBe('Meta IV.A 2026')
		expect(showing(wrapper).text()).toContain('Todavía no hay cifras')
		expect(showing(wrapper).text()).toContain('Falta el denominador oficial')
		expect(showing(wrapper).find('svg[role="img"]').exists()).toBe(false)
		await panel(wrapper).findAll('[role="tab"]').find((tab) => tab.text() === 'Cálculo').trigger('click')
		expect(selected(wrapper)).toBe('Cálculo')
		expect(showing(wrapper).text()).toContain('Referencia:')
		wrapper.unmount()
	})
})
