/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the case-type dialogs share: the refusal sentences, and posting
 * Duplicate or Start a new version, then landing on the case type it made.
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { post: (...a) => mockPost(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))
vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))

const { caseTypeRefusalMessages, postAndLand } =
	await import('../../src/utils/caseTypeDialogs.js')

/**
 * A dialog-shaped object as the case-type dialogs are.
 *
 * @param {string} id The case type the dialog is about.
 * @return {object} The dialog.
 */
function dialog(id = 'ct/1') {
	const vm = {
		id,
		busy: false,
		error: '',
		refusalMessages: caseTypeRefusalMessages(),
		$emit: vi.fn(),
		$router: { push: vi.fn() },
	}
	return vm
}

describe('caseTypeRefusalMessages', () => {
	it('names a sentence for each refusal', () => {
		expect(caseTypeRefusalMessages()).toEqual({
			signIn: 'Sign in again and retry.',
			forbidden: 'Your account may not do this.',
			missing: 'This case type no longer exists.',
			generic: 'That did not work. Try again, or ask an administrator.',
		})
	})
})

describe('postAndLand', () => {
	beforeEach(() => mockPost.mockReset())

	it('posts the action, closes, and lands on the case type it made', async () => {
		const vm = dialog()
		mockPost.mockImplementationOnce(async () => {
			expect(vm.busy).toBe(true)
			return { data: { '@self': { id: 'ct-2' } } }
		})

		await postAndLand(vm, { action: 'duplicate', lost: 'lost' })

		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/case-definitions/ct%2F1/duplicate',
		)
		expect(vm.$emit).toHaveBeenCalledWith('close')
		expect(vm.$router.push).toHaveBeenCalledWith({
			name: 'CaseTypeDetail',
			params: { id: 'ct-2' },
		})
		expect(vm.busy).toBe(false)
		expect(vm.error).toBe('')
	})

	it('says the copy was lost when the answer names no case type', async () => {
		const vm = dialog()
		mockPost.mockResolvedValueOnce({ data: {} })

		await postAndLand(vm, {
			action: 'new-version',
			lost: 'The new version was made but cannot be opened.',
		})

		expect(vm.$emit).toHaveBeenCalledWith('close')
		expect(vm.$router.push).not.toHaveBeenCalled()
		expect(vm.error).toBe('The new version was made but cannot be opened.')
	})

	it('shows the refusal sentence and stays open on a refusal', async () => {
		const vm = dialog()
		mockPost.mockRejectedValueOnce({
			response: { status: 403, data: { message: '/var/www path' } },
		})

		await postAndLand(vm, { action: 'duplicate', lost: 'lost' })

		expect(vm.error).toBe('Your account may not do this.')
		expect(vm.$emit).not.toHaveBeenCalled()
		expect(vm.busy).toBe(false)
	})
})
