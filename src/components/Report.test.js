/**
 * SPDX-FileCopyrightText: 2026 APS Conecta
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Report from './Report.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))

const month = (mes) => ({ mes, numerador: 7, denominador: 12, porcentaje: 58.33, origen: 'datos públicos DEIS', fecha_corte: '2026-11' })

function meta(codigo, fields) {
	return {
		codigo,
		nombre: `La meta ${codigo}`,
		meta_nacional: 90,
		meta_comprometida: null,
		manual: false,
		estado: null,
		datos_al: null,
		numerador: null,
		denominador: null,
		porcentaje: null,
		cumple: null,
		historico: [],
		origen: null,
		fecha_corte: null,
		...fields,
	}
}

/** A judged meta below its goal with its sources, a met one from a planilla, and one waiting for its denominador. */
function resumen() {
	return {
		anio: 2027,
		nombre: 'Metas Sanitarias 2027',
		referencia: 'MINSAL, Res. Exenta N° 732.',
		establecimiento: '900001',
		metas: [
			meta('I', {
				datos_al: '2026-10',
				numerador: 7,
				denominador: 12,
				porcentaje: 58.33,
				cumple: false,
				origen: 'datos públicos DEIS',
				fecha_corte: '2026-11',
				historico: [{ anio: 2026, estado: null, meses: [month('2026-10')], ruta: { numerador: { fuente: 'rem-a', nombre: 'REM Serie A' }, denominador: { fuente: 'rem-a', nombre: 'REM Serie A' } } }],
			}),
			meta('V', {
				meta_comprometida: 50,
				datos_al: '2026-06',
				numerador: 30,
				denominador: 50,
				porcentaje: 60,
				cumple: true,
				origen: 'planilla del establecimiento',
				fecha_corte: '2027-01-05',
				historico: [{ anio: 2026, estado: null, meses: [month('2026-06')], ruta: { numerador: { fuente: 'rem-p', nombre: 'REM Serie P' }, denominador: { fuente: 'rem-p', nombre: 'REM Serie P' } } }],
			}),
			meta('II', { estado: 'falta el denominador oficial de 2026' }),
		],
	}
}

function planillas() {
	return { anio: 2027, mes: 1, series: [
		{ serie: 'A', meses: [{ mes: 1, estado: 'leida' }] },
		{ serie: 'P', meses: [{ mes: 6, estado: null }] },
		{ serie: 'D', meses: [{ mes: 1, estado: 'falta' }] },
	] }
}

const ESTABLISHMENT = { configured: true, type: 'CESFAM', deisCode: '900001', name: null }

async function shown(props = {}, answer = Promise.resolve({ data: { ocs: { data: resumen() } } })) {
	axios.get.mockReturnValueOnce(answer)
	const wrapper = mount(Report, { props: { planillas: planillas(), establishment: ESTABLISHMENT, ...props } })
	await flushPromises()
	return wrapper
}

const text = (node) => node.text().replace(/\s+/g, ' ')

beforeEach(() => {
	axios.get.mockReset()
})

describe('Informe del mes (#210)', () => {
	it('names the establecimiento, the month and the earlier year of the figures', async () => {
		const said = text(await shown())

		expect(said).toContain('CESFAM 900001. Enero de 2027.')
		expect(said).toContain('Las Metas Sanitarias 2027 se calculan con las cifras de 2026')
	})

	it('writes each meta as Metas Sanitarias counts it, a waiting one as waiting', async () => {
		const rows = (await shown()).findAll('tbody tr').map((row) => row.findAll('th, td').map(text))

		expect(rows).toEqual([
			// 90 % of 12 is 10,8: 3,8 people missing, rounded up.
			['I. La meta I', '58,3 %', '7 de 12', '90 % nacional', '4'],
			['V. La meta V', '60 %', '30 de 50', '50 % comprometida', 'Alcanzada'],
			['II. La meta II Falta el denominador oficial de 2026.', 'Espera un dato', '—', '90 % nacional', '—'],
		])
	})

	it('says the state of the month\'s planillas and the sources with their dates', async () => {
		const said = text(await shown())

		expect(said).toContain('Planillas de enero de 2027')
		// Serie P has no January.
		expect(said).toContain('Planillas de enero de 2027Serie A: Leída. Serie D: Falta.')
		expect(said).toContain('REM Serie A: datos a octubre de 2026 (datos públicos DEIS, con cifras hasta noviembre de 2026).')
		expect(said).toContain('REM Serie P: corte de junio de 2026 (planilla del establecimiento, guardada el 5 de enero de 2027).')
		expect(said).toContain('MINSAL, Res. Exenta N° 732.')
		expect(said).not.toContain('Escrito en Configuración')
	})

	it('names the metas that count a figure typed in Configuración, and credits no REM serie with it', async () => {
		const ruta = (fuente, nombre, denominador) => ({ anio: 2026, estado: null, meses: [month('2026-06')], ruta: { numerador: { fuente, nombre }, denominador } })
		const judged = { datos_al: '2026-06', numerador: 7, denominador: 12, porcentaje: 58.33, cumple: false, origen: 'datos públicos DEIS', fecha_corte: '2026-11' }
		const typed = { ...resumen(), metas: [
			// Its REM denominador is replaced by the typed one.
			meta('VI', { ...judged, origen: 'escrito en Configuración', fecha_corte: null, historico: [ruta('rem-p', 'REM Serie P', {})] }),
			meta('III', { ...judged, historico: [ruta('rem-a', 'REM Serie A', null)] }),
			meta('VIII', { manual: true, porcentaje: 80, cumple: true }),
			meta('II', { estado: 'falta el denominador oficial de 2026', historico: [ruta('rem-p', 'REM Serie P', null)] }),
		] }
		const lines = async (metas) => (await shown({}, Promise.resolve({ data: { ocs: { data: { ...typed, metas } } } }))).findAll('ul li').map(text)

		expect(await lines(typed.metas)).toEqual([
			'REM Serie P: corte de junio de 2026.',
			'REM Serie A: datos a junio de 2026 (datos públicos DEIS, con cifras hasta noviembre de 2026).',
			'Escrito en Configuración: Metas VI, III y VIII.',
			'Fórmulas: MINSAL, Res. Exenta N° 732.',
		])
		expect(await lines([typed.metas[1]])).toContain('Escrito en Configuración: Meta III.')
	})

	it('opens the browser\'s print', async () => {
		window.print = vi.fn()
		const wrapper = await shown()

		await wrapper.find('button').trigger('click')

		expect(window.print).toHaveBeenCalledOnce()
	})

	it('carries the name the DEIS register gives the centre, its own full stop not doubled', async () => {
		const name = 'Centro de Salud Familiar Uno'
		expect(text(await shown({ establishment: { ...ESTABLISHMENT, name } }))).toContain(`${name}. Enero de 2027.`)
		expect(text(await shown({ establishment: { ...ESTABLISHMENT, name } }))).not.toContain('900001')
		expect(text(await shown({ establishment: { ...ESTABLISHMENT, name: `${name} S.A.` } }))).toContain(`${name} S.A. Enero de 2027.`)
	})

	it('says only what it has: no planillas read, no tipo, no establecimiento configured', async () => {
		const unread = await shown({ planillas: null })
		expect(text(unread)).toContain('CESFAM 900001.')
		expect(text(unread)).not.toContain('Enero')
		expect(text(unread)).not.toContain('Planillas de')

		expect(text(await shown({ establishment: { ...ESTABLISHMENT, type: '' } }))).toContain('Establecimiento 900001. Enero de 2027.')
		expect(text(await shown({ establishment: { configured: false } }))).not.toContain('900001')
	})

	it('says there are no figures yet for metas with none', async () => {
		const bare = { ...resumen(), metas: [meta('II', { estado: 'falta el denominador oficial de 2026' })] }
		const wrapper = await shown({}, Promise.resolve({ data: { ocs: { data: bare } } }))

		expect(wrapper.findAll('ul li').map(text)).toEqual(['Metas Sanitarias 2027: sin cifras todavía.', 'Fórmulas: MINSAL, Res. Exenta N° 732.'])
	})

	it('says why there is no report without the metas', async () => {
		const none = await shown({}, Promise.reject(Object.assign(new Error('404'), { response: { status: 404 } })))
		expect(text(none)).toContain('Todavía no hay Metas Sanitarias cargadas.')

		const refused = await shown({}, Promise.reject(Object.assign(new Error('422'), { response: { status: 422, data: { ocs: { data: { message: 'Rechazado.' } } } } })))
		expect(text(refused)).toContain('Rechazado.')
		expect(refused.find('button').exists()).toBe(false)
	})
})
