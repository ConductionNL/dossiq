// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { describe, expect, it, vi } from 'vitest'
import {
	caseTypeIdFor,
	installNewCaseDeepLink,
	isOfferedCaseType,
	newCaseRedirect,
	newCaseRedirectWithCaseType,
} from '../../src/utils/newCaseDeepLink.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const TODAY = '2026-12-29'

/** A published case type version in use today. */
const current = { id: 'uuid-v2', identifier: 'conduction-issue', isDraft: false, supersededBy: null, validFrom: '2026-01-01', validUntil: null }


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

describe('isOfferedCaseType', () => {
	it('offers a published version in use and valid today', () => {
		expect(isOfferedCaseType(current, TODAY)).toBe(true)
		expect(isOfferedCaseType({ ...current, validFrom: null }, TODAY)).toBe(true)
		expect(isOfferedCaseType({ ...current, validUntil: '2026-12-29' }, TODAY)).toBe(true)
	})

	it('does not offer a draft, a replaced version or one outside its dates', () => {
		expect(isOfferedCaseType({ ...current, isDraft: true }, TODAY)).toBe(false)
		expect(isOfferedCaseType({ ...current, supersededBy: 'uuid-v3' }, TODAY)).toBe(false)
		expect(isOfferedCaseType({ ...current, validFrom: '2027-01-01' }, TODAY)).toBe(false)
		expect(isOfferedCaseType({ ...current, validUntil: '2026-12-28' }, TODAY)).toBe(false)
		expect(isOfferedCaseType(null, TODAY)).toBe(false)
	})
})

describe('caseTypeIdFor', () => {
	it('returns the uuid of the version offered today', async () => {
		const old = { ...current, id: 'uuid-v1', supersededBy: 'uuid-v2' }
		const find = vi.fn(async () => [old, current])
		expect(await caseTypeIdFor('conduction-issue', { findCaseTypes: find, today: TODAY })).toBe('uuid-v2')
		expect(find).toHaveBeenCalledWith('conduction-issue')
	})

	it('reads the uuid from @self when the record has no id', async () => {
		const record = { ...current, id: undefined, '@self': { id: 'uuid-self' } }
		expect(await caseTypeIdFor('conduction-issue', { findCaseTypes: async () => [record], today: TODAY })).toBe('uuid-self')
	})

	it('returns null for an unknown identifier, another identifier, a failed read or no identifier', async () => {
		expect(await caseTypeIdFor('nope', { findCaseTypes: async () => [], today: TODAY })).toBeNull()
		expect(await caseTypeIdFor('nope', { findCaseTypes: async () => [current], today: TODAY })).toBeNull()
		expect(await caseTypeIdFor('conduction-issue', { findCaseTypes: async () => { throw new Error('403') }, today: TODAY })).toBeNull()
		const find = vi.fn()
		expect(await caseTypeIdFor(undefined, { findCaseTypes: find, today: TODAY })).toBeNull()
		expect(find).not.toHaveBeenCalled()
	})
})

describe('newCaseRedirectWithCaseType', () => {
	const link = { path: '/cases', query: { new: '1', caseTypeIdentifier: 'conduction-issue' }, hash: '' }

	it('adds the case type uuid so the dialog opens with that case type', async () => {
		const result = await newCaseRedirectWithCaseType(link, { canCreate: true, findCaseTypes: async () => [current], today: TODAY })
		expect(result.query).toEqual({ caseTypeIdentifier: 'conduction-issue', action: 'create', caseType: 'uuid-v2' })
	})

	it('opens the dialog without a preset for an unknown case type', async () => {
		const result = await newCaseRedirectWithCaseType(link, { canCreate: true, findCaseTypes: async () => [], today: TODAY })
		expect(result.query).toEqual({ caseTypeIdentifier: 'conduction-issue', action: 'create' })
	})

	it('reads nothing when the reader may not create cases', async () => {
		const find = vi.fn()
		const result = await newCaseRedirectWithCaseType(link, { canCreate: false, findCaseTypes: find, today: TODAY })
		expect(result.query).toEqual({ caseTypeIdentifier: 'conduction-issue' })
		expect(find).not.toHaveBeenCalled()
	})
})

describe('installNewCaseDeepLink', () => {
	it('registers a guard that redirects only a link that carries new', async () => {
		let guard
		installNewCaseDeepLink({ beforeEach: (fn) => { guard = fn } }, { mayCreate: () => true, findCaseTypes: async () => [] })
		expect((await guard({ path: '/cases', query: { new: '1' } })).query).toEqual({ action: 'create' })
		expect(await guard({ path: '/cases', query: {} })).toBe(true)
	})
})
