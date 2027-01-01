// The per-app binding of the shared error shape (aps-common js/api.js, synced
// into src/aps by `make aps-sync`): one prefix, never the raw exception.
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { loggers, messageFrom } from './aps/api.js'

const { safeError, warnError } = loggers('estadistica')

/**
 * The page reads the same OCS surface suite apps and M3 read (ApiController),
 * so there is one set of numbers. @nextcloud/axios sends the session's
 * request token, which passes the CSRF check on an OCS route as on any other
 * (SecurityMiddleware), and axios's default Accept asks for JSON
 * (Request::getFormat). The payload sits inside the OCS envelope.
 *
 * @param path
 */
const ocsUrl = (path) => generateOcsUrl(`/apps/estadistica/api/v1/${path}`)

/**
 *
 * @param path
 * @param params
 */
export async function ocsGet(path, params = {}) {
	const { data } = await axios.get(ocsUrl(path), { params })
	return data.ocs.data
}

/**
 * Saves the file a route answers with, under the name the server gives it.
 *
 * @param path
 * @param params
 */
export async function ocsSave(path, params) {
	const { data, headers } = await axios.get(ocsUrl(path), { params, responseType: 'blob' })
	const href = URL.createObjectURL(data)
	const [, download] = headers['content-disposition'].match(/filename="?([^";]+)/)
	Object.assign(document.createElement('a'), { href, download }).click()
	// Safari reads it after the click.
	setTimeout(() => URL.revokeObjectURL(href), 60_000)
}

/**
 *
 * @param path
 * @param body
 */
export async function ocsPost(path, body) {
	const { data } = await axios.post(ocsUrl(path), body)
	return data.ocs.data
}

/**
 * messageFrom, one envelope deeper: an OCS refusal carries its Spanish
 * sentence at ocs.data.message (ApiController::refuse), in a Blob when a file
 * was asked for.
 *
 * @param error
 * @param fallback
 */
export async function ocsMessageFrom(error, fallback) {
	let body = error?.response?.data
	if (body instanceof Blob) {
		try {
			body = JSON.parse(await body.text())
		} catch {
			return fallback
		}
	}
	return messageFrom({ response: { data: body?.ocs?.data } }, fallback)
}

export { messageFrom, safeError, warnError }
