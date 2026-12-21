// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Mount dossiq's New case dialog on Mail's page for OpenRegister's Mail panel
 * and resolve with the created case, or with null when the person cancels.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 */

import { openActionForm, useObjectStore } from '@conduction/nextcloud-vue'
import { showWarning } from '@nextcloud/dialogs'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import bundledManifest from '../manifest.json'
import pinia from '../pinia.js'
import registry from '../registry.js'
import { caseTarget, fileMailOnCase } from './fileMailOnCase.js'
import { readMailQuestions } from './mailAnswers.js'
import { actionFromMail, findNewCaseAction } from './newCaseAction.js'
import {
	prefetchFormSchema,
	prefetchReferencedObject,
} from './prefetchFormSchema.js'

import '@conduction/nextcloud-vue/css/index.css'

/**
 * Open the dialog.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 * @param {{initialData: object, mail: {values: object}}} context What the Mail panel passes: the values filled from the mail's template, and the mail's own values.
 * @return {Promise<object|null>} The created case, or null.
 */
export async function openNewCaseDialog(context) {
	const action = findNewCaseAction(bundledManifest)
	if (!action) {
		throw new Error('dossiq has no New case action')
	}
	const opened = await formFromMail(context, action)
	// The library mounts the action's dialog without its button bar and
	// resolves with the created case, or null when it closes without one.
	const created = await openActionForm(opened, { setup: installPageContext })
	if (created) {
		await fileTheMail(context, created)
	}
	return created || null
}

/**
 * The New case action, filled from the mail, with the case type's questions
 * it read on the way.
 *
 * @param {{initialData: object, mail: {values: object}}} context What the Mail panel passes.
 * @param {object} action The New case action.
 * @return {Promise<object>} The action to open.
 */
async function formFromMail(context, action) {
	const { answers, definitions } = await readFormInputs(context, action)
	const opened = actionFromMail(action, {
		...(context?.initialData || {}),
		...answers,
	})
	// The questions were read for the case type the form opens on: the
	// dialog shows them instead of reading them a second time.
	return Object.assign(
		opened,
		preloadedQuestions(context?.initialData?.caseType, definitions),
	)
}

/**
 * Read the case type's questions, the form's schema and the case type itself side by side.
 *
 * The dialog's own open reads the schema from the store and names the case
 * type from the store's copy, so it no longer waits for the questions first
 * or reads the case type again.
 *
 * @param {{initialData: object, mail: {values: object}}} context What the Mail panel passes.
 * @param {object} action The New case action.
 * @return {Promise<{answers: object, definitions: object|undefined}>} What the questions read.
 */
async function readFormInputs(context, action) {
	const caseType = context?.initialData?.caseType
	const store = useObjectStore(pinia)
	const [read] = await Promise.all([
		readMailQuestions(caseType, context?.mail?.values),
		prefetchFormSchema(store, action),
		prefetchReferencedObject(store, action.register, 'caseType', caseType),
	])
	return read
}

/**
 * The part of the action that hands the dialog the questions already read.
 *
 * @param {string} caseType The case type the form opens on.
 * @param {object|undefined} definitions The questions read, when there were any.
 * @return {object} `{ preloadedDefinitions }`, or nothing when no questions were read.
 */
function preloadedQuestions(caseType, definitions) {
	return definitions
		? {
				preloadedDefinitions: {
					caseType: { value: caseType, records: definitions },
				},
			}
		: {}
}

/**
 * Give the dialog's Vue app what CnAppRoot provides on dossiq's own pages:
 * the store, the board look, the manifest the form's pickers read, the
 * registry and the translations.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 * @param {object} app The dialog's Vue app, before it mounts.
 * @return {void}
 */
export function installPageContext(app) {
	app.use(pinia)
	app.provide('cnLook', bundledManifest.look || 'nextcloud')
	app.provide('cnManifest', bundledManifest)
	app.provide('cnRegistry', registry)
	app.provide('cnTranslate', (key) => t('dossiq', key))
	app.config.globalProperties.t = t
	app.config.globalProperties.n = n
}

/**
 * File the mail the case was made from, and its attachments, on the new case.
 * A failure leaves the case as it is and says so: the panel still connects
 * the mail to it.
 *
 * @param {object} context What the Mail panel passed (`register`, `schema`, `mail`).
 * @param {object} created The created case.
 * @return {Promise<void>}
 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-case-made-from-a-mail-keeps-the-mail-and-its-attachments
 */
export async function fileTheMail(context, created) {
	const target = caseTarget(context, created)
	const messageId = context?.mail?.messageId
	if (!target || !hasMessageId(messageId)) {
		return
	}
	try {
		await fileMailOnCase(target, messageId)
	} catch {
		showWarning(
			t(
				'dossiq',
				'The case was created, but the mail and its attachments could not be saved on it',
			),
		)
	}
}

/**
 * Whether the panel named the mail by an id.
 *
 * @param {string|number|null|undefined} messageId The mail's id as the panel passed it.
 * @return {boolean} True for an id.
 */
function hasMessageId(messageId) {
	return messageId !== undefined && messageId !== null && messageId !== ''
}
