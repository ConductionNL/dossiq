/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { dsoErrorOf } from '../services/dsoCaseApi.js'
import { caseDialogTokenAware } from './caseDialog.js'

/**
 * A DSO case dialog that sends the case to another competent authority with
 * a note: the forward and the collaboration request.
 *
 * @param {string} noteField The data field holding the note.
 * @param {function(string, {authority: string, note: string}): Promise<unknown>} sendToDso Posts `(caseId, { authority, note })` to the DSO route.
 * @return {object} The mixin.
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
export function dsoCaseDialog(noteField, sendToDso) {
	return {
		mixins: [caseDialogTokenAware],

		data() {
			return {
				authority: '',
				[noteField]: '',
				busy: false,
				error: '',
				sent: null,
			}
		},

		computed: {
			/** @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end */
			canSend() {
				return (
					this.busy === false
					&& this.targetCaseId !== ''
					&& this.authority.trim() !== ''
					&& this[noteField].trim() !== ''
				)
			},
		},

		methods: {
			/**
			 * Send the case through the DSO route and show that it went.
			 *
			 * @return {Promise<void>}
			 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
			 */
			async send() {
				if (this.canSend) {
					await sendCase(this, { noteField, sendToDso })
				}
			},
		},
	}
}

/**
 * Send one DSO case dialog's case, keeping its busy, error and sent state.
 *
 * @param {object} vm The dialog.
 * @param {{noteField: string, sendToDso: function(string, object): Promise<unknown>}} how The field the note is in, and the route call.
 * @return {Promise<void>}
 */
async function sendCase(vm, { noteField, sendToDso }) {
	vm.busy = true
	vm.error = ''
	try {
		const authority = vm.authority.trim()
		await sendToDso(vm.targetCaseId, { authority, note: vm[noteField].trim() })
		vm.sent = authority
		vm.$emit('done', { authority })
	} catch (error) {
		vm.error = dsoErrorOf(error)
	} finally {
		vm.busy = false
	}
}
