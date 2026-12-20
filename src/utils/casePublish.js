/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Publish to GitHub: the Cases index's bulk action that hands the selected
 * Issue cases to integriq, which publishes each one as a new issue
 * (integriq change `case-publish-to-github`, REQ-ITS-010).
 *
 * Kept out of `registry.js` for the reason caseClaim.js is: a unit test can
 * reach the handler without importing every page the registry mounts.
 *
 * dossiq decides nothing here. Which case is ready, which target it goes to,
 * whether its text passes the outbound content guard, and whether it was
 * already published are all integriq's answers, per case, from the case's own
 * fields. This handler only sends the ids and says what came back, so a
 * selection that mixes ready and unready cases is safe: the unready ones come
 * back as skipped, with a reason.
 *
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */

import axios from '@nextcloud/axios'
import { emit } from '@nextcloud/event-bus'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { announceCasesChanged } from './casesChanged.js'
import { dialogNotice } from './dialogNotice.js'

/**
 * The most case ids integriq takes in one call (IssueTrackerPublishController::MAX_CASES).
 */
export const PUBLISH_BATCH = 100

/**
 * Which counter each outcome integriq answers goes into; anything else is skipped.
 */
const OUTCOME_COUNTER = {
	published: 'published',
	'needs-review': 'review',
	planned: 'planned',
}

/**
 * The counter one outcome goes into.
 *
 * @param {object} outcome One outcome integriq answered.
 * @return {string} published, review, planned or skipped.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function counterOf(outcome) {
	const kind =
		outcome && typeof outcome.outcome === 'string' ? outcome.outcome : ''
	return Object.hasOwn(OUTCOME_COUNTER, kind) ? OUTCOME_COUNTER[kind] : 'skipped'
}

/**
 * Split the ids into batches integriq accepts.
 *
 * @param {Array<string>} ids The case ids.
 * @param {number} size The batch size.
 * @return {Array<Array<string>>} The batches, in order.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export function batchesOf(ids, size = PUBLISH_BATCH) {
	const batches = []
	for (let i = 0; i < ids.length; i += size) {
		batches.push(ids.slice(i, i + size))
	}
	return batches
}

/**
 * Count integriq's per-case outcomes by kind.
 *
 * @param {Array<object>} outcomes The outcomes integriq answered.
 * @return {{published: number, review: number, skipped: number, planned: number}} The counts.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export function tallyOutcomes(outcomes) {
	const tally = { published: 0, review: 0, skipped: 0, planned: 0 }
	const list = Array.isArray(outcomes) ? outcomes : []
	list.forEach((outcome) => {
		tally[counterOf(outcome)]++
	})
	return tally
}

/**
 * The phrase for the published count.
 *
 * @param {number} count The count.
 * @return {string} The phrase.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function publishedPhrase(count) {
	return n('dossiq', '{count} case published', '{count} cases published', count, {
		count,
	})
}

/**
 * The phrase for the count a dry run planned.
 *
 * @param {number} count The count.
 * @return {string} The phrase.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function plannedPhrase(count) {
	return n(
		'dossiq',
		'{count} case planned (dry run)',
		'{count} cases planned (dry run)',
		count,
		{ count },
	)
}

/**
 * The phrase for the count held for review.
 *
 * @param {number} count The count.
 * @return {string} The phrase.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function reviewPhrase(count) {
	return n(
		'dossiq',
		'{count} case needs review',
		'{count} cases need review',
		count,
		{ count },
	)
}

/**
 * The phrase for the skipped count.
 *
 * @param {number} count The count.
 * @return {string} The phrase.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function skippedPhrase(count) {
	return n('dossiq', '{count} case skipped', '{count} cases skipped', count, {
		count,
	})
}

/**
 * The counts as phrases: always the published count, the others only when
 * there are any. A dry run in integriq answers every ready case as planned.
 *
 * @param {{published: number, review: number, skipped: number, planned?: number}} tally The counts.
 * @return {Array<string>} The phrases, in order.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export function tallyPhrases(tally) {
	const { published, planned = 0, review, skipped } = tally
	const optional = [
		planned > 0 && plannedPhrase(planned),
		review > 0 && reviewPhrase(review),
		skipped > 0 && skippedPhrase(skipped),
	]
	return [publishedPhrase(published), ...optional.filter(Boolean)]
}

/**
 * The notice when integriq answered no outcomes at all.
 *
 * @return {object} The notice.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function noticeOfNothing() {
	return dialogNotice(
		'warning',
		t('dossiq', 'Nothing was published'),
		t(
			'dossiq',
			'integriq has no GitHub connection, or found none of the selected cases.',
		),
	)
}

/**
 * The notice for a finished run, in the nextcloud-vue A1 shape.
 *
 * @param {{published: number, review: number, skipped: number, planned?: number}} tally The counts.
 * @param {{sent: number, answered: number}} run How many cases were sent and how many outcomes came back.
 * @return {object} The notice.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export function noticeOfTally(tally, run) {
	if (run.answered === 0) {
		return noticeOfNothing()
	}

	const clean = tally.review === 0 && tally.skipped === 0
	const variant = clean && run.answered >= run.sent ? 'success' : 'warning'
	return dialogNotice(
		variant,
		t('dossiq', 'Publish to GitHub'),
		tallyPhrases(tally).join(', '),
	)
}

/**
 * The notice for a refused call.
 *
 * @param {object} error The axios error.
 * @return {object} The notice.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export function noticeOfError(error) {
	const status = error?.response?.status
	let text = t('dossiq', 'integriq could not be reached. Nothing was published.')
	if (status === 401 || status === 403) {
		text = t('dossiq', 'Only an administrator can publish cases to GitHub.')
	} else if (status === 404) {
		text = t('dossiq', 'This instance has no integriq that can publish cases.')
	} else if (status === 429) {
		text = t('dossiq', 'The GitHub request budget is paused. Try again later.')
	}
	return dialogNotice('error', t('dossiq', 'Publish to GitHub'), text)
}

/**
 * Send the ids to integriq batch by batch, stopping at the first refusal so a
 * paused request budget is not hammered by the remaining batches.
 *
 * @param {Array<string>} ids The case ids.
 * @return {Promise<{outcomes: Array<object>, failure: object|null}>} What came back, and the refusal if any.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export async function postBatches(ids) {
	const url = generateUrl('/apps/integriq/api/issue-tracker/publish')
	const outcomes = []
	for (const batch of batchesOf(ids)) {
		try {
			const response = await axios.post(url, { caseIds: batch })
			const answered = response?.data?.outcomes
			outcomes.push(...(Array.isArray(answered) ? answered : []))
		} catch (error) {
			return { outcomes, failure: error }
		}
	}
	return { outcomes, failure: null }
}

/**
 * Bulk-action handler: publish the selected cases as new GitHub issues.
 *
 * Sends the selection to integriq in batches of {@link PUBLISH_BATCH}. A
 * refusal stops the run, so a paused request budget is not hammered by the
 * remaining batches; what the earlier batches did stays done and is counted.
 *
 * @param {{actionId: string, selectedIds: Array<string>, count: number}} scope The selection.
 * @return {Promise<{published: number, review: number, skipped: number, planned: number}|null>} The counts, or null when nothing was sent.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export async function publishSelectionToGitHub({ selectedIds } = {}) {
	const ids = idsOf(selectedIds)
	if (ids.length === 0) {
		return null
	}

	const { outcomes, failure } = await postBatches(ids)
	const tally = tallyOutcomes(outcomes)
	if (failure !== null && outcomes.length === 0) {
		emit('cn:page:notice', { notice: noticeOfError(failure) })
		return tally
	}

	announceRun(tally, { sent: ids.length, answered: outcomes.length })
	return tally
}

/**
 * The selected ids as non-empty strings.
 *
 * @param {Array<string>|undefined} selectedIds The selection.
 * @return {Array<string>} The ids.
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function idsOf(selectedIds) {
	return (Array.isArray(selectedIds) ? selectedIds : [])
		.map(String)
		.filter((id) => id !== '')
}

/**
 * Show the run's notice, and let the list re-read when cases moved.
 *
 * @param {{published: number, review: number, skipped: number, planned: number}} tally The counts.
 * @param {{sent: number, answered: number}} run How many cases were sent and answered.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-20-issue-case-publish-fields/specs/case-type-packages/spec.md
 */
function announceRun(tally, run) {
	emit('cn:page:notice', { notice: noticeOfTally(tally, run) })
	if (tally.published > 0 || tally.review > 0) {
		// The published and the held cases changed their publish fields; the
		// list re-reads so a second click does not resend what just moved.
		announceCasesChanged()
	}
}
