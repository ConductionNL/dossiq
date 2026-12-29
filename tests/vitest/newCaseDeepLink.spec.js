// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { describe, expect, it } from 'vitest'
import { installNewCaseDeepLink, newCaseRedirect } from '../../src/utils/newCaseDeepLink.js'

describe('newCaseRedirect', () => {
	it('turns ?new=1 on the cases list into the library create query and drops new', () => {
		const to = { path: '/cases', query: { new: '1', caseTypeIdentifier: 'conduction-issue' }, hash: '' }
		expect(newCaseRedirect(to, true)).toEqual({
			path: '/cases',
			query: { caseTypeIdentifier: 'conduction-issue', action: 'create' },
			hash: '',
			replace: true,
		})
	})

	it('opens no dialog for a reader who may not create cases but still cleans the address', () => {
		const result = newCaseRedirect({ path: '/cases', query: { new: '1' } }, false)
		expect(result.query).toEqual({})
	})

	it('ignores a new value other than 1', () => {
		const result = newCaseRedirect({ path: '/cases', query: { new: '0' } }, true)
		expect(result.query).toEqual({})
	})

	it('leaves other pages and a list without the parameter alone', () => {
		expect(newCaseRedirect({ path: '/queue', query: { new: '1' } }, true)).toBeNull()
		expect(newCaseRedirect({ path: '/cases', query: { status: 'open' } }, true)).toBeNull()
	})
})

describe('installNewCaseDeepLink', () => {
	it('registers a guard that redirects only a link that carries new', () => {
		let guard
		installNewCaseDeepLink({ beforeEach: (fn) => { guard = fn } }, () => true)
		expect(guard({ path: '/cases', query: { new: '1' } }).query).toEqual({ action: 'create' })
		expect(guard({ path: '/cases', query: {} })).toBe(true)
	})
})
