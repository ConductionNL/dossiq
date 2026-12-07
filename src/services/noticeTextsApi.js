/**
 * The resident notice texts on the General tab (board DqSettingsGeneral, 'Tekst per melding').
 *
 *   GET  /apps/dossiq/api/settings/notice-texts                — the four notices
 *   PUT  /apps/dossiq/api/settings/notice-texts/{key}          — save subject and text
 *   POST /apps/dossiq/api/settings/notice-texts/{key}/restore  — the standard text back
 *   POST /apps/dossiq/api/settings/notice-texts/{key}/preview  — filled in for a case number
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The URL of the texts, or of one notice's act.
 *
 * @param {string} [key] The notice.
 * @param {string} [act] `restore` or `preview`.
 * @return {string} The URL.
 */
function url(key = '', act = '') {
	const path = ['/apps/dossiq/api/settings/notice-texts', key ? encodeURIComponent(key) : '', act].filter(Boolean).join('/')
	return generateUrl(path)
}

/**
 * The four notices with their current and standard wording.
 *
 * @return {Promise<Array<object>>} The notices.
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */
export async function listNoticeTexts() {
	const { data } = await axios.get(url())
	return Array.isArray(data?.notices) ? data.notices : []
}

/**
 * Save one notice's subject and text.
 *
 * @param {string} key The notice.
 * @param {{subject: string, body: string}} text The wording.
 * @return {Promise<object>} The notice after the save.
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */
export async function saveNoticeText(key, text) {
	const { data } = await axios.put(url(key), { subject: text.subject, body: text.body })
	return data
}

/**
 * Put one notice's standard text back.
 *
 * @param {string} key The notice.
 * @return {Promise<object>} The notice after the restore.
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */
export async function restoreNoticeText(key) {
	const { data } = await axios.post(url(key, 'restore'))
	return data
}

/**
 * The wording being edited, filled in for a case number.
 *
 * @param {string} key The notice.
 * @param {{subject: string, body: string}} text The wording.
 * @param {string} caseNumber The case number.
 * @return {Promise<{subject: string, body: string}>} The preview.
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */
export async function previewNoticeText(key, text, caseNumber) {
	const { data } = await axios.post(url(key, 'preview'), { subject: text.subject, body: text.body, caseNumber })
	return data
}
