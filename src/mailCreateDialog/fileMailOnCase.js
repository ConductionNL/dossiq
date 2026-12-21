// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * File a mail from Nextcloud Mail on a case: the message itself as an `.eml`
 * and each of its attachments, stored as the case's documents through
 * OpenRegister's own file upload for the case object (the same route the Mail
 * panel uses when an attachment is dropped on an object).
 *
 * Everything is read from Mail's own API as the signed-in user, so a mail the
 * person cannot open cannot be filed either.
 *
 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-case-made-from-a-mail-keeps-the-mail-and-its-attachments
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The name the mail itself gets on the case: its subject, made safe for a
 * file name, with `.eml`.
 *
 * @param {string} subject The mail's subject.
 * @param {number|string} messageId Mail's id of the message, for a mail without subject.
 * @return {string}
 */
export function emlFileName(subject, messageId) {
	const safe = String(subject || '')
		// eslint-disable-next-line no-control-regex
		.replace(/[\\/:*?"<>|\u0000-\u001f]+/g, ' ')
		.replace(/\s+/g, ' ')
		.trim()
		.slice(0, 120)
		.trim()
	return (safe !== '' ? safe : `mail-${messageId}`) + '.eml'
}

/**
 * The register, schema and id of the created case, as OpenRegister's file
 * upload for an object names them.
 *
 * @param {object} context What the Mail panel passed to the dialog (`register`, `schema`).
 * @param {object} created The created case.
 * @return {{register: string, schema: string, id: string}|null}
 */
export function caseTarget(context, created) {
	const self = created?.['@self'] || {}
	const register = context?.register?.id ?? self.register
	const schema = context?.schema?.id ?? self.schema
	const id = caseIdOf(created, self)
	return isComplete({ register, schema, id })
		? { register: String(register), schema: String(schema), id: String(id) }
		: null
}

/**
 * The id of a created case, from `id`, `uuid` or `@self`.
 *
 * @param {object|undefined} created The created case.
 * @param {object} self The case's `@self` block.
 * @return {string|number|undefined} The id, when there is one.
 */
function caseIdOf(created, self) {
	return created?.id || created?.uuid || self.id
}

/**
 * Whether the register, schema and case id are all present.
 *
 * @param {object} refs The references to check.
 * @param {string|number|null|undefined} refs.register The register reference.
 * @param {string|number|null|undefined} refs.schema The schema reference.
 * @param {string|number|null|undefined} refs.id The case id.
 * @return {boolean}
 */
function isComplete({ register, schema, id }) {
	return !isAbsent(register) && !isAbsent(schema) && Boolean(id)
}

/**
 * Whether a reference is missing: undefined or null, while 0 still counts.
 *
 * @param {string|number|null|undefined} value The reference.
 * @return {boolean}
 */
function isAbsent(value) {
	return value === undefined || value === null
}

/**
 * Download one file as a `File`, named and typed as given or as the download says.
 *
 * @param {string} url Where to read it.
 * @param {string} fileName The name it gets.
 * @param {string} mime The type it gets, when known.
 * @return {Promise<File>}
 */
async function download(url, fileName, mime) {
	const response = await fetch(url, { credentials: 'same-origin' })
	if (!response.ok) {
		throw new Error(
			`Download of ${fileName} failed with status ${response.status}`,
		)
	}
	const blob = await response.blob()
	return new File([blob], fileName, {
		type: mime || blob.type || 'application/octet-stream',
	})
}

/**
 * The files a mail puts on a case: the message as `.eml` first, then each
 * attachment.
 *
 * @param {number|string} messageId Mail's id of the message.
 * @return {Promise<Array<File>>}
 */
export async function mailFiles(messageId) {
	const { data: message } = await axios.get(
		generateUrl('/apps/mail/api/messages/{id}', { id: messageId }),
		{ timeout: 10000 },
	)
	const files = [
		await download(
			generateUrl('/apps/mail/api/messages/{id}/export', { id: messageId }),
			emlFileName(message?.subject, messageId),
			'message/rfc822',
		),
	]
	for (const attachment of message?.attachments || []) {
		if (!attachment?.downloadUrl) {
			continue
		}
		files.push(
			await download(
				attachment.downloadUrl,
				attachment.fileName || `attachment-${attachment.id}`,
				attachment.mime,
			),
		)
	}
	return files
}

/**
 * File the mail and its attachments on the case.
 *
 * @param {{register: string, schema: string, id: string}} target The case.
 * @param {number|string} messageId Mail's id of the message.
 * @return {Promise<number>} How many files were filed.
 */
export async function fileMailOnCase(target, messageId) {
	const files = await mailFiles(messageId)
	const formData = new FormData()
	for (const file of files) {
		formData.append('files[]', file)
	}
	await axios.post(
		generateUrl(
			'/apps/openregister/api/v1/objects/{register}/{schema}/{id}/files-multipart',
			target,
		),
		formData,
		{ headers: { 'Content-Type': 'multipart/form-data' }, timeout: 30000 },
	)
	return files.length
}
