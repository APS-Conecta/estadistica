import { describe, expect, it } from 'vitest'
import { countByFilter, missingOf, statusOf, targetNameOf, targetOf } from './status.js'

/** One of GET resumen's metas, only the fields a status and its target read; cumple as the engine serves it. */
const meta = (fields) => ({ manual: false, meta_nacional: 90, meta_comprometida: null, estado: null, porcentaje: null, cumple: null, ...fields })

describe('statusOf — a meta of GET resumen', () => {
	it('judges a figure against the meta nacional while no meta comprometida is typed', () => {
		const nacional = meta({ porcentaje: 66.67, cumple: false })
		expect(statusOf(nacional)).toEqual({ kind: 'error', filter: 'no-cumple', label: 'No cumple' })
		expect([targetNameOf(nacional), targetOf(nacional)]).toEqual(['meta nacional', 90])
		expect(statusOf(meta({ porcentaje: 90, cumple: true }))).toEqual({ kind: 'success', filter: 'cumple', label: 'Cumple' })
	})

	it('judges against the meta comprometida over the meta nacional once one is typed', () => {
		const comprometida = meta({ porcentaje: 66.67, meta_comprometida: 60, cumple: true })
		expect(statusOf(comprometida).kind).toBe('success')
		expect([targetNameOf(comprometida), targetOf(comprometida)]).toEqual(['meta comprometida', 60])
		expect(statusOf(meta({ porcentaje: 95, meta_comprometida: 97.5, cumple: false })).kind).toBe('error')
	})

	it('takes the verdict from the engine\'s cumple, never judging the figure again', () => {
		expect(statusOf({ estado: null, porcentaje: 58.33, cumple: true })).toEqual({ kind: 'success', filter: 'cumple', label: 'Cumple' })
		expect(statusOf({ estado: null, porcentaje: 58.33, cumple: false })).toEqual({ kind: 'error', filter: 'no-cumple', label: 'No cumple' })
	})

	it('lets the engine\'s estado win: it says why there is no percentage', () => {
		expect(statusOf(meta({ estado: 'falta el denominador oficial de 2026' }))).toEqual({ kind: 'warning', filter: 'denominador', label: 'Falta el denominador oficial' })
		expect(statusOf(meta({ estado: 'falta el denominador oficial de 2026', porcentaje: 95, cumple: true })).kind).toBe('warning')
	})

	it('never turns sin informar into a figure', () => {
		const sinInformar = { kind: 'pending', filter: 'sin', label: 'Sin informar' }
		expect(statusOf(meta({}))).toEqual(sinInformar)
		expect(statusOf(meta({ porcentaje: 0, cumple: false })).kind, 'a written 0 is a figure').toBe('error')
		expect(statusOf(meta({ manual: true }))).toEqual(sinInformar)
	})

	it('judges a manual meta by its cumplimiento informado, which GET resumen serves as its porcentaje', () => {
		expect(statusOf(meta({ manual: true, meta_nacional: 100, porcentaje: 100, cumple: true })).kind).toBe('success')
		expect(statusOf(meta({ manual: true, meta_nacional: 100, porcentaje: 80, cumple: false })).kind).toBe('error')
	})
})

describe('missingOf — the people still missing to reach a meta (#195)', () => {
	const meta = (fields) => ({ meta_nacional: 90, meta_comprometida: null, porcentaje: 50, cumple: false, numerador: 1, denominador: 2, ...fields })

	it('rounds a fraction of a person up and keeps a whole number', () => {
		expect(missingOf(meta({ numerador: 2, denominador: 3 }))).toBe(1)
		// 57 % of 100 is 57, not 57.00000000000001.
		expect(missingOf(meta({ meta_nacional: 57, numerador: 50, denominador: 100 }))).toBe(7)
		expect(missingOf(meta({ meta_comprometida: 75, numerador: 1, denominador: 4 }))).toBe(2)
	})

	it('is 0 for a meta that cumple, and null with no people to count', () => {
		expect(missingOf(meta({ cumple: true }))).toBe(0)
		expect(missingOf(meta({ porcentaje: null }))).toBeNull()
		expect(missingOf(meta({ denominador: null }))).toBeNull()
	})
})

describe('countByFilter', () => {
	it('counts every meta once, under its own status and under todas', () => {
		const metas = [meta({ porcentaje: 95, cumple: true }), meta({ porcentaje: 10, cumple: false }), meta({ porcentaje: 12, cumple: false }), meta({}), meta({ estado: 'falta el denominador oficial de 2026' })]
		expect(countByFilter(metas)).toEqual({ todas: 5, cumple: 1, 'no-cumple': 2, sin: 1, denominador: 1 })
	})
})
