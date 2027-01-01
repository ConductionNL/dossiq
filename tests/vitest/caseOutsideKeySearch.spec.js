/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case list finds a case by its Jira key although the case does not hold
 * it: the Cases page's search handler asks integriq which cases the contracts
 * holding the key link and narrows the list to them.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-is-found-by-its-outside-key
 */

import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a) },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (u, params = {}) =>
		u.replace(/\{(\w+)\}/g, (m, k) => (k in params ? String(params[k]) : m)),
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))

const { caseOutsideKeySearch, outsideKeyOf } =
	await import('../../src/utils/caseOutsideKeySearch.js')

const ROOT = path.resolve(__dirname, '../..')
const WITH_INTEGRIQ = { integriq: '/apps/integriq' }

describe('the outside key of a term', () => {
	it('reads an issue key in any case, with or without a leading #', () => {
		expect(outsideKeyOf(' con-1845 ')).toBe('CON-1845')
		expect(outsideKeyOf('#CON-1845')).toBe('CON-1845')
	})

	it('is empty for a term that is not shaped like a key', () => {
		for (const term of [
			'2026-0012',
			'Kapvergunning',
			'CON-',
			'CON-0',
			'CON 1845',
			'',
		]) {
			expect(outsideKeyOf(term), term).toBe('')
		}
	})
})

describe('the case outside key search', () => {
	beforeEach(() => {
		mockGet.mockReset()
	})

	it('narrows the list to the cases integriq links to the key', async () => {
		mockGet.mockResolvedValue({ data: { results: ['case-1', 'case-2'] } })
		await expect(
			caseOutsideKeySearch('con-1845', WITH_INTEGRIQ),
		).resolves.toEqual({
			search: '',
			filters: { _ids: 'case-1,case-2' },
			note: 'Cases linked to CON-1845',
		})
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/integriq/api/contracts/by-key/CON-1845',
		)
	})

	it('sends the term as typed for a key no contract holds or a failed read', async () => {
		mockGet.mockResolvedValueOnce({ data: { results: [] } })
		await expect(
			caseOutsideKeySearch('CON-1', WITH_INTEGRIQ),
		).resolves.toBeNull()
		mockGet.mockRejectedValueOnce(new Error('404'))
		await expect(
			caseOutsideKeySearch('CON-1', WITH_INTEGRIQ),
		).resolves.toBeNull()
	})

	it('asks nothing for a term that is not a key, or without integriq', async () => {
		await expect(
			caseOutsideKeySearch('Kapvergunning', WITH_INTEGRIQ),
		).resolves.toBeNull()
		await expect(
			caseOutsideKeySearch('CON-1845', { dossiq: '/apps/dossiq' }),
		).resolves.toBeNull()
		expect(mockGet).not.toHaveBeenCalled()
	})

	it('is the Cases page search handler, declared in the registry', () => {
		const manifest = JSON.parse(
			fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
		)
		const cases = manifest.pages.find((page) => page.id === 'Cases')
		expect(cases.config.searchHandler).toBe('caseOutsideKeySearch')
		const registry = fs.readFileSync(
			path.join(ROOT, 'src', 'registry.js'),
			'utf8',
		)
		expect(registry).toMatch(
			/caseOutsideKeySearch: \{\n\t\tkind: 'handler',\n\t\thandler: caseOutsideKeySearch,/,
		)
	})
})
