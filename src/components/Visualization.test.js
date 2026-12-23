import { mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import MetricChart from './MetricChart.vue'
import Visualization from './Visualization.vue'
import { MAX_PANELS } from '../charts.js'

vi.mock('@nextcloud/axios', () => ({ default: {} }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => url }))

const point = (grupo, valor, informantes = 1) => ({ grupo, valor, informantes })

const CODIGO = { codigo: '02010420', hoja: 'A03', seccion: 'SECCIÓN A', prestacion: 'Evaluación', columnas: { col08: '20-24' }, nota: null }

/** QueryExecutor::response, with the series and labels given. */
function answer({ series = {}, etiquetas = {}, fuente = {} } = {}) {
	return {
		series: { local: null, nacional: null, pares: null, ...series },
		etiquetas: { local: '900001', pares: null, codigos: [CODIGO], ...etiquetas },
		fuente: { nombre: 'REM Serie A', origen: 'datos públicos DEIS', fecha_corte: '2026-08', estado: 'ok', ...fuente },
	}
}

const MONTHS = { local: [point(['2026-01'], 2), point(['2026-02'], 4)] }

function shown(props) {
	return mount(Visualization, { props: { spec: { agrupar: ['mes'], metrica: 'suma' }, tipo: 'barra', ...props } })
}

describe('Visualization — one answer, drawn and told', () => {
	it('draws a panel, tabulates it, and says where the figures come from', () => {
		const wrapper = shown({ answer: answer({ series: MONTHS }) })

		expect(wrapper.findAll('.estadistica-chart')).toHaveLength(1)
		expect(wrapper.findAll('tbody tr')).toHaveLength(2)
		expect(wrapper.text()).toContain('Fuente: REM Serie A, datos públicos DEIS, con cifras hasta agosto de 2026.')
		expect(wrapper.text()).toContain('Suma de lo informado.')
		expect(wrapper.text()).toContain('Tu establecimiento es el de código DEIS 900001')
		expect(wrapper.text()).toContain('Qué se contó: 1 prestación')
		wrapper.unmount()
	})

	it('shows only the table for a tabla, and draws nothing', () => {
		const wrapper = shown({ answer: answer({ series: MONTHS }), tipo: 'tabla' })

		expect(wrapper.findAll('.estadistica-chart')).toHaveLength(0)
		expect(wrapper.findAll('tbody tr')).toHaveLength(2)
		wrapper.unmount()
	})

	it('says there are no figures instead of drawing an empty chart', () => {
		const wrapper = shown({ answer: answer({ series: { local: [] } }) })

		expect(wrapper.findAll('.estadistica-chart')).toHaveLength(0)
		expect(wrapper.text()).toContain('No hay cifras para esta consulta')
		expect(wrapper.find('table').exists()).toBe(false)
		wrapper.unmount()
	})

	it(`sends more than ${MAX_PANELS} values of the second dimension to the table`, () => {
		const local = Array.from({ length: MAX_PANELS + 1 }, (_, i) => point(['2026-01', `0201042${i}`], i + 1))
		const wrapper = shown({ answer: answer({ series: { local } }), spec: { agrupar: ['mes', 'codigo'], metrica: 'suma' } })

		expect(wrapper.text()).toContain(`Hay más de ${MAX_PANELS} valores de «Prestación» para dibujar uno por uno: se muestran en la tabla.`)
		expect(wrapper.findAll('tbody tr')).toHaveLength(MAX_PANELS + 1)
		wrapper.unmount()
	})

	it('warns when the fuente is incompleto, and tables our column alone', () => {
		const wrapper = shown({
			answer: answer({ series: MONTHS, etiquetas: { codigos: [CODIGO, { ...CODIGO, codigo: '03500366' }] }, fuente: { estado: 'incompleto' } }),
		})

		expect(wrapper.text()).toContain('Algún año de esta fuente está incompleto')
		expect(wrapper.text()).toContain('Qué se contó: 2 prestaciones')
		expect(wrapper.findAll('thead th').map((cell) => cell.text())).toEqual(['Mes', 'Tu establecimiento'])
		expect(wrapper.findAll('tbody tr').map((row) => row.findAll('th, td').map((cell) => cell.text()))).toEqual([['enero de 2026', '2'], ['febrero de 2026', '4']])
		wrapper.unmount()
	})

	it('draws every panel on one scale, up to the highest value of any panel', () => {
		const local = [point(['2026-01', '02010420'], 8), point(['2026-01', '02010421'], 2)]
		const wrapper = shown({ answer: answer({ series: { local } }), spec: { agrupar: ['mes', 'codigo'], metrica: 'suma' } })

		const [top, bottom] = wrapper.findAll('.estadistica-chart')
			.map((chart) => chart.findAll('.estadistica-chart__grid text[text-anchor="end"]').map((tick) => tick.text()))
		expect(bottom, 'both panels share one scale').toEqual(top)
		expect(top.at(-1), 'the nice ceiling of the highest value, not 100').toBe('8')
		expect(bottom, 'not the bottom panel\'s own scale, up to its 2').not.toEqual(['0', '0,5', '1', '1,5', '2'])
		wrapper.unmount()
	})
})

// MetricChart draws several series for the Resumen and the metas: ours, the country and the peers.
const line = (id, name, points, emphasis = false) => ({ id, name, emphasis, points: points.map(([i, v, detail = null]) => ({ i, v, detail })) })
const LINES = [
	line('local', 'Tu establecimiento', [[0, 2], [1, 4]], true),
	line('nacional', 'Nacional', [[0, 3.5, '1.204 establecimientos informaron'], [1, 5, '1.190 establecimientos informaron']]),
	line('pares', 'Pares', [[0, 3, '12 establecimientos informaron'], [1, null]]),
]

function drawn(series, props = {}) {
	return mount(MetricChart, { props: { series, labels: ['enero de 2026', 'febrero de 2026'], columns: true, unit: '', label: 'Gráfico', ...props } })
}

describe('MetricChart — every series drawn by the app and named', () => {
	it('draws a column per value as a keyboard stop that says it, our establishment emphasised, and a legend naming each series', () => {
		const wrapper = drawn(LINES)

		const chart = wrapper.find('.estadistica-chart')
		expect(chart.findAll('.estadistica-chart__legend li').map((key) => key.text())).toEqual(['Tu establecimiento', 'Nacional', 'Pares'])
		const columns = chart.findAll('[role="img"][tabindex="0"]')
		expect(columns.map((column) => column.attributes('aria-label'))).toEqual([
			'enero de 2026: 2 Tu establecimiento',
			'enero de 2026: 3,5 Nacional · 1.204 establecimientos informaron',
			'enero de 2026: 3 Pares · 12 establecimientos informaron',
			'febrero de 2026: 4 Tu establecimiento',
			'febrero de 2026: 5 Nacional · 1.190 establecimientos informaron',
		])
		expect(chart.findAll('.estadistica-chart__line--emphasis[role="img"]').map((column) => column.attributes('aria-label')), 'only ours in the primary')
			.toEqual(['enero de 2026: 2 Tu establecimiento', 'febrero de 2026: 4 Tu establecimiento'])
		wrapper.unmount()
	})

	it('emphasises nothing when the answer has no establishment of ours, and still tells the country from the peers', () => {
		const wrapper = drawn(LINES.slice(1))

		const chart = wrapper.find('.estadistica-chart')
		expect(chart.findAll('.estadistica-chart__line--emphasis'), 'no primary without ours').toHaveLength(0)
		const columns = chart.findAll('[role="img"][tabindex="0"]')
		expect(columns.map((column) => column.classes('estadistica-chart__line--context')), 'every column in the context tone').toEqual([true, true, true])
		const hollow = (name) => columns.filter((column) => column.attributes('aria-label').includes(name)).map((column) => column.classes('estadistica-chart__column--hollow'))
		expect(hollow('Pares'), 'the peers hollow').toEqual([true])
		expect(hollow('Nacional'), 'the country solid').toEqual([false, false])
		wrapper.unmount()
	})

	it('draws a line per series with a dot per value, read by keyboard above the plot', async () => {
		const wrapper = drawn(LINES, { columns: false })

		const chart = wrapper.find('.estadistica-chart')
		expect(chart.findAll('.estadistica-chart__legend li').map((key) => key.text())).toEqual(['Tu establecimiento', 'Nacional', 'Pares'])
		expect(chart.findAll('svg[role="img"] circle')).toHaveLength(5)
		const plot = chart.find('svg[role="img"]')
		const said = () => chart.find('[aria-live="polite"]').text().replace(/\s+/g, ' ')
		await plot.trigger('focus')
		expect(said()).toBe('febrero de 2026: 4 Tu establecimiento 5 Nacional · 1.190 establecimientos informaron — Pares')
		await plot.trigger('keydown', { key: 'ArrowLeft' })
		expect(said()).toBe('enero de 2026: 2 Tu establecimiento 3,5 Nacional · 1.204 establecimientos informaron 3 Pares · 12 establecimientos informaron')
		wrapper.unmount()
	})

	it('names a lone series in its legend too', () => {
		const lone = drawn([LINES[1]])

		expect(lone.findAll('.estadistica-chart__legend li').map((key) => key.text())).toEqual(['Nacional'])
		lone.unmount()
	})
})
