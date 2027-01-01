/**
 * SPDX-FileCopyrightText: 2026 APS Conecta
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { describe, expect, it, vi } from 'vitest'
import { ocsMessageFrom } from './api.js'

vi.mock('@nextcloud/axios', () => ({ default: {} }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (url) => url }))

describe('ocsMessageFrom', () => {
	it('reads a refusal\'s Spanish sentence inside the OCS envelope', async () => {
		const refused = { response: { status: 422, data: { ocs: { meta: { status: 'failure' }, data: { message: 'No existe el grupo.' } } } } }

		await expect(ocsMessageFrom(refused, 'otra cosa')).resolves.toBe('No existe el grupo.')
		await expect(ocsMessageFrom(new Error('Network Error'), 'Sin conexión.')).resolves.toBe('Sin conexión.')
	})

	it('reads it in the answer to a request for a file, which comes as a Blob', async () => {
		const refused = (text) => ({ response: { data: new Blob([text]) } })

		await expect(ocsMessageFrom(refused('{"ocs":{"data":{"message":"Ese mes no existe."}}}'), 'otra cosa')).resolves.toBe('Ese mes no existe.')
		await expect(ocsMessageFrom(refused('<html>'), 'Sin conexión.')).resolves.toBe('Sin conexión.')
	})
})
