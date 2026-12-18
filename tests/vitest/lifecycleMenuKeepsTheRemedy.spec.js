// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lifecycle menu keeps a declared remedy whichever opener shows it
 * (dossiq #5386): Next step, Suspend the term and the Mine view pass no
 * `actDialogs`, and a case type without a declared remedy id gets its kind
 * (`bezwaar`) as id. Both still list the remedy and open its own dialog.
 *
 * @spec openspec/specs/remedy-lodging/spec.md#requirement-the-lifecycle-menu-offers-the-remedies-the-case-type-declares
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({
	showWarning: vi.fn(),
	showSuccess: vi.fn(),
	showError: vi.fn(),
}))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))

const { methods } = (await import('../../src/dialogs/CaseLifecycleMenuDialog.vue'))
	.default

const ENTRIES = [
	{ kind: 'transition', id: 'to-review' },
	{ kind: 'remedy', id: 'objection' },
	{ kind: 'remedy', id: 'bezwaar' },
	{ kind: 'remedy', id: 'no-dialog-for-this' },
]

describe('lifecycle menu remedies', () => {
	it('keeps objection and bezwaar remedies when the opener names no dialogs', () => {
		const kept = methods.withOwnDialogs
			.call({ actDialogs: {} }, ENTRIES)
			.map((entry) => entry.id)
		expect(kept).toEqual(['to-review', 'objection', 'bezwaar'])
	})

	it('keeps them when the opener passes no actDialogs at all', () => {
		const kept = methods.withOwnDialogs
			.call({ actDialogs: undefined }, ENTRIES)
			.map((entry) => entry.id)
		expect(kept).toEqual(['to-review', 'objection', 'bezwaar'])
	})

	it('lets an opener switch a default dialog off with an empty name', () => {
		const kept = methods.withOwnDialogs
			.call({ actDialogs: { bezwaar: '' } }, ENTRIES)
			.map((entry) => entry.id)
		expect(kept).toEqual(['to-review', 'objection'])
	})
})
