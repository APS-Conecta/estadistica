/**
 * SPDX-FileCopyrightText: 2026 APS Conecta
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import GoalSettings from './GoalSettings.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), put: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => `/index.php${url}` }))

const URL = '/index.php/apps/estadistica/admin/goals'

/** A row of GET admin/goals (Configuracion::view). */
function meta(codigo, fields = {}) {
	return {
		codigo,
		nombre: `Meta ${codigo}`,
		resolucion: null,
		meta_nacional: 80,
		manual: false,
		numerador: { valor: 1806, rem: true },
		denominador: { valor: null, rem: false },
		proyeccion: { valor: null, typed: false },
		cumplio: null,
		minimo: { porcentaje: null, base: 2026, motivo: 'falta la proyección a diciembre de 2026' },
		fija: false,
		comprometida: null,
		cumplimiento: null,
		...fields,
	}
}

const page = (...metas) => ({ data: { anio: 2027, anio_cifras: 2026, establecimiento: true, resumen: null, metas } })

async function opened(...metas) {
	axios.get.mockResolvedValueOnce(page(...metas))
	const wrapper = mount(GoalSettings)
	await flushPromises()
	return wrapper
}

const field = (wrapper, name) => wrapper.find(`input[aria-label="${name}"]`)

describe('GoalSettings', () => {
	beforeEach(() => vi.resetAllMocks())

	it('locks what the REM gives, asks for what is missing under its year, and points out what is wrong', async () => {
		const wrapper = await opened(meta('II', {
			denominador: { valor: 1000, rem: false },
			proyeccion: { valor: 50, typed: false },
			minimo: { porcentaje: 62.5, base: 2026, motivo: null },
			comprometida: 60,
		}), meta('III'))

		expect(field(wrapper, 'Numerador de la Meta II').exists()).toBe(false)
		expect(wrapper.text()).toContain('del REM')
		expect(wrapper.text()).toContain('escrito a mano, 2026')
		expect(wrapper.text()).toContain('por llenar, 2026')
		expect(wrapper.text()).toContain('último dato leído, dic. 2026')
		expect(wrapper.text()).toContain('Bajo el mínimo')
		expect(wrapper.text()).toContain('Mayor que el denominador')
		expect(field(wrapper, 'Meta comprometida de la Meta II').element.parentElement.querySelector('small').textContent).toBe('2027')
		wrapper.unmount()
	})

	it('saves a manual meta\'s figures under the metas\' year', async () => {
		const wrapper = await opened(meta('VIII', { manual: true, numerador: { valor: null, rem: false } }))
		axios.put.mockResolvedValue(page(meta('VIII', { manual: true })))

		await field(wrapper, 'Numerador de la Meta VIII').setValue('1')
		await flushPromises()

		expect(wrapper.text()).toContain('por llenar, 2027')
		expect(axios.put).toHaveBeenLastCalledWith(URL, { year: 2027, commitments: [{ codigo: 'VIII', numerador: 1 }] })
		wrapper.unmount()
	})

	it('saves one figure under its year, with a decimal comma, and shows the page the server answers', async () => {
		const wrapper = await opened(meta('II', { cumplio: false }))
		axios.put.mockResolvedValue(page(meta('II', { cumplio: false, proyeccion: { valor: 62.5, typed: true } })))

		await field(wrapper, 'Proyección de la Meta II').setValue('62,5')
		await flushPromises()
		expect(axios.put).toHaveBeenLastCalledWith(URL, { year: 2026, commitments: [{ codigo: 'II', proyeccion: 62.5 }] })
		expect(wrapper.text()).toContain('escrita a mano, dic. 2026')

		await field(wrapper, 'Meta comprometida de la Meta II').setValue('70')
		await flushPromises()
		expect(axios.put).toHaveBeenLastCalledWith(URL, { year: 2027, commitments: [{ codigo: 'II', meta: 70 }] })

		await wrapper.findComponent(NcCheckboxRadioSwitch).find('input').setValue(true)
		await flushPromises()
		expect(axios.put).toHaveBeenLastCalledWith(URL, { year: 2026, commitments: [{ codigo: 'II', cumplio: true }] })
		wrapper.unmount()
	})

	it('refuses a number of people with a thousands point before asking the server, and keeps a refused draft', async () => {
		const wrapper = await opened(meta('III'))

		await field(wrapper, 'Denominador de la Meta III').setValue('1.250')
		await flushPromises()
		expect(axios.put).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('Meta III: escribe un número de personas sin puntos')

		axios.put.mockRejectedValueOnce({ response: { status: 422, data: { message: 'El denominador de la Meta III sale del REM: se corrige en la planilla.' } } })
		await field(wrapper, 'Denominador de la Meta III').setValue('1250')
		await flushPromises()
		expect(wrapper.text()).toContain('sale del REM')
		expect(field(wrapper, 'Denominador de la Meta III').element.value).toBe('1250')
		wrapper.unmount()
	})
})
