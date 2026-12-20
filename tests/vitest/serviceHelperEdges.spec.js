/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The small readers the service modules share: the portal windows' status
 * ids, the case summary read, and the shipped notification default.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => mockGet(...args), patch: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const { portalStateFrom } = await import('../../src/services/caseTypePortalSettings.js')
const { fetchCaseSummary } = await import('../../src/services/caseSummary.js')
const { eventsFrom, SOURCE_GROUP } = await import('../../src/services/notificationPreferenceProps.js')

beforeEach(() => {
	mockGet.mockReset()
})

describe('the portal windows\' open statuses', () => {
	it('trims ids, reads them from objects and keeps each once', () => {
		const state = portalStateFrom({
			portalAmendmentWindow: { openStatuses: [' st-1 ', { id: 'st-2' }, 'st-1', { id: ' ' }, ''] },
		})

		expect(state.amendment.openStatuses).toEqual(['st-1', 'st-2'])
	})
})

/**
 * @spec openspec/specs/case-management/spec.md
 */
describe('the case summary read', () => {
	it('answers the case it read, null for a failed read or an empty answer', async () => {
		mockGet.mockResolvedValueOnce({ data: { id: 'c-1', title: 'Street light' } })
		expect(await fetchCaseSummary('c-1')).toEqual({ id: 'c-1', title: 'Street light' })
		expect(mockGet).toHaveBeenCalledWith('/apps/openregister/api/objects/dossiq/case/c-1')

		mockGet.mockResolvedValueOnce({ data: '' })
		expect(await fetchCaseSummary('c-1')).toBeNull()

		mockGet.mockRejectedValueOnce(new Error('offline'))
		expect(await fetchCaseSummary('c-1')).toBeNull()
	})

	it('reads nothing for no id or an unresolved template reference', async () => {
		expect(await fetchCaseSummary('')).toBeNull()
		expect(await fetchCaseSummary('@self.case')).toBeNull()
		expect(mockGet).not.toHaveBeenCalled()
	})
})

describe('the shipped notification default', () => {
	it('is unknown (false) when a group layer decided the effective value', () => {
		const [event] = eventsFrom({ entries: [{ schema: 'case', event: 'created', source: SOURCE_GROUP, enabled: true }] })

		expect(event.appDefault).toBe(false)
	})
})

describe('the refusal envelope of an intake requirement', () => {
	it('reads the body the request answered, else the error\'s own data, never an Error\'s message', async () => {
		const { refusalSentence } = await import('../../src/utils/intakeRequirements.js')

		expect(refusalSentence({ response: { data: { message: 'Pick a handler' } } })).toBe('Pick a handler')
		expect(refusalSentence({ data: { message: 'Pick a team' } })).toBe('Pick a team')
		expect(refusalSentence({ response: { data: 'oops' }, message: 'As sent' })).toBe('As sent')
		expect(refusalSentence(new Error('Network Error'))).toBe('')
	})
})

describe('the decision form check', () => {
	it('compares the dates only when both are filled in', async () => {
		const { validateDecision } = await import('../../src/utils/decisionHelpers.js')

		expect(validateDecision({ title: 'Permit', effectiveDate: '2026-01-01', expiryDate: null }).valid).toBe(true)
		expect(validateDecision({ title: 'Permit', effectiveDate: null, expiryDate: '1960-01-01' }).valid).toBe(true)
		expect(validateDecision({ title: 'Permit', effectiveDate: '2026-01-01', expiryDate: '2026-01-01' }).errors.expiryDate).toBe('Expiry date must be after effective date')
	})
})

describe('the case type properties the translation editor reads', () => {
	it('finds the caseType schema in a list, under `schemas`, or in a keyed object', async () => {
		const { caseTypeProperties } = await import('../../src/services/caseTypeTranslationApi.js')
		const properties = { title: { type: 'string' } }

		mockGet.mockResolvedValueOnce({ data: { schemas: [{ slug: 'caseType', properties }] } })
		expect(await caseTypeProperties()).toEqual(properties)

		mockGet.mockResolvedValueOnce({ data: { 12: { slug: 'case' }, 13: { title: 'caseType', properties } } })
		expect(await caseTypeProperties()).toEqual(properties)
	})
})

describe('the copy widgets draw as written', () => {
	it('translates banner copy and action labels, in page and view widgets, and leaves non-strings alone', async () => {
		const { translateBannerCopy } = await import('../../src/utils/translateLensLabels.js')
		const manifest = {
			pages: [{
				config: {
					widgets: [{ type: 'banner', content: { title: 'First today', kicker: 7, actions: [{ label: 'Open the board' }, null] } }],
					views: { simple: { widgets: [{ type: 'banner', content: { reason: 'Waiting' } }] } },
				},
			}],
		}

		translateBannerCopy(manifest, (text) => `nl:${text}`)

		const [banner] = manifest.pages[0].config.widgets
		expect(banner.content).toEqual({ title: 'nl:First today', kicker: 7, actions: [{ label: 'nl:Open the board' }, null] })
		expect(manifest.pages[0].config.views.simple.widgets[0].content.reason).toBe('nl:Waiting')
	})
})
