// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Publish to GitHub, the Cases index's bulk action: batching, the outcome
 * counts, the notice per refusal, and that a refusal stops the run.
 *
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const emitted = []
const post = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { post: (...args) => post(...args) },
}))
vi.mock('@nextcloud/event-bus', () => ({
	emit: (name, payload) => emitted.push([name, payload]),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))
vi.mock('../../src/utils/casesChanged.js', () => ({ announceCasesChanged: vi.fn() }))

const publish = await import('../../src/utils/casePublish.js')
const { announceCasesChanged } = await import('../../src/utils/casesChanged.js')
const manifest = (await import('../../src/manifest.json')).default

const ids = (count) => Array.from({ length: count }, (_, i) => `case-${i}`)

beforeEach(() => {
	emitted.length = 0
	post.mockReset()
	announceCasesChanged.mockReset()
})

describe('batchesOf', () => {
	it('splits into batches of at most 100, in order', () => {
		const batches = publish.batchesOf(ids(205))
		expect(batches.map((b) => b.length)).toEqual([100, 100, 5])
		expect(batches[2][4]).toBe('case-204')
	})

	it('returns nothing for nothing', () => {
		expect(publish.batchesOf([])).toEqual([])
	})
})

describe('tallyOutcomes', () => {
	it('counts each kind and treats an unknown one as skipped', () => {
		expect(
			publish.tallyOutcomes([
				{ outcome: 'published' },
				{ outcome: 'published' },
				{ outcome: 'needs-review' },
				{ outcome: 'skipped', reason: 'not-ready' },
				{ outcome: 'planned' },
				{},
			]),
		).toEqual({ published: 2, review: 1, skipped: 2, planned: 1 })
	})

	it('reads a non-list as no outcomes', () => {
		expect(publish.tallyOutcomes(null)).toEqual({
			published: 0,
			review: 0,
			skipped: 0,
			planned: 0,
		})
	})
})

describe('noticeOfTally', () => {
	it('is a success when every case was published', () => {
		const notice = publish.noticeOfTally(
			{ published: 2, review: 0, skipped: 0 },
			{ sent: 2, answered: 2 },
		)
		expect(notice.variant).toBe('success')
		expect(notice.text).toBe('2 cases published')
	})

	it('warns and names review and skipped cases', () => {
		const notice = publish.noticeOfTally(
			{ published: 1, review: 1, skipped: 2 },
			{ sent: 4, answered: 4 },
		)
		expect(notice.variant).toBe('warning')
		expect(notice.text).toBe(
			'1 case published, 1 case needs review, 2 cases skipped',
		)
	})

	it('names the cases a dry run planned', () => {
		const notice = publish.noticeOfTally(
			{ published: 0, review: 0, skipped: 0, planned: 2 },
			{ sent: 2, answered: 2 },
		)
		expect(notice.text).toBe('0 cases published, 2 cases planned (dry run)')
	})

	it('warns when fewer outcomes came back than cases were sent', () => {
		expect(
			publish.noticeOfTally(
				{ published: 1, review: 0, skipped: 0 },
				{ sent: 3, answered: 1 },
			).variant,
		).toBe('warning')
	})

	it('says nothing was published when integriq answered no outcomes', () => {
		expect(
			publish.noticeOfTally(
				{ published: 0, review: 0, skipped: 0 },
				{ sent: 3, answered: 0 },
			).title,
		).toBe('Nothing was published')
	})
})

describe('noticeOfError', () => {
	it.each([
		[403, 'Only an administrator can publish cases to GitHub.'],
		[401, 'Only an administrator can publish cases to GitHub.'],
		[404, 'This instance has no integriq that can publish cases.'],
		[429, 'The GitHub request budget is paused. Try again later.'],
		[500, 'integriq could not be reached. Nothing was published.'],
	])('answers %i with its sentence', (status, text) => {
		const notice = publish.noticeOfError({ response: { status } })
		expect(notice.variant).toBe('error')
		expect(notice.text).toBe(text)
	})

	it('answers a network error without a response', () => {
		expect(publish.noticeOfError(new Error('down')).text).toBe(
			'integriq could not be reached. Nothing was published.',
		)
	})
})

describe('publishSelectionToGitHub', () => {
	it('sends nothing for an empty selection', async () => {
		expect(
			await publish.publishSelectionToGitHub({ selectedIds: [] }),
		).toBeNull()
		expect(await publish.publishSelectionToGitHub()).toBeNull()
		expect(post).not.toHaveBeenCalled()
	})

	it('posts every batch to integriq and reports the counts', async () => {
		post.mockImplementation(async (url, { caseIds }) => ({
			data: {
				outcomes: caseIds.map((caseId) => ({
					caseId,
					outcome: 'published',
				})),
			},
		}))
		const tally = await publish.publishSelectionToGitHub({
			selectedIds: ids(150),
		})

		expect(post).toHaveBeenCalledTimes(2)
		expect(post.mock.calls[0][0]).toBe(
			'/index.php/apps/integriq/api/issue-tracker/publish',
		)
		expect(post.mock.calls[0][1].caseIds).toHaveLength(100)
		expect(post.mock.calls[1][1].caseIds).toHaveLength(50)
		expect(tally.published).toBe(150)
		expect(emitted).toHaveLength(1)
		expect(emitted[0][0]).toBe('cn:page:notice')
		expect(emitted[0][1].notice.variant).toBe('success')
		expect(announceCasesChanged).toHaveBeenCalledTimes(1)
	})

	it('drops empty ids before sending', async () => {
		post.mockResolvedValue({ data: { outcomes: [{ outcome: 'skipped' }] } })
		await publish.publishSelectionToGitHub({ selectedIds: ['', 'a'] })
		expect(post.mock.calls[0][1]).toEqual({ caseIds: ['a'] })
		expect(announceCasesChanged).not.toHaveBeenCalled()
	})

	it('stops at a refusal and still counts the batches before it', async () => {
		post.mockResolvedValueOnce({
			data: { outcomes: [{ outcome: 'needs-review' }] },
		})
		post.mockRejectedValueOnce({ response: { status: 429 } })
		const tally = await publish.publishSelectionToGitHub({
			selectedIds: ids(250),
		})

		expect(post).toHaveBeenCalledTimes(2)
		expect(tally.review).toBe(1)
		expect(emitted[0][1].notice.variant).toBe('warning')
		expect(announceCasesChanged).toHaveBeenCalledTimes(1)
	})

	it('shows the refusal when the first batch is refused', async () => {
		post.mockRejectedValueOnce({ response: { status: 403 } })
		await publish.publishSelectionToGitHub({ selectedIds: ['a'] })

		expect(emitted[0][1].notice.variant).toBe('error')
		expect(emitted[0][1].notice.text).toBe(
			'Only an administrator can publish cases to GitHub.',
		)
		expect(announceCasesChanged).not.toHaveBeenCalled()
	})
})

describe('the Cases index declares the action', () => {
	it('names the registered handler from a bulk action', () => {
		const text = JSON.stringify(manifest)
		expect(text).toContain('"handler":"publishSelectionToGitHub"')
	})
})
