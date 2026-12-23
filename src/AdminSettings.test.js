import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import AdminSettings from './AdminSettings.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({ firstYear: 2023, chosen: null, earliest: 2009, currentYear: 2026 }),
}))

/** One (año, serie) as AdminController::ingests() serves it (IngestState::toClient). */
function ingest(anio, rowCount) {
	return {
		anio,
		serie: 'A',
		origin: 'deis',
		rowCount,
		fechaCorte: `${anio}-08`,
		incomplete: false,
		detail: null,
		pending: false,
		lastAttempt: 1790000000,
		lastSuccess: 1790000000,
		lastError: null,
	}
}

/** Its dictionary row (Catalog::status). */
function dictionary(anio, fields) {
	return { anio, serie: 'A', file: null, codes: 0, unmapped: 0, labelsFrom: null, error: null, checkedAt: 1790000000, ...fields }
}

/** No PIV loaded and no establishment configured (PivImporter::status). */
const NO_PIV = { cortes: [], local: null }

/** No planilla folder chosen yet (Planillas::status). */
const NO_PLANILLAS = { folder: null, owner: null, error: null, files: [] }

/** The section, mounted over one ingests() answer, once that answer has rendered. ingests() always answers piv, planillas and archivos. */
async function section(data) {
	axios.get.mockResolvedValueOnce({ data: { piv: NO_PIV, planillas: NO_PLANILLAS, archivos: [], ...data } })
	const wrapper = mount(AdminSettings)
	await flushPromises()
	return wrapper
}

const deis = { online: true, checkedAt: 1790000000, errors: null }

describe('AdminSettings — the formularios del DEIS', () => {
	it('lists the version in use per serie and what failed', async () => {
		const wrapper = await section({
			ingests: [],
			dictionaries: [],
			register: { origin: null, year: null, loadedAt: null, rows: 0 },
			deis,
			forms: {
				inUse: [{ serie: 'A', name: 'SA_27_V1.0', since: 1790000000 }, { serie: 'BM', name: null, since: null }],
				failures: [{ name: 'SA_27_V1.1', reason: 'El DEIS no publica su diccionario.' }],
				error: null,
			},
		})

		expect(wrapper.text()).toContain('Serie A, SA_27_V1.0; Serie BM, ninguno.')
		expect(wrapper.text()).toContain('SA_27_V1.1 no está en uso. El DEIS no publica su diccionario.')
		wrapper.unmount()
	})
})

describe('AdminSettings — what the ingest state says (a6)', () => {
	it('shows each row\'s códigos «sin descripción» and whose labels a year borrows', async () => {
		const wrapper = await section({
			ingests: [ingest(2026, 4898561), ingest(2016, 1200000)],
			dictionaries: [
				dictionary(2026, { file: 'DICCIONARIO CODIGOS SA_26_V1.2.xlsm', codes: 3471, unmapped: 3, labelsFrom: 2026 }),
				dictionary(2016, { codes: 0, unmapped: 12, labelsFrom: 2017 }),
			],
			register: { origin: 'deis', year: 2025, loadedAt: 1790000000, rows: 5563 },
			deis,
		})

		const rows = wrapper.findAll('tbody tr').map((row) => row.text())
		expect(rows[0]).toContain('3')
		expect(rows[0]).toContain('Cargado')
		expect(wrapper.text()).toContain('sus códigos usan las etiquetas del diccionario de 2017')
		expect(wrapper.text()).toContain('En uso la 2025 del DEIS: 5.563 establecimientos')
		wrapper.unmount()
	})

	it('says why a dictionary could not be read', async () => {
		const wrapper = await section({
			ingests: [ingest(2026, 10)],
			dictionaries: [dictionary(2026, { error: 'El diccionario X no se pudo leer: no es una planilla.' })],
			register: { origin: null, year: null, loadedAt: null, rows: 0 },
			deis,
		})

		expect(wrapper.text()).toContain('Diccionario: El diccionario X no se pudo leer')
		expect(wrapper.text()).toContain('Todavía no se ha cargado')
		wrapper.unmount()
	})
})

describe('AdminSettings — where each year came from, and narrowing the window', () => {
	afterEach(() => {
		vi.resetAllMocks()
	})

	it('says whether each (año, serie) came from DEIS or from a file loaded by hand', async () => {
		const wrapper = await section({
			ingests: [ingest(2026, 10), { ...ingest(2025, 10), origin: 'archivo' }, { ...ingest(2024, 0), origin: '' }],
			dictionaries: [],
			register: { origin: null, year: null, loadedAt: null, rows: 0 },
			deis,
		})

		expect(wrapper.findAll('thead th').map((th) => th.text())).toContain('Origen')
		const rows = wrapper.findAll('tbody tr').map((row) => row.text())
		expect(rows[0]).toContain('DEIS')
		expect(rows[1]).toContain('Archivo cargado a mano')
		expect(rows[2]).toContain('—')
		wrapper.unmount()
	})

	/** The section over 2023–2026, with 2023 Serie P still waiting to load. */
	async function narrowing() {
		return section({
			ingests: [ingest(2026, 10), ingest(2024, 10), ingest(2023, 10), { ...ingest(2023, 0), serie: 'P', pending: true }],
			dictionaries: [],
			register: { origin: null, year: null, loadedAt: null, rows: 0 },
			deis,
		})
	}

	it('asks before a later first year lets go of years already loaded or waiting, and saves nothing on no', async () => {
		const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false)
		const wrapper = await narrowing()

		wrapper.vm.firstYear = '2025'
		await wrapper.vm.save()

		expect(confirm).toHaveBeenCalledTimes(1)
		expect(confirm.mock.calls[0][0]).toBe('Al empezar en 2025 se quitarán las cifras REM de 2023 y 2024, y lo que espera cargarse de esos años. ¿Guardar igual?')
		expect(axios.put).not.toHaveBeenCalled()
		confirm.mockRestore()
		wrapper.unmount()
	})

	it('saves once the person confirms, and asks nothing when the window only widens', async () => {
		const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(true)
		const wrapper = await narrowing()
		axios.put.mockResolvedValue({ data: { firstYear: 2024, chosen: 2024, earliest: 2009, currentYear: 2026 } })
		axios.get.mockResolvedValue({ data: { ingests: [], dictionaries: [], register: null, deis, piv: NO_PIV, planillas: NO_PLANILLAS, archivos: [] } })

		wrapper.vm.firstYear = '2024'
		await wrapper.vm.save()
		expect(confirm.mock.calls[0][0]).toBe('Al empezar en 2024 se quitarán las cifras REM de 2023, y lo que espera cargarse de esos años. ¿Guardar igual?')
		expect(axios.put).toHaveBeenCalledTimes(1)

		wrapper.vm.firstYear = '2015'
		await wrapper.vm.save()
		expect(confirm).toHaveBeenCalledTimes(1)
		expect(axios.put).toHaveBeenCalledTimes(2)
		confirm.mockRestore()
		wrapper.unmount()
	})
})

/** The 2025 corte as PivImporter::cortes() serves it. */
const CORTE = { corte: '2025-12-31', rows: 35862, establishments: 2091, inscritos: 15788220, loadedAt: 1790000000 }

/** One cell of the establishment's figures (PivImporter::status, local.cells). */
function cell(edad, sexo, fonasa, manual = null, corte = '2025-12-31') {
	return { corte, edad, sexo, fonasa, manual }
}

/** The grid's input for a cell, by the name a screen reader gives it. */
function input(wrapper, name) {
	return wrapper.find(`input[aria-label="${name}"]`)
}

/**
 * The page's last «Guardar»: the PIV's.
 */
function lastSave(wrapper) {
	return wrapper.findAll('button').filter((button) => button.text() === 'Guardar').at(-1)
}

describe('AdminSettings — the PIV (a11)', () => {
	afterEach(() => {
		vi.clearAllMocks()
		delete window.OC
	})

	it('lists FONASA\'s cortes, and without an establishment offers nothing to type', async () => {
		const wrapper = await section({ ingests: [], dictionaries: [], register: null, deis, piv: { cortes: [CORTE], local: null } })

		expect(wrapper.text()).toContain('Corte al 31-12-2025: 2.091 establecimientos, 15.788.220 inscritos con tramo de edad')
		expect(wrapper.text()).toContain('Sin un establecimiento configurado no hay población propia que escribir.')
		expect(wrapper.findAll('input.estadistica-admin__cell')).toHaveLength(0)
		wrapper.unmount()
	})

	it('says no corte is loaded yet, and where to load one', async () => {
		const wrapper = await section({ ingests: [], dictionaries: [], register: null, deis })

		expect(wrapper.text()).toContain('Todavía no hay ningún corte de FONASA cargado. Elige el CSV en «Cargar un archivo a mano»')
		wrapper.unmount()
	})

	it('shows FONASA\'s figure in gray beside what was typed, for the corte a meta of this year reads', async () => {
		const wrapper = await section({
			ingests: [],
			dictionaries: [],
			register: null,
			deis,
			piv: {
				cortes: [CORTE],
				local: { deisCode: '900001', cells: [cell(20, 'M', 812), cell(20, 'H', 790, 800), cell(20, 'M', 5, 6, '2024-12-31')] },
			},
		})

		expect(wrapper.text()).toContain('código DEIS 900001')
		expect(input(wrapper, 'Mujeres de 20 a 29 años').attributes('placeholder')).toBe('812')
		expect(input(wrapper, 'Mujeres de 20 a 29 años').element.value).toBe('')
		expect(input(wrapper, 'Hombres de 20 a 29 años').element.value).toBe('800')
		expect(input(wrapper, 'Mujeres de 0 a 9 años').attributes('placeholder')).toBe('—')

		await wrapper.find('.estadistica-admin__year input').setValue('2024')
		expect(input(wrapper, 'Mujeres de 20 a 29 años').element.value).toBe('6')
		expect(input(wrapper, 'Hombres de 20 a 29 años').element.value).toBe('')
		wrapper.unmount()
	})

	it('saves only the typed cells, and shows what the server kept', async () => {
		const local = { deisCode: '900001', cells: [cell(20, 'H', 790, 800)] }
		const wrapper = await section({ ingests: [], dictionaries: [], register: null, deis, piv: { cortes: [CORTE], local } })
		axios.put.mockResolvedValueOnce({
			data: { cortes: [CORTE], local: { deisCode: '900001', cells: [cell(0, 'M', null, 4200), cell(20, 'H', 790, 800)] } },
		})

		await input(wrapper, 'Mujeres de 0 a 9 años').setValue('4200')
		await lastSave(wrapper).trigger('click')
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith('/apps/estadistica/admin/piv', {
			year: 2025,
			cells: [{ edad: 0, sexo: 'M', inscritos: 4200 }, { edad: 20, sexo: 'H', inscritos: 800 }],
		})
		expect(wrapper.text()).toContain('Guardado.')
		expect(input(wrapper, 'Mujeres de 0 a 9 años').element.value).toBe('4200')
		wrapper.unmount()
	})

	it('refuses a figure that is not a whole number before asking the server', async () => {
		const wrapper = await section({
			ingests: [],
			dictionaries: [],
			register: null,
			deis,
			piv: { cortes: [], local: { deisCode: '900001', cells: [] } },
		})

		await input(wrapper, 'Hombres de 80 a más años').setValue('-3')
		await lastSave(wrapper).trigger('click')
		await flushPromises()

		expect(axios.put).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('Hombres de 80 a más años: escribe un número entero, o deja la casilla en blanco.')
		wrapper.unmount()
	})

	it('says what a dropped FONASA file brought, and reads the cortes again', async () => {
		const wrapper = await section({ ingests: [], dictionaries: [], register: null, deis })
		window.OC = { dialogs: { filepicker: (title, pick) => pick('/Inscritos APS 2025 12.csv') } }
		axios.post.mockResolvedValueOnce({
			data: { piv: { cortes: ['2025-12-31'], establishments: 2091, inscritos: 15788220, unknownAge: 3642 } },
		})
		axios.get.mockResolvedValueOnce({ data: { ingests: [], dictionaries: [], register: null, deis, piv: { cortes: [CORTE], local: null }, planillas: NO_PLANILLAS, archivos: [] } })

		await wrapper.findAll('button').find((button) => button.text() === 'Elegir un archivo en Archivos…').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith('/apps/estadistica/admin/drop', { path: '/Inscritos APS 2025 12.csv' })
		expect(wrapper.text()).toContain('Recibida la población inscrita de FONASA, corte al 31-12-2025: 2.091 establecimientos, 15.788.220 inscritos, ya en uso.')
		expect(wrapper.text()).toContain('3.642 inscritos sin tramo de edad no entran en ningún denominador.')
		expect(wrapper.text()).toContain('Corte al 31-12-2025: 2.091 establecimientos')
		wrapper.unmount()
	})
})

const noMore = { ingests: [], dictionaries: [], register: null, deis }

describe('AdminSettings — a metas file (a9)', () => {
	afterEach(() => {
		vi.clearAllMocks()
		delete window.OC
	})

	it('says what a dropped metas file brought', async () => {
		const wrapper = await section(noMore)
		window.OC = { dialogs: { filepicker: (title, pick) => pick('/metas-2027.json') } }
		axios.post.mockResolvedValueOnce({ data: { metas: { anio: 2027, version: 1, indicadores: 1 } } })
		axios.get.mockResolvedValueOnce({ data: { ...noMore, piv: NO_PIV, planillas: NO_PLANILLAS, archivos: [] } })

		await wrapper.findAll('button').find((button) => button.text() === 'Elegir un archivo en Archivos…').trigger('click')
		await flushPromises()

		expect(wrapper.text()).toContain('Recibidas las metas de 2027 (versión 1): 1 meta, ya en uso.')
		wrapper.unmount()
	})
})

describe('AdminSettings — the planilla folder and each planilla\'s state (ADR-0010)', () => {
	afterEach(() => {
		vi.resetAllMocks()
		delete window.OC
	})

	const planillas = {
		folder: '/Planillas REM',
		owner: 'estadistica',
		error: null,
		files: [
			{ name: 'marzo corregida.xlsm', mtime: 1790000060, state: 'leido', serie: 'A', anio: 2026, mes: 3, error: null },
			{ name: 'marzo.xlsm', mtime: 1790000000, state: 'reemplazado', serie: 'A', anio: 2026, mes: 3, error: null },
			{ name: 'otro cesfam.xlsm', mtime: 1790000000, state: 'rechazado', serie: null, anio: null, mes: null, error: 'La planilla es del establecimiento 900002, no del configurado en esta instalación (900001).' },
			{ name: 'en blanco.xlsm', mtime: 1790000000, state: 'en_llenado', serie: 'A', anio: 2027, mes: null, error: null },
		],
	}

	it('lists every file: read with its serie and month, superseded, or refused with the reason, or blank', async () => {
		const wrapper = await section({ ingests: [], dictionaries: [], register: null, deis, planillas })

		expect(wrapper.text()).toContain('Carpeta: «/Planillas REM», en los archivos de estadistica.')
		const rows = wrapper.findAll('.estadistica-admin__planillas tbody tr').map((row) => row.text())
		expect(rows).toHaveLength(4)
		expect(rows[0]).toContain('marzo corregida.xlsm')
		expect(rows[0]).toContain('Leída: Serie A, marzo de 2026')
		expect(rows[1]).toContain('Reemplazada por una más reciente de la Serie A, marzo de 2026')
		expect(rows[2]).toContain('Rechazada: La planilla es del establecimiento 900002')
		expect(rows[3]).toContain('En llenado')
		wrapper.unmount()
	})

	it('says when the chosen folder cannot be reached', async () => {
		const error = 'No se encuentra la carpeta de planillas elegida: se borró, o quien la eligió ya no tiene acceso a ella. Elige otra.'
		const wrapper = await section({ ingests: [], dictionaries: [], register: null, deis, planillas: { ...NO_PLANILLAS, owner: 'estadistica', error } })

		expect(wrapper.text()).toContain(error)
		wrapper.unmount()
	})

	it('chooses the folder with the platform\'s picker and hands over its path', async () => {
		window.OC = { dialogs: { FILEPICKER_TYPE_CHOOSE: 1, filepicker: vi.fn((title, choose) => choose('/Planillas REM')) } }
		axios.put.mockResolvedValueOnce({ data: { ...NO_PLANILLAS, folder: '/Planillas REM', owner: 'admin' } })
		const wrapper = await section({ ingests: [], dictionaries: [], register: null, deis })

		expect(wrapper.text()).toContain('Todavía no hay una carpeta de planillas elegida.')
		await wrapper.findAll('button').find((button) => button.text() === 'Elegir la carpeta en Archivos…').trigger('click')
		await flushPromises()

		expect(window.OC.dialogs.filepicker.mock.calls[0][3]).toEqual(['httpd/unix-directory'])
		expect(axios.put).toHaveBeenCalledWith('/apps/estadistica/admin/planillas', { path: '/Planillas REM' })
		expect(wrapper.text()).toContain('Carpeta: «/Planillas REM», en los archivos de admin.')
		expect(wrapper.text()).toContain('Sus planillas se leen en la próxima hora.')
		wrapper.unmount()
	})
})

describe('AdminSettings — a REM load without an establishment (#197)', () => {
	const answer = { ingests: [], dictionaries: [], register: { origin: null, year: null, loadedAt: null, rows: 0 }, deis }
	const why = 'No se carga ninguna cifra REM porque falta configurar el establecimiento'

	it('says why nothing is loaded', async () => {
		const wrapper = await section(answer)

		expect(wrapper.text()).toContain(why)
		wrapper.unmount()
	})

	it('says nothing of it once a code is set', async () => {
		const wrapper = await section({ ...answer, piv: { cortes: [], local: { deisCode: '900001', cells: [] } } })

		expect(wrapper.text()).not.toContain(why)
		wrapper.unmount()
	})

	it('says nothing of it when the state could not be read', async () => {
		axios.get.mockRejectedValueOnce(new Error('sin respuesta'))
		const wrapper = mount(AdminSettings)
		await flushPromises()

		expect(wrapper.text()).not.toContain(why)
		wrapper.unmount()
	})
})
