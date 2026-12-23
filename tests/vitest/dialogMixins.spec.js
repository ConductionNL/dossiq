// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dialog mixins: which case or case type a dialog acts on, the DSO send
 * gesture, and the form editors that validate before they emit.
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { post: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))

const { caseDialogFromRoute, caseDialogResolved, caseDialogTokenAware } =
	await import('../../src/mixins/caseDialog.js')
const { caseTypeDialog } = await import('../../src/mixins/caseTypeDialog.js')
const { dsoCaseDialog } = await import('../../src/mixins/dsoCaseDialog.js')
const { formEditor, savingFormEditor } =
	await import('../../src/mixins/formEditor.js')

describe('caseDialog', () => {
	it('takes the case from its prop, else from the route', () => {
		const targetCaseId = caseDialogFromRoute.computed.targetCaseId

		expect(
			targetCaseId.call({ caseId: 'c1', $route: { params: { id: 'r1' } } }),
		).toBe('c1')
		expect(
			targetCaseId.call({ caseId: '', $route: { params: { id: 7 } } }),
		).toBe('7')
		expect(targetCaseId.call({ caseId: '' })).toBe('')
	})

	it('reads an unresolved @token prop as the route case', () => {
		const route = { params: { id: 'r2' } }

		expect(
			caseDialogTokenAware.computed.targetCaseId.call({
				caseId: '@case',
				$route: route,
			}),
		).toBe('r2')
		expect(
			caseDialogResolved.computed.resolvedCaseId.call({
				caseId: '@case',
				$route: route,
			}),
		).toBe('r2')
		expect(
			caseDialogResolved.computed.resolvedCaseId.call({
				caseId: 'c3',
				$route: route,
			}),
		).toBe('c3')
	})
})

describe('caseTypeDialog', () => {
	it('acts on the case type prop, else the route one, and carries the refusal sentences', () => {
		expect(
			caseTypeDialog.computed.id.call({
				caseTypeId: 'ct-1',
				$route: { params: { id: 'r' } },
			}),
		).toBe('ct-1')
		expect(
			caseTypeDialog.computed.id.call({
				caseTypeId: '',
				$route: { params: { id: 'r' } },
			}),
		).toBe('r')
		expect(caseTypeDialog.computed.refusalMessages.call({}).forbidden).toBe(
			'Your account may not do this.',
		)
	})
})

describe('dsoCaseDialog', () => {
	/**
	 * A dialog built from the mixin over a send function.
	 *
	 * @param {Function} send The DSO call.
	 * @return {object} The dialog.
	 */
	function dialog(send) {
		const mixin = dsoCaseDialog('reason', send)
		const vm = { ...mixin.data(), targetCaseId: 'case-1', $emit: vi.fn() }
		Object.defineProperty(vm, 'canSend', {
			get: () => mixin.computed.canSend.call(vm),
		})
		vm.send = mixin.methods.send.bind(vm)
		return vm
	}

	it('sends only with a case, an authority and a note', async () => {
		const send = vi.fn()
		const vm = dialog(send)

		vm.authority = 'gm0363'
		expect(vm.canSend).toBe(false)
		await vm.send()
		expect(send).not.toHaveBeenCalled()

		vm.reason = '   '
		expect(vm.canSend).toBe(false)
	})

	it('sends the trimmed authority and note, and says it was sent', async () => {
		const send = vi.fn().mockResolvedValue({})
		const vm = dialog(send)
		vm.authority = ' gm0363 '
		vm.reason = ' Niet bevoegd '

		await vm.send()

		expect(send).toHaveBeenCalledWith('case-1', {
			authority: 'gm0363',
			note: 'Niet bevoegd',
		})
		expect(vm.sent).toBe('gm0363')
		expect(vm.$emit).toHaveBeenCalledWith('done', { authority: 'gm0363' })
		expect(vm.busy).toBe(false)
	})

	it('shows the DSO refusal in words and stays open', async () => {
		const vm = dialog(vi.fn().mockRejectedValue({ response: { status: 403 } }))
		vm.authority = 'gm0363'
		vm.reason = 'x'

		await vm.send()

		expect(vm.error).toBe('You may not change this case.')
		expect(vm.sent).toBeNull()
		expect(vm.$emit).not.toHaveBeenCalled()
		expect(vm.busy).toBe(false)
	})
})

describe('formEditor', () => {
	/**
	 * A form-editor-shaped object.
	 *
	 * @param {object} mixin The editor mixin.
	 * @param {object} errors What formErrors() answers.
	 * @return {object} The editor.
	 */
	function editor(mixin, errors) {
		const vm = {
			form: { title: 'A' },
			errors: null,
			formErrors: () => errors,
			$emit: vi.fn(),
			saving: false,
		}
		vm.validate = formEditor.methods.validate.bind(vm)
		vm.emitWhileSaving = (event, payload) => vm.$emit(event, payload)
		vm.save = mixin.methods.save.bind(vm)
		return vm
	}

	it('emits a copy of the form when it validates', () => {
		const vm = editor(formEditor, {})

		vm.save()

		expect(vm.errors).toEqual({})
		expect(vm.$emit).toHaveBeenCalledWith('save', { title: 'A' })
		expect(vm.$emit.mock.calls[0][1]).not.toBe(vm.form)
	})

	it('keeps the errors and emits nothing when it does not', async () => {
		const plain = editor(formEditor, { title: 'Required' })
		plain.save()
		expect(plain.errors).toEqual({ title: 'Required' })
		expect(plain.$emit).not.toHaveBeenCalled()

		const saving = editor(savingFormEditor, { title: 'Required' })
		await saving.save()
		expect(saving.$emit).not.toHaveBeenCalled()
	})

	it('emits through the saving emitter in the saving editor', async () => {
		const vm = editor(savingFormEditor, {})

		await vm.save()

		expect(vm.$emit).toHaveBeenCalledWith('save', { title: 'A' })
	})
})
