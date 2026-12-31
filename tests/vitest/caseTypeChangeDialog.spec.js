// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mixin behind the dialogs that move a case onto another case type or
 * version: it lists the targets from the case endpoint, changes the case with a
 * POST, refreshes the page and closes on success, and stays open with the
 * refusal on a failure.
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const { axiosMock, emitMock } = vi.hoisted(() => ({
	axiosMock: { get: vi.fn(), post: vi.fn() },
	emitMock: vi.fn(),
}))
vi.mock('@nextcloud/axios', () => ({ default: axiosMock }))
vi.mock('@nextcloud/event-bus', () => ({ emit: emitMock }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const { caseTypeChangeDialog } =
	await import('../../src/mixins/caseTypeChangeDialog.js')

/**
 * A stand-in dialog instance: the mixin's data and methods plus what the real
 * dialog supplies.
 *
 * @param {object} [over] Extra members of the dialog.
 * @return {object} The instance.
 */
function dialog(over = {}) {
	const mixin = caseTypeChangeDialog('rebind')
	const ctx = {
		...mixin.data(),
		caseId: 'c 1',
		targetCaseId: 'c 1',
		canConfirm: true,
		confirmPayload: () => ({ target: 't2' }),
		refusalOf: (e) => `refused: ${e.message}`,
		$emit: vi.fn(),
		...over,
	}
	for (const [name, method] of Object.entries(mixin.methods)) {
		ctx[name] = method.bind(ctx)
	}
	ctx.mounted = mixin.mounted.bind(ctx)
	return ctx
}

beforeEach(() => {
	vi.clearAllMocks()
})

describe('caseTypeChangeDialog', () => {
	it('addresses the action of the case, with the id encoded', () => {
		expect(dialog().endpoint()).toBe('/apps/dossiq/api/case/c%201/rebind')
	})

	it('lists the current type and the targets when it opens', async () => {
		axiosMock.get.mockResolvedValue({
			data: { current: { id: 'a' }, targets: [{ id: 't1' }] },
		})
		const d = dialog()

		await d.mounted()

		expect(axiosMock.get).toHaveBeenCalledWith(
			'/apps/dossiq/api/case/c%201/rebind',
		)
		expect(d.current).toEqual({ id: 'a' })
		expect(d.targets).toEqual([{ id: 't1' }])
		expect(d.loading).toBe(false)
		expect(d.error).toBe('')
	})

	it('treats a malformed answer as no current type and no targets', async () => {
		axiosMock.get.mockResolvedValue({ data: { targets: 'nope' } })
		const d = dialog()

		await d.loadOptions()

		expect(d.current).toEqual({})
		expect(d.targets).toEqual([])
	})

	it('shows the refusal when the targets cannot be read, and stops loading', async () => {
		axiosMock.get.mockRejectedValue(new Error('no access'))
		const d = dialog()

		await d.loadOptions()

		expect(d.error).toBe('refused: no access')
		expect(d.loading).toBe(false)
	})

	it('changes the case, refreshes the page and closes the dialog', async () => {
		axiosMock.post.mockResolvedValue({})
		const d = dialog()

		await d.confirm()

		expect(axiosMock.post).toHaveBeenCalledWith(
			'/apps/dossiq/api/case/c%201/rebind',
			{ target: 't2' },
		)
		expect(emitMock).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(d.$emit).toHaveBeenCalledWith('close')
		expect(d.busy).toBe(false)
	})

	it('does nothing until the dialog can confirm', async () => {
		const d = dialog({ canConfirm: false })

		await d.confirm()

		expect(axiosMock.post).not.toHaveBeenCalled()
		expect(d.$emit).not.toHaveBeenCalled()
	})

	it('stays open with the refusal when the change is refused, and clears an earlier error first', async () => {
		axiosMock.post.mockRejectedValue(new Error('locked'))
		const d = dialog()
		d.error = 'old'

		await d.confirm()

		expect(d.error).toBe('refused: locked')
		expect(d.busy).toBe(false)
		expect(emitMock).not.toHaveBeenCalled()
		expect(d.$emit).not.toHaveBeenCalled()
	})
})
