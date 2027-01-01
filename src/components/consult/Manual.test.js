// @vitest-environment jsdom
// SPDX-FileCopyrightText: 2026 APS Conecta
// SPDX-License-Identifier: AGPL-3.0-or-later

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Consult from './Consult.vue'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => `/ocs/v2.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))

const INDEX = {
	anio: 2027,
	series: [{ serie: 'P', fechas: ['2025-06', '2026-06', '2027-06'], hojas: [
		{ hoja: 'P6', titulo: 'REM-P6. POBLACIÓN EN CONTROL', secciones: ['A.1', 'B.1'].map((letra) => ({ seccion: letra, letra, titulo: 'EN APS AL CORTE', con_cifras: true })) },
	] }],
}
const FILA = { fila: 13, niveles: ['Personas en control'], codigo: 'P1', encabezado: false, cerrada: false, total: false, sin_columna: false, ilegibles: [], suma: [], celdas: [4], no_suman: ['existencias'], cifras: [[1004]] }
function seccion({ anio, seccion }) {
	return {
		anio,
		serie: 'P',
		hoja: 'P6',
		hoja_titulo: 'REM-P6. POBLACIÓN EN CONTROL',
		seccion,
		letra: seccion,
		titulo: 'EN APS AL CORTE',
		con_manual: anio > 2025 && seccion !== 'B.1',
		fecha: `${anio}-06`,
		fechas: [{ mes: `${anio}-06`, origen: 'datos públicos DEIS', fecha_corte: `${anio}-06` }],
		tablas: [{ columnas: [{ columna: 4, niveles: ['T O T A L'] }], filas: [FILA] }],
	}
}
const fila = ({ anio }) => ({ anio, serie: 'P', hoja: 'P6', seccion: 'A.1', fila: 13, niveles: FILA.niveles, codigo: 'P1', cerrada: true, fechas: [], columnas: [], totales: [], grupos: [], otras: [], otras_edades: [], marcas: { cosas: [], faltan: [], edades: [] } })
const MANUAL = { titulo: 'Manual Serie REM P 2027, versión 1.0', anio: 2027, pagina: 116, texto: ['Definiciones operacionales:', 'Registrar <b>personas</b>.'], sigue: null }

const envelope = (data) => ({ data: { ocs: { data } } })
/** What GET rem/manual answers, by the year asked. */
let manual
const asked = () => get.mock.calls.filter(([url]) => url.endsWith('/rem/manual')).map(([, { params }]) => params)

async function open(...place) {
	const wrapper = mount(Consult, { props: { place }, attachTo: document.body })
	await flushPromises()
	return wrapper
}
const button = (wrapper) => wrapper.findAll('button').find((one) => /manual$/.test(one.text()))
async function press(wrapper) {
	await button(wrapper).trigger('click')
	await flushPromises()
}
const text = (wrapper) => wrapper.find('[role="region"][aria-label="Qué dice el manual"]')

describe('Consult, «Qué dice el manual»', () => {
	enableAutoUnmount(afterEach)
	beforeEach(() => {
		get.mockReset()
		manual = async () => MANUAL
		get.mockImplementation(async (url, options) => {
			const params = options?.params
			return envelope(await { hojas: () => INDEX, seccion: () => seccion(params), fila: () => fila(params), evolucion: () => ({ fechas: [], filas: [] }), manual: () => manual(params) }[url.split('/').at(-1)]())
		})
	})

	it('asks for the text when it is opened, and shows it as text with its document and page', async () => {
		const wrapper = await open('P', 'P6', 'A.1')
		expect([button(wrapper).text(), button(wrapper).attributes('aria-expanded'), asked()]).toEqual(['Qué dice el manual', 'false', []])

		await press(wrapper)
		expect(asked()).toEqual([{ anio: 2027, serie: 'P', hoja: 'P6', seccion: 'A.1' }])
		expect([button(wrapper).text(), button(wrapper).attributes('aria-expanded')]).toEqual(['Ocultar el manual', 'true'])
		expect(text(wrapper).findAll('p').map((one) => one.text())).toEqual(['Definiciones operacionales:', 'Registrar <b>personas</b>.', 'Manual Serie REM P 2027, versión 1.0, página 116.'])
		expect(text(wrapper).attributes('tabindex'), 'scrolled with the arrows').toBe('0')

		await press(wrapper)
		expect(text(wrapper).exists()).toBe(false)
		await press(wrapper)
		expect(asked(), 'once').toHaveLength(1)
	})

	it('says where the manual goes on, and that the text is of another year', async () => {
		manual = async () => ({ ...MANUAL, anio: 2026, sigue: 117 })
		const wrapper = await open('P', 'P6', 'A.1')
		await press(wrapper)
		expect(text(wrapper).text()).toContain('El manual sigue con una tabla en la página 117.')
		expect(text(wrapper).text()).toContain('La app no tiene el manual de 2027: este texto es del manual de 2026.')
	})

	it('has no button where the manual has no text', async () => {
		expect(button(await open('P', 'P6', 'B.1'))).toBeUndefined()
		expect(button(await open('P', 'P6', 'A.1', '2025-06', '2027'))).toBeUndefined()
	})

	it('is in a row\'s page too, and follows the year', async () => {
		const wrapper = await open('P', 'P6', 'A.1', 'fila', 'P1', '2027-06')
		await press(wrapper)
		expect(text(wrapper).exists()).toBe(true)

		await wrapper.setProps({ place: ['P', 'P6', 'A.1', 'fila', 'P1', '2026-06', '2027'] })
		await flushPromises()
		expect(asked().map(({ anio }) => anio)).toEqual([2027, 2026])
		await wrapper.setProps({ place: ['P', 'P6', 'B.1'] })
		await wrapper.setProps({ place: ['P', 'P6', 'A.1'] })
		await flushPromises()
		expect(button(wrapper).text(), 'another sección opens with it closed').toBe('Qué dice el manual')
	})

	it('drops the answer of a year the page left', async () => {
		let late
		manual = ({ anio }) => anio === 2027 ? new Promise((resolve) => (late = resolve)) : { ...MANUAL, anio, texto: ['El de 2026.'] }
		const wrapper = await open('P', 'P6', 'A.1', '2027-06')
		await press(wrapper)
		expect(text(wrapper).text()).toContain('Cargando el manual…')
		await wrapper.setProps({ place: ['P', 'P6', 'A.1', '2026-06', '2027'] })
		await flushPromises()
		late(MANUAL)
		await flushPromises()
		expect(text(wrapper).text()).toContain('El de 2026.')
	})

	it('says that it could not be read, and asks again when it is opened again', async () => {
		vi.spyOn(console, 'warn').mockImplementation(() => {})
		manual = async () => {
			throw new Error('Network Error')
		}
		const wrapper = await open('P', 'P6', 'A.1')
		await press(wrapper)
		expect(text(wrapper).text()).toBe('No se pudo leer el manual. Revisa la conexión e inténtalo de nuevo.')
		manual = async () => MANUAL
		await press(wrapper)
		await press(wrapper)
		expect(text(wrapper).text()).toContain('página 116')
	})
})
