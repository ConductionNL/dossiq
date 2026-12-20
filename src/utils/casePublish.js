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
 * @spec openspec/changes/issue-case-publish-fields/specs/case-type-packages/spec.md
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
 * @spec openspec/changes/issue-case-publish-fields/specs/case-type-packages/spec.md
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
 * @spec openspec/changes/issue-case-publish-fields/specs/case-type-packages/spec.md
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
 * @spec openspec/changes/issue-case-publish-fields/specs/case-type-packages/spec.md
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
 * The notice for a finished run, in the nextcloud-vue A1 shape.
 *
 * @param {{published: number, review: number, skipped: number, planned?: number}} tally The counts.
 * @param {number} sent How many cases were sent.
 * @param {number} answered How many outcomes came back.
 * @return {object} The notice.
 * @spec openspec/changes/issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export function noticeOfTally(tally, sent, answered) {
	if (answered === 0) {
		return dialogNotice(
			'warning',
			t('dossiq', 'Nothing was published'),
			t(
				'dossiq',
				'integriq has no GitHub connection, or found none of the selected cases.',
			),
		)
	}

	const parts = [
		n(
			'dossiq',
			'{count} case published',
			'{count} cases published',
			tally.published,
			{ count: tally.published },
		),
	]
	if (tally.planned > 0) {
		// A dry run in integriq: nothing was sent, every ready case is planned.
		parts.push(
			n(
				'dossiq',
				'{count} case planned (dry run)',
				'{count} cases planned (dry run)',
				tally.planned,
				{ count: tally.planned },
			),
		)
	}
	if (tally.review > 0) {
		parts.push(
			n(
				'dossiq',
				'{count} case needs review',
				'{count} cases need review',
				tally.review,
				{ count: tally.review },
			),
		)
	}
	if (tally.skipped > 0) {
		parts.push(
			n(
				'dossiq',
				'{count} case skipped',
				'{count} cases skipped',
				tally.skipped,
				{ count: tally.skipped },
			),
		)
	}

	const variant =
		tally.review > 0 || tally.skipped > 0 || answered < sent
			? 'warning'
			: 'success'
	return dialogNotice(variant, t('dossiq', 'Publish to GitHub'), parts.join(', '))
}

/**
 * The notice for a refused call.
 *
 * @param {object} error The axios error.
 * @return {object} The notice.
 * @spec openspec/changes/issue-case-publish-fields/specs/case-type-packages/spec.md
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
 * Bulk-action handler: publish the selected cases as new GitHub issues.
 *
 * Sends the selection to integriq in batches of {@link PUBLISH_BATCH}. A
 * refusal stops the run, so a paused request budget is not hammered by the
 * remaining batches; what the earlier batches did stays done and is counted.
 *
 * @param {{actionId: string, selectedIds: Array<string>, count: number}} scope The selection.
 * @return {Promise<{published: number, review: number, skipped: number, planned: number}|null>} The counts, or null when nothing was sent.
 * @spec openspec/changes/issue-case-publish-fields/specs/case-type-packages/spec.md
 */
export async function publishSelectionToGitHub({ selectedIds } = {}) {
	const ids = (Array.isArray(selectedIds) ? selectedIds : [])
		.map(String)
		.filter((id) => id !== '')
	if (ids.length === 0) {
		return null
	}

	const url = generateUrl('/apps/integriq/api/issue-tracker/publish')
	const outcomes = []
	let failure = null
	for (const batch of batchesOf(ids)) {
		try {
			const response = await axios.post(url, { caseIds: batch })
			outcomes.push(
				...(Array.isArray(response?.data?.outcomes)
					? response.data.outcomes
					: []),
			)
		} catch (error) {
			failure = error
			break
		}
	}

	const tally = tallyOutcomes(outcomes)
	if (failure !== null && outcomes.length === 0) {
		emit('cn:page:notice', { notice: noticeOfError(failure) })
		return tally
	}

	emit('cn:page:notice', {
		notice: noticeOfTally(tally, ids.length, outcomes.length),
	})
	if (tally.published > 0 || tally.review > 0) {
		// The published and the held cases changed their publish fields; the
		// list re-reads so a second click does not resend what just moved.
		announceCasesChanged()
	}
	return tally
}
