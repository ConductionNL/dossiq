// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { caseIdFromLocation } from './savedMail.js'

/**
 * The clicked node: the last object argument, or the `item` it wraps.
 *
 * @param {Array<unknown>} args The dispatch arguments.
 * @return {object|null} The node.
 * @spec openspec/specs/case-management/spec.md
 */
function clickedNode(args) {
	const objects = args.filter(isObject)
	return objects.length === 0 ? null : itemOf(objects[objects.length - 1])
}

/**
 * Whether a value is an object (not null).
 *
 * @param {unknown} value The value.
 * @return {boolean}
 * @spec openspec/specs/case-management/spec.md
 */
function isObject(value) {
	return value !== null && typeof value === 'object'
}

/**
 * A node argument's wrapped `item` when it has one, else the argument.
 *
 * @param {object} arg The argument.
 * @return {object} The node.
 * @spec openspec/specs/case-management/spec.md
 */
function itemOf(arg) {
	return isObject(arg.item) ? arg.item : arg
}

/**
 * The file id of a clicked node, 0 without one.
 *
 * @param {object|null} node The node.
 * @return {number} The id.
 * @spec openspec/specs/case-management/spec.md
 */
function fileIdOf(node) {
	return Number(node?.fileid ?? node?.fileId ?? 0)
}

/**
 * Whether a file id and the case of the page name a case file.
 *
 * @param {number} fileId The file id.
 * @param {string} caseId The case, '' off a case page.
 * @return {boolean}
 * @spec openspec/specs/case-management/spec.md
 */
function isCaseFile(fileId, caseId) {
	return Number.isFinite(fileId) && fileId > 0 && caseId !== ''
}

/**
 * The editor link of the server's answer.
 *
 * @param {object} data The answer.
 * @return {string} The link.
 * @throws {Error} When the answer holds no link.
 * @spec openspec/specs/case-management/spec.md
 */
function editorUrlOf(data) {
	if (typeof data?.url !== 'string' || data.url === '') {
		throw new Error('no editor link')
	}
	return data.url
}

/**
 * Asks the server to share a case file for editing; its editor link.
 *
 * @param {string} caseId The case.
 * @param {number} fileId The file.
 * @return {Promise<string>} The link.
 * @throws {Error} When the server refuses or answers no link.
 * @spec openspec/specs/case-management/spec.md
 */
async function editorLinkFor(caseId, fileId) {
	const { data } = await axios.post(
		generateUrl(
			`/apps/dossiq/api/cases/${encodeURIComponent(caseId)}/files/${fileId}/editor`,
		),
	)
	return editorUrlOf(data)
}

/**
 * The sentence a refusal is shown with: the server's, else a general one.
 *
 * @param {object} error The request's error.
 * @return {string} The sentence.
 * @spec openspec/specs/case-management/spec.md
 */
function refusalOf(error) {
	return (
		error?.response?.data?.error
		|| t('dossiq', 'This file could not be opened for editing.')
	)
}

/**
 * Row-action handler for the case Files tab: open the file in the editor.
 *
 * The server checks the case and the file, shares that one file with the
 * caller for editing, and answers with the Files app link that opens it in
 * the editor the instance has for its type. A refusal is shown as the
 * server's sentence.
 *
 * @param {...object} args The dispatch arguments; CnFilesBrowser appends the node last.
 * @return {Promise<void>}
 * @spec openspec/specs/case-management/spec.md
 */
export async function openCaseFileInEditor(...args) {
	const fileId = fileIdOf(clickedNode(args))
	const caseId = caseIdFromLocation()
	if (!isCaseFile(fileId, caseId)) {
		showError(t('dossiq', 'This file is not on a case.'))
		return
	}

	try {
		window.location.assign(await editorLinkFor(caseId, fileId))
	} catch (e) {
		showError(refusalOf(e))
	}
}
