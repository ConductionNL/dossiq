// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The branches of the cell formatters that read counts, processing times,
 * penalties, outbound messages, sub-case badges and looked-up labels: each
 * edge a row can carry, pinned so the formatters keep answering the same.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const objectStore = {
	collections: {},
	objectTypeRegistry: { statusType: {} },
	fetchCollectionForOptions: vi.fn(() => Promise.resolve([])),
}

let subCaseStore = {
	subCaseCounts: {},
	fetchSubCaseCounts: vi.fn(() => Promise.resolve()),
}
let deelzaakThrows = false

vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => objectStore,
}))
vi.mock('../../src/store/modules/subCase.js', () => ({
	useSubCaseStore: () => {
		if (deelzaakThrows) {
			throw new Error('no pinia')
		}
		return subCaseStore
	},
}))

const { default: formatters, resetRelatedLabels } =
	await import('../../src/services/formatters.js')

const flush = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('counts', () => {
	it.each([
		[undefined, ''],
		['', ''],
		[-1, ''],
		[1.5, ''],
		['3', '%n case types'],
		[0, '%n case types'],
	])('caseTypeCount(%s) is "%s"', (value, phrase) => {
		expect(formatters.caseTypeCount(value)).toBe(phrase)
	})

	it.each([
		[undefined, ''],
		['', ''],
		[-2, ''],
		['x', ''],
		['2', '%n properties'],
		[0, '%n properties'],
	])('propertyCount(%s) is "%s"', (value, phrase) => {
		expect(formatters.propertyCount(value)).toBe(phrase)
	})
})

describe('processingTime', () => {
	it.each([
		['P0D', undefined, 'P'],
		['P1M14D', undefined, '1 month, 14 days'],
		['P1M', { extensionPeriod: 'P2M14D' }, '1 month, +2 months, 14 days'],
		['Termijn', { extensionPeriod: 'P2M' }, 'Termijn, +2 months'],
		['P2W', { extensionPeriod: 'P7D' }, '2 weeks, +1'],
		['P14D', { extensionPeriod: 'P1W3D' }, '2 weeks, +1 week, 3 days'],
		['P14D', { extensionPeriod: 'later' }, '2 weeks, +later'],
		['P14D', { extensionAllowed: true, extensionPeriod: '' }, '2 weeks'],
		['P14D', null, '2 weeks'],
	])('processingTime(%s, %j) is "%s"', (value, row, words) => {
		expect(formatters.processingTime(value, row)).toBe(words)
	})
})

describe('penaltyLine', () => {
	it('reads a running penalty without a start day as the bare amount', () => {
		const running = formatters.penaltyLine('running', { penaltyEuros: 'x' })
		expect(running).toMatch(/0/)
		expect(running).not.toMatch(/running since/)
		expect(formatters.penaltyLine('running', null)).toBe(running)
	})

	it('reads an unknown state, and no state, as none', () => {
		expect(formatters.penaltyLine('other', {})).toBe('None')
		expect(formatters.penaltyLine(undefined)).toBe('None')
	})

	it('reads a fixed and a running penalty with their words', () => {
		expect(formatters.penaltyLine('definitive', { penaltyEuros: 12 })).toMatch(
			/12.*, fixed$/,
		)
		expect(
			formatters.penaltyLine('running', {
				penaltyEuros: 12,
				penaltySince: '2026-10-16',
			}),
		).toMatch(/12.*, running since /)
	})
})

describe('outboundMessages', () => {
	it('keeps an unknown moment and channel as they are, and skips what is not an entry', () => {
		expect(
			formatters.outboundMessages([
				null,
				'x',
				{ moment: 'custom', channel: 'fax' },
			]),
		).toBe('custom via fax')
	})

	it('leaves the time out when it is missing or not a date', () => {
		expect(
			formatters.outboundMessages([
				{
					moment: 'transfer',
					channel: 'digital-post',
					sentAt: 'not a date',
				},
				{ channel: 'email' },
			]),
		).toBe('Transfer via digital post;  via email')
	})

	it('marks an entry without a channel as not sent, whatever its time', () => {
		expect(
			formatters.outboundMessages([
				{ moment: 'extension', sentAt: '2026-10-03T12:32:00Z' },
			]),
		).toBe('Extension, not sent')
		expect(formatters.outboundMessages('text')).toBe('')
	})
})

describe('subCaseCount', () => {
	beforeEach(() => {
		deelzaakThrows = false
		subCaseStore = {
			subCaseCounts: {},
			fetchSubCaseCounts: vi.fn(() => Promise.resolve()),
		}
	})

	it('draws nothing without an id, without a store, or for a sub-case', () => {
		expect(formatters.subCaseCount(undefined, null)).toBe('')
		expect(formatters.subCaseCount('', {})).toBe('')
		expect(
			formatters.subCaseCount(undefined, { id: 'c-1', parentCase: 'p-1' }),
		).toBe('')
		deelzaakThrows = true
		expect(formatters.subCaseCount(undefined, { id: 'c-1' })).toBe('')
	})

	it('reads the count by the row id, its @self id or the value, and queues the uncounted', async () => {
		subCaseStore.subCaseCounts = { 'c-1': 2, 'c-2': 3, 'c-3': 4 }
		const two = formatters.subCaseCount(undefined, { id: 'c-1' })
		expect(two).not.toBe('')
		expect(
			formatters.subCaseCount(undefined, { '@self': { id: 'c-2' } }),
		).not.toBe(two)
		expect(formatters.subCaseCount('c-3', {})).not.toBe(two)
		expect(formatters.subCaseCount('c-4', null)).toBe('')
		await flush()
		expect(subCaseStore.fetchSubCaseCounts).toHaveBeenCalledWith(['c-4'])
	})

	it('asks once for a case while its count is on its way, and again after a failure', async () => {
		let answer
		subCaseStore.fetchSubCaseCounts = vi.fn(
			() =>
				new Promise((resolve, reject) => {
					answer = { resolve, reject }
				}),
		)
		formatters.subCaseCount('c-5', null)
		await flush()
		// The list re-renders before the answer lands (REQ-DZS-005-C).
		formatters.subCaseCount('c-5', null)
		formatters.subCaseCount('c-5', null)
		await flush()
		expect(subCaseStore.fetchSubCaseCounts).toHaveBeenCalledTimes(1)

		answer.reject(new Error('offline'))
		await flush()
		formatters.subCaseCount('c-5', null)
		await flush()
		expect(subCaseStore.fetchSubCaseCounts).toHaveBeenCalledTimes(2)
	})
})

describe('the own label lookup', () => {
	beforeEach(() => {
		resetRelatedLabels()
		objectStore.fetchCollectionForOptions.mockReset()
	})

	it('keeps rows with an id and a title or name, by their id or @self id', async () => {
		objectStore.fetchCollectionForOptions.mockResolvedValue([
			{ id: 's-1', title: 'Open', name: 'open' },
			{ '@self': { id: 's-2' }, name: 'Closed' },
			{ id: 's-3' },
			{ title: 'No id' },
			null,
		])
		expect(formatters.statusTypeName('s-1')).toBe('')
		await flush()
		expect(formatters.statusTypeName('s-1')).toBe('Open')
		expect(formatters.statusTypeName('s-2')).toBe('Closed')
		expect(formatters.statusTypeName('s-3')).toBe('s-3')
		expect(objectStore.fetchCollectionForOptions).toHaveBeenCalledTimes(1)
	})

	it('looks up again after an answer that is not a list', async () => {
		objectStore.fetchCollectionForOptions.mockResolvedValue({ rows: [] })
		formatters.statusTypeName('s-9')
		await flush()
		formatters.statusTypeName('s-9')
		expect(objectStore.fetchCollectionForOptions).toHaveBeenCalledTimes(2)
	})
})

describe('the sign, token and label edges of the cell formatters', () => {
	const phrases = { negative: '{n} late', zero: 'today', positive: '{n} left' }

	it('picks the phrase by the sign and shows the absolute value', () => {
		expect(formatters.conditionalPhrase(-4, {}, {}, phrases)).toBe('4 late')
		expect(formatters.conditionalPhrase(4, {}, {}, phrases)).toBe('4 left')
		expect(formatters.conditionalPhrase(0, {}, {}, phrases)).toBe('today')
	})

	it('returns the value itself for a non-number, a missing phrase or no options', () => {
		expect(formatters.conditionalPhrase('abc', {}, {}, phrases)).toBe('abc')
		expect(formatters.conditionalPhrase(5, {}, {}, { negative: 'x' })).toBe('5')
		expect(formatters.conditionalPhrase(5, {}, {}, undefined)).toBe('5')
	})

	it('reads a label option only when it is text', () => {
		expect(formatters.optionLabel('a', {}, {}, { labels: { a: 'Alpha' } })).toBe(
			'Alpha',
		)
		expect(formatters.optionLabel('a', {}, {}, { labels: { a: 7 } })).toBe('a')
		expect(formatters.optionLabel('b', {}, {}, { labels: { a: 'Alpha' } })).toBe(
			'b',
		)
		expect(formatters.optionLabel(null, {}, {}, undefined)).toBe('')
	})

	it('answers a token check from a list or a comma separated text', () => {
		expect(
			formatters.containsLabel(
				['a', ' b '],
				{},
				{},
				{ token: 'b', yes: 'Y', no: 'N' },
			),
		).toBe('Y')
		expect(formatters.containsLabel('a, b', {}, {}, { token: 'b' })).toBe('Yes')
		expect(formatters.containsLabel('a,c', {}, {}, { token: 'b' })).toBe('No')
		expect(formatters.containsLabel('undefined', {}, {}, {})).toBe('No')
		expect(formatters.containsLabel('', {}, {}, {})).toBe('Yes')
	})

	it('treats an empty supersededBy as not replaced', () => {
		expect(formatters.draftState(false, { supersededBy: '' })).toBe('Published')
	})

	it('prefers the title over the name of a collection row', async () => {
		objectStore.collections.statusType = [
			{ id: 'x-1', title: 'Title', name: 'Name' },
		]
		expect(formatters.statusTypeName('x-1')).toBe('Title')
		delete objectStore.collections.statusType
	})
})

describe('the single read of an id the lookup did not hold', () => {
	beforeEach(() => {
		resetRelatedLabels()
		objectStore.fetchCollectionForOptions.mockReset()
		objectStore.fetchCollectionForOptions.mockResolvedValue([
			{ id: 's-1', name: 'Open' },
		])
		objectStore.fetchObject = vi.fn()
	})

	afterEach(() => {
		delete objectStore.fetchObject
	})

	it('reads the missing row once and shows its name, never the raw id', async () => {
		objectStore.fetchObject.mockResolvedValue({
			id: 's-700',
			name: 'In behandeling',
		})
		formatters.statusTypeName('s-700')
		await flush()
		expect(formatters.statusTypeName('s-700')).toBe('')
		await flush()
		expect(formatters.statusTypeName('s-700')).toBe('In behandeling')
		formatters.statusTypeName('s-700')
		expect(objectStore.fetchObject).toHaveBeenCalledTimes(1)
		expect(objectStore.fetchObject).toHaveBeenCalledWith('statusType', 's-700')
	})

	it('falls back to the raw id when the row is not found or the read fails', async () => {
		objectStore.fetchObject
			.mockResolvedValueOnce(null)
			.mockRejectedValueOnce(new Error('down'))
		formatters.statusTypeName('s-404')
		formatters.statusTypeName('s-500')
		await flush()
		formatters.statusTypeName('s-404')
		formatters.statusTypeName('s-500')
		await flush()
		expect(formatters.statusTypeName('s-404')).toBe('s-404')
		expect(formatters.statusTypeName('s-500')).toBe('s-500')
		expect(objectStore.fetchObject).toHaveBeenCalledTimes(2)
	})

	it('does not read a row the lookup already holds', async () => {
		formatters.statusTypeName('s-1')
		await flush()
		expect(formatters.statusTypeName('s-1')).toBe('Open')
		expect(objectStore.fetchObject).not.toHaveBeenCalled()
	})
})
