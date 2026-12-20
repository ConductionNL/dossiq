/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a served-layout detail page asks for and passes on: the record's id
 * as text, and only the record props that were given.
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('../../src/services/servedPageLayout.js', () => ({
	applyServedLayout: vi.fn(),
	fetchServedPageLayout: vi.fn(),
	PAGE_LAYOUT_LEAF: 'page-layout',
}))

const { passedProps, servedRecord } =
	await import('../../src/components/case/ServedLayoutDetailPage.js')

describe('servedRecord', () => {
	it('asks for a numeric id as text, and a missing id as empty', () => {
		expect(servedRecord({ register: 'r', schema: 's', objectId: 42 })).toEqual({
			register: 'r',
			schema: 's',
			objectId: '42',
		})
		expect(
			servedRecord({ register: 'r', schema: 's', objectId: null }).objectId,
		).toBe('')
		expect(servedRecord({ register: 'r', schema: 's' }).objectId).toBe('')
	})
})

describe('passedProps', () => {
	it('passes the attributes and only the record props that were given', () => {
		const passed = passedProps(
			{ register: 'r', schema: undefined, objectId: 7 },
			{ title: 't' },
		)

		expect(passed).toEqual({ title: 't', register: 'r', objectId: 7 })
		expect(Object.keys(passed)).toEqual(['title', 'register', 'objectId'])
	})
})
