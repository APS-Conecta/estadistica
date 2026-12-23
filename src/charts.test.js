import { describe, expect, it, vi } from 'vitest'
import { MAX_PANELS, panelsOf, tableOf } from './charts.js'

vi.mock('@nextcloud/axios', () => ({ default: {} }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => url }))

const etiquetas = {
	local: '900001',
	pares: null,
	codigos: [{ codigo: '02010420', hoja: 'A03', seccion: 'S', prestacion: 'Test', columnas: { col08: '20-24', col09: '25-29' }, nota: null }],
}

const point = (grupo, valor, informantes = 1) => ({ grupo, valor, informantes })

/** QueryExecutor::response, with the series given. */
function answer(series) {
	return { series: { local: null, nacional: null, pares: null, ...series }, etiquetas, fuente: {} }
}

describe('panelsOf — what is drawn', () => {
	it('puts our series on one panel over the first dimension, months in order, and draws no other', () => {
		const view = panelsOf(answer({ local: [point(['2026-02'], 4), point(['2026-01'], 2)] }), { agrupar: ['mes'] })

		expect(view.tooMany).toBe(false)
		expect(view.max).toBe(4)
		expect(view.panels).toHaveLength(1)
		expect(view.panels[0].labels).toStrictEqual(['enero de 2026', 'febrero de 2026'])
		expect(view.panels[0].datasets.map((d) => [d.serie, d.data])).toStrictEqual([['local', [2, 4]]])
	})

	it('draws one bar without agrupar', () => {
		const view = panelsOf(answer({ local: [point([], 7)] }), { agrupar: [] })

		expect(view.panels[0].labels).toStrictEqual(['Todo el periodo'])
		expect(view.panels[0].datasets.map((d) => d.data)).toStrictEqual([[7]])
	})

	it('makes one panel per value of the second dimension, on one scale, leaving a month without a figure empty, never 0', () => {
		const view = panelsOf(answer({ local: [point(['2026-01', 'col08'], 1), point(['2026-02', 'col09'], 9)] }), { agrupar: ['mes', 'columna'] })

		expect(view.max).toBe(9)
		expect(view.panels.map((panel) => panel.titulo)).toStrictEqual(['Columna: 20-24 (col08)', 'Columna: 25-29 (col09)'])
		expect(view.panels.map((panel) => panel.datasets[0].data)).toStrictEqual([[1, null], [null, 9]])
	})

	it('draws nothing past MAX_PANELS values of the second dimension: the table carries them', () => {
		const many = Array.from({ length: MAX_PANELS + 1 }, (_, i) => point(['2026-01', `col${String(i + 1).padStart(2, '0')}`], i))
		const view = panelsOf(answer({ local: many }), { agrupar: ['mes', 'columna'] })

		expect(view.tooMany).toBe(true)
		expect(view.panels).toStrictEqual([])
		expect(tableOf(answer({ local: many }), { agrupar: ['mes', 'columna'] }).filas).toHaveLength(MAX_PANELS + 1)
	})
})

describe('tableOf — equivalence pinning', () => {
	it('pins row order on two dimensions with a null grupo value', () => {
		const table = tableOf(answer({
			local: [point([null, '2026-02'], 20), point(['CESFAM', '2026-02'], 200), point(['CESFAM', '2026-01'], 10)],
		}), { agrupar: ['tipo', 'mes'] })

		expect(table.filas.map((f) => f.grupo)).toStrictEqual([
			['CESFAM', 'enero de 2026'],
			['CESFAM', 'febrero de 2026'],
			['sin dato', 'febrero de 2026'],
		])
	})
})

describe('tableOf — text order', () => {
	it('ties labels that differ only by accent or case, and sorts «Ñuñoa» after «Norte»', () => {
		const table = tableOf(answer({
			local: [point(['Ñuñoa'], 1), point(['Maipú'], 2), point(['maipu'], 3), point(['Norte'], 4)],
		}), { agrupar: ['tipo'] })

		expect(table.filas.map((fila) => fila.grupo[0])).toStrictEqual(['Maipú', 'maipu', 'Norte', 'Ñuñoa'])
	})
})

describe('tableOf — the table under the charts (a22)', () => {
	it('has one row per grupo and our column alone', () => {
		const table = tableOf(answer({ local: [point(['2026-01'], 2)] }), { agrupar: ['mes'] })

		expect(table.columnas).toStrictEqual(['Mes'])
		expect(table.series).toStrictEqual([{ id: 'local', nombre: 'Tu establecimiento' }])
		expect(table.filas).toStrictEqual([{ grupo: ['enero de 2026'], celdas: [point(['2026-01'], 2)] }])
	})

	it('puts a trait the register lacks last, as «sin dato»', () => {
		const table = tableOf(answer({ local: [point([null], 1), point(['CESFAM'], 2)] }), { agrupar: ['tipo'] })

		expect(table.filas.map((fila) => fila.grupo)).toStrictEqual([['CESFAM'], ['sin dato']])
	})
})
