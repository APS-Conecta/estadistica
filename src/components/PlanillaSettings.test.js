/**
 * SPDX-FileCopyrightText: 2026 APS Conecta
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import PlanillaSettings from './PlanillaSettings.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), put: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => `/index.php${url}` }))

const URL = '/index.php/apps/estadistica/admin/planillas'

/** GET admin/planillas (Planillas::settings). */
const page = (fields = {}) => ({ data: { folder: null, owner: null, error: null, files: [], groups: null, link: null, ...fields } })

function choices(equipo) {
	return [
		{ id: 'equipo', name: 'Equipo REM', fills: equipo },
		{ id: 'jefas', name: 'Otras jefaturas', fills: true },
	]
}

async function opened(fields) {
	axios.get.mockResolvedValueOnce(page(fields))
	const wrapper = mount(PlanillaSettings)
	await flushPromises()
	return wrapper
}

const switches = (wrapper) => wrapper.findAllComponents(NcCheckboxRadioSwitch)

describe('PlanillaSettings', () => {
	beforeEach(() => vi.resetAllMocks())

	it('lists the groups after the three that are always on, and saves the whole choice at each change', async () => {
		const wrapper = await opened({ groups: choices(false), link: '/f/7' })

		expect(switches(wrapper).map((box) => [box.text(), box.props('modelValue'), box.props('disabled')])).toEqual([
			['Jefaturas', true, true],
			['Encargado/a de Estadística (REM)', true, true],
			['Administradores', true, true],
			['Equipo REM', false, false],
			['Otras jefaturas', true, false],
		])
		expect(wrapper.find('a').attributes('href')).toBe('/index.php/f/7')
		expect(wrapper.text()).not.toContain('Elegir la carpeta')
		expect(wrapper.text()).not.toContain('También se lee')
		axios.put.mockResolvedValueOnce(page({ groups: choices(true) }))

		switches(wrapper)[3].vm.$emit('update:modelValue', true)
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith(`${URL}/groups`, { groups: ['equipo', 'jefas'] })
		expect(switches(wrapper)[3].props('modelValue')).toBe(true)
		expect(wrapper.text()).toContain('Guardado.')
	})

	it('shows the server\'s refusal and keeps the choice as it was', async () => {
		const wrapper = await opened({ groups: choices(false) })
		axios.put.mockRejectedValueOnce({ response: { data: { message: 'No existe el grupo «jefas».' } } })

		switches(wrapper)[3].vm.$emit('update:modelValue', true)
		await flushPromises()

		expect(wrapper.text()).toContain('No existe el grupo «jefas».')
		expect(switches(wrapper)[3].props('modelValue')).toBe(false)
	})

	it('names the folder chosen before beside the team folder, and links neither when the person reaches none', async () => {
		const team = await opened({ groups: choices(false), folder: '/Antigua', owner: 'ana' })
		const chosen = await opened({ folder: '/Antigua', owner: 'ana' })

		expect(team.text()).toContain('También se lee la carpeta «/Antigua», en los archivos de ana.')
		expect(chosen.text()).toContain('Carpeta: «/Antigua», en los archivos de ana.')
		expect(team.find('a').exists() || chosen.find('a').exists()).toBe(false)
	})

	it('without the team folder, chooses a folder with the platform\'s picker and says when it is gone', async () => {
		window.OC = { dialogs: { FILEPICKER_TYPE_CHOOSE: 1, filepicker: vi.fn((title, choose) => choose('/Planillas REM')) } }
		const wrapper = await opened({ error: 'No se encuentra la carpeta de planillas elegida.' })
		expect(switches(wrapper)).toHaveLength(0)
		expect(wrapper.text()).toContain('Todavía no hay una carpeta de planillas elegida.')
		expect(wrapper.text()).toContain('No se encuentra la carpeta de planillas elegida.')
		axios.put.mockResolvedValueOnce(page({ folder: '/Planillas REM', owner: 'admin', link: '/f/9' }))

		await wrapper.find('button').trigger('click')
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith(URL, { path: '/Planillas REM' })
		expect(wrapper.text()).toContain('Carpeta: «/Planillas REM», en los archivos de admin.')
		expect(wrapper.text()).toContain('Sus planillas se leen en la próxima hora.')
	})

	it('lists the series with a tick each, saves the ticked ones whole and says it saved', async () => {
		const series = (bs) => ['A', 'P', 'BM', 'BS', 'D'].map((serie) => ({ serie, informa: serie !== 'BS' || bs }))
		const wrapper = await opened({ series: series(true) })

		expect(switches(wrapper).map((box) => [box.text(), box.props('modelValue')])).toEqual([
			['Serie A (mensual)', true],
			['Serie P (junio y diciembre)', true],
			['Serie BM (mensual)', true],
			['Serie BS (mensual)', true],
			['Serie D (mensual)', true],
		])
		axios.put.mockResolvedValueOnce(page({ series: series(false) }))

		switches(wrapper)[3].vm.$emit('update:modelValue', false)
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith(`${URL}/series`, { series: ['A', 'P', 'BM', 'D'] })
		expect(switches(wrapper)[3].props('modelValue')).toBe(false)
		expect(wrapper.emitted('saved')).toHaveLength(1)
	})
})
