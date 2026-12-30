/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The post of a case page action dialog (Plan follow-up, Start flow): keep
 * the dialog's busy and error state, refresh the page and close on success,
 * and show the refusal in words on failure.
 *
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */

import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { caseActionRefusalOf } from './caseActionsHelpers.js'

/**
 * Post one case action from a dialog.
 *
 * @param {object} vm The dialog: its `busy` and `error` are kept, `close` is emitted on success.
 * @param {object} post The post.
 * @param {string} post.url The route.
 * @param {object} post.body The posted body.
 * @return {Promise<void>}
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
export async function postCaseAction(vm, { url, body }) {
	vm.busy = true
	vm.error = ''
	try {
		await axios.post(url, body)
		emit('cn:page:refresh')
		vm.$emit('close')
	} catch (err) {
		vm.error = caseActionRefusalOf(err)
	} finally {
		vm.busy = false
	}
}
