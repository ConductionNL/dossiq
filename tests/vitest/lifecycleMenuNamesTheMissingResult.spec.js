// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A closing act that waits for a result says so beside its grey button
 * (src/dialogs/CaseLifecycleMenuDialog.vue `missingNote`). Finish used to sit
 * disabled with nothing naming the missing result.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-finishing-or-aborting-a-case-picks-its-result-from-the-case-type-req-cm-80
 */

import { describe, expect, it } from 'vitest'

const { computed } = (await import('../../src/dialogs/CaseLifecycleMenuDialog.vue'))
	.default

const RESULT_INPUT = { field: 'resultTypeId', required: true }

/**
 * The note for one dialog state.
 *
 * @param {object} state Overrides on a Finish waiting for its result.
 * @return {string} The note.
 */
function note(state = {}) {
	return computed.missingNote.call({
		busy: false,
		chosen: { kind: 'ending', id: 'finish' },
		answers: { complete: false },
		form: { inputs: [{ field: 'reason', required: true }, RESULT_INPUT] },
		values: { reason: 'Klaar', resultTypeId: '' },
		resultOptions: [{ id: 'rt-1', name: 'Verleend' }],
		...state,
	})
}

describe('the lifecycle menu names the missing result', () => {
	it('asks for a result while none is picked', () => {
		expect(note()).toBe(
			'Pick a result first: the case cannot close without one.',
		)
	})

	it('says the case type has none to pick when it declares no result', () => {
		expect(note({ resultOptions: [] })).toBe(
			'This case type has no result to close with. An administrator adds one to the case type.',
		)
	})

	it('says nothing once a result is picked', () => {
		expect(note({ values: { reason: '', resultTypeId: 'rt-1' } })).toBe('')
	})

	it('says nothing when the act is complete, posting or not chosen', () => {
		expect(note({ answers: { complete: true } })).toBe('')
		expect(note({ busy: true })).toBe('')
		expect(note({ chosen: null })).toBe('')
	})

	it('says nothing for an act that takes no result', () => {
		expect(
			note({ form: { inputs: [{ field: 'reason', required: true }] } }),
		).toBe('')
	})
})
