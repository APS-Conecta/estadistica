import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import App from './App.vue'

// Each view's module records when it is first evaluated: a static import would
// record them all the moment App.vue loads.
const { loaded, tab, user, served, get } = vi.hoisted(() => {
	const loaded = []
	const tab = (view, name) => () => {
		loaded.push(view)
		// __esModule: Vue's async loader takes `default` only from a module namespace.
		return { __esModule: true, default: { name, render: () => null } }
	}
	const served = { administers: false, rechazadas: 0, configured: true }
	const get = vi.fn(async (url) => ({ data: { ocs: { data: url.endsWith('/resumen')
		? { anio: 2026, nombre: 'Metas Sanitarias 2026', referencia: '', establecimiento: '900001', metas: [], nota: null }
		: { anio: 2026, mes: 6, rechazadas: served.rechazadas, series: [{ serie: 'A', meses: [{ mes: 6, estado: 'leida' }] }] } } } }))
	return { loaded, tab, user: { isAdmin: false }, served, get }
})

vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => user }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => `/index.php${url}`, generateOcsUrl: (url) => `/ocs/v2.php${url}` }))
vi.mock('@nextcloud/axios', () => ({ default: { get } }))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => ({ establishment: { configured: served.configured }, administers: served.administers })[key] ?? fallback,
}))
vi.mock('./components/GoalSettings.vue', tab('configuracion', 'GoalSettings'))
vi.mock('./components/PlanillaSettings.vue', tab('configuracion', 'PlanillaSettings'))
vi.mock('./components/FormVersions.vue', tab('configuracion', 'FormVersions'))
vi.mock('./components/Goals.vue', tab('metas', 'SanitaryGoals'))
vi.mock('./components/Resumen.vue', tab('resumen', 'EstadisticaResumen'))
vi.mock('./components/consult/Consult.vue', tab('rem', 'RemConsult'))
vi.mock('./components/Forms.vue', tab('planillas', 'RemForms'))
vi.mock('./components/Report.vue', tab('informe', 'MonthReport'))

const entries = (wrapper) => wrapper.findAll('.app-navigation a')
const entry = (wrapper, label) => entries(wrapper).find((a) => a.text() === label)
async function open(wrapper, label) {
	await entry(wrapper, label).trigger('click')
	await flushPromises()
}
const menu = (wrapper) => entries(wrapper).map((a) => a.text())
const current = (wrapper) => entries(wrapper).filter((a) => a.attributes('aria-current') === 'page').map((a) => a.text())
const title = (wrapper) => wrapper.find('.estadistica-heading h2').text()

describe('App', () => {
	beforeEach(() => {
		user.isAdmin = false
		served.administers = false
		served.configured = true
		served.rechazadas = 0
		// The address carries the view (#127): each test opens the page at none.
		window.history.replaceState(null, '', '/')
		// Nextcloud's page holds the skip links NcContent adds.
		document.body.innerHTML = '<div id="skip-actions"></div>'
	})

	it('counts the refused planillas beside «Planillas REM», and none when there are none', async () => {
		const none = mount(App)
		await flushPromises()
		expect(none.find('.app-navigation .counter-bubble__counter').exists()).toBe(false)
		none.unmount()

		served.rechazadas = 2
		const wrapper = mount(App)
		await flushPromises()
		expect(wrapper.find('.app-navigation .counter-bubble__counter').text()).toBe('2')
	})

	it('lists its four views, opens on the Resumen, and loads a view\'s code the first time it opens', async () => {
		const wrapper = mount(App)
		await flushPromises()
		expect(menu(wrapper)).toEqual(['Resumen', 'Metas Sanitarias', 'Consultar el REM', 'Planillas REM'])
		expect(current(wrapper)).toEqual(['Resumen'])
		expect(title(wrapper)).toBe('Resumen')
		expect(wrapper.findComponent({ name: 'EstadisticaResumen' }).exists()).toBe(true)
		expect(loaded).toEqual(['resumen'])

		await open(wrapper, 'Metas Sanitarias')
		expect(current(wrapper)).toEqual(['Metas Sanitarias'])
		expect(title(wrapper)).toBe('Metas Sanitarias')
		expect(loaded).toEqual(['resumen', 'metas'])
		expect(wrapper.findComponent({ name: 'SanitaryGoals' }).exists()).toBe(true)
		expect(wrapper.findComponent({ name: 'EstadisticaResumen' }).exists()).toBe(false)
	})

	it.each(['#/consultar', '#/remo', '#/metas/P', '#/preguntas/7/editar', '#/tableros/7', '#/nada'])('opens the Resumen at %s, an address it does not know', async (address) => {
		window.history.replaceState(null, '', address)
		const wrapper = mount(App)
		await flushPromises()
		expect(title(wrapper)).toBe('Resumen')
		expect(window.location.hash).toBe('#/resumen')
		wrapper.unmount()
	})

	it('opens «Consultar el REM» at the sección its address names, and each one opened there is an address of its own', async () => {
		window.history.replaceState(null, '', '/#/rem/P/P6/A.1')
		const wrapper = mount(App)
		await flushPromises()
		const consult = wrapper.findComponent({ name: 'RemConsult' })
		expect(current(wrapper)).toEqual(['Consultar el REM'])
		expect(consult.vm.$attrs.place).toEqual(['P', 'P6', 'A.1'])

		consult.vm.$emit('open', ['A', 'A01', 'B'])
		await flushPromises()
		expect(window.location.hash).toBe('#/rem/A/A01/B')
		expect(consult.vm.$attrs.place).toEqual(['A', 'A01', 'B'])

		const { length } = window.history
		consult.vm.$emit('move', ['A', 'A01', 'B', '2017-06', '2026'])
		await flushPromises()
		expect(window.location.hash).toBe('#/rem/A/A01/B/2017-06/2026')
		expect(consult.vm.$attrs.place).toEqual(['A', 'A01', 'B', '2017-06', '2026'])
		expect(window.history, 'a movement takes the place of the entry shown').toHaveLength(length)

		await open(wrapper, 'Consultar el REM')
		expect(window.location.hash).toBe('#/rem')
		expect(consult.vm.$attrs.place).toEqual([])
		wrapper.unmount()
	})

	it('without an establishment «Consultar el REM» says what is missing and asks for nothing', async () => {
		served.configured = false
		window.history.replaceState(null, '', '/#/rem')
		const wrapper = mount(App)
		await flushPromises()
		expect(title(wrapper)).toBe('Consultar el REM')
		expect(wrapper.text()).toContain('Esta instalación todavía no tiene su establecimiento configurado')
		expect(wrapper.findComponent({ name: 'RemConsult' }).exists()).toBe(false)
		wrapper.unmount()
	})

	it('opens «Informe del mes» from its address, outside the navigation, with the Resumen marked', async () => {
		window.history.replaceState(null, '', '/#/informe')
		const wrapper = mount(App)
		await flushPromises()

		expect(title(wrapper)).toBe('Informe del mes')
		expect(entry(wrapper, 'Informe del mes')).toBeUndefined()
		expect(current(wrapper)).toEqual(['Resumen'])
		expect(loaded).toContain('informe')
	})

	it('offers «Configuración», last, to whoever administers Estadística only; anyone else\'s #/configuracion opens the Resumen', async () => {
		window.history.replaceState(null, '', '#/configuracion')
		const staff = mount(App)
		await flushPromises()
		expect(menu(staff)).not.toContain('Configuración')
		expect(window.location.hash).toBe('#/resumen')
		staff.unmount()

		served.administers = true
		window.history.replaceState(null, '', '#/configuracion')
		const some = mount(App)
		await flushPromises()
		expect(menu(some).at(-1)).toBe('Configuración')
		expect(title(some)).toBe('Configuración')
		expect(some.findComponent({ name: 'GoalSettings' }).exists()).toBe(true)
		some.unmount()
	})

	it('offers «Ajustes de Estadística», the app\'s admin settings page, to an administrator only', async () => {
		const member = mount(App)
		await flushPromises()
		expect(entry(member, 'Ajustes de Estadística')).toBeUndefined()

		user.isAdmin = true
		const admin = mount(App)
		await flushPromises()
		expect(entry(admin, 'Ajustes de Estadística').attributes('href')).toBe('/index.php/settings/admin/estadistica')
	})

	it('shows an error card in place of a view whose code cannot load', async () => {
		// A chunk the server no longer serves, in a fresh App: a view keeps its
		// first load's outcome for the page's life.
		vi.doMock('./components/Goals.vue', () => {
			throw new Error('no chunk for metas')
		})
		vi.resetModules()
		const { default: FreshApp } = await import('./App.vue')
		const wrapper = mount(FreshApp)
		await flushPromises()

		await open(wrapper, 'Metas Sanitarias')
		const card = wrapper.findComponent({ name: 'NcNoteCard' })
		expect(card.exists()).toBe(true)
		expect(card.props('type')).toBe('error')
		expect(card.text()).toContain('No se pudo cargar esta vista.')
		expect(wrapper.findComponent({ name: 'SanitaryGoals' }).exists()).toBe(false)
	})

	it('asks GET planillas again after each save in «Planillas y permisos», dropping an earlier answer that arrives late', async () => {
		served.administers = true
		window.history.replaceState(null, '', '#/configuracion')
		const wrapper = mount(App)
		await vi.waitFor(() => expect(wrapper.findComponent({ name: 'PlanillaSettings' }).exists()).toBe(true))
		const held = []
		const usual = get.getMockImplementation()
		get.mockImplementation((url) => url.endsWith('/planillas') ? new Promise((resolve) => held.push(resolve)) : usual(url))
		const settings = wrapper.findComponent({ name: 'PlanillaSettings' })
		const answer = (rechazadas) => ({ data: { ocs: { data: { anio: 2026, mes: 6, rechazadas, series: [] } } } })

		settings.vm.$emit('saved')
		settings.vm.$emit('saved')
		held[1](answer(3))
		held[0](answer(7))
		await flushPromises()

		expect(wrapper.find('.app-navigation .counter-bubble__counter').text()).toBe('3')
		get.mockImplementation(usual)
	})

	it('asks GET planillas once for the menu\'s count and the Resumen\'s, and shows neither when it fails', async () => {
		// The real Resumen, in a fresh App: the other tests replace it.
		vi.doUnmock('./components/Resumen.vue')
		vi.resetModules()
		const { default: FreshApp } = await import('./App.vue')
		const asked = () => get.mock.calls.filter(([url]) => url.endsWith('/planillas')).length
		const counts = (wrapper) => wrapper.findAll('.estadistica-resumen__cuentas li').map((li) => li.text().replace(/\s+/g, ' '))

		served.rechazadas = 2
		get.mockClear()
		const wrapper = mount(FreshApp)
		await vi.waitFor(() => expect(counts(wrapper)).toHaveLength(4))
		expect(asked()).toBe(1)
		expect(counts(wrapper).at(-1)).toBe('1 de 1 planillas de junio de 2026 leídas')
		expect(wrapper.find('.app-navigation .counter-bubble__counter').text()).toBe('2')
		wrapper.unmount()

		const answers = get.getMockImplementation()
		get.mockImplementation(async (url) => url.endsWith('/planillas') ? Promise.reject(new Error('HTTP 500')) : answers(url))
		const failed = mount(FreshApp)
		await vi.waitFor(() => expect(counts(failed)).not.toHaveLength(0))
		await flushPromises()
		expect(counts(failed)).toEqual(['0 bajo la meta', '0 sobre la meta', '0 esperan un dato'])
		expect(failed.find('.app-navigation .counter-bubble__counter').exists()).toBe(false)
		expect(failed.text()).toContain('Metas Sanitarias 2026')
		failed.unmount()
		get.mockImplementation(answers)
	})
})
