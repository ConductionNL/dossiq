/**
 * SPDX-FileCopyrightText: 2026 Conduction / Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The reasoning behind the case page's Actions menu — Copy case, Start and
 * Plan follow-up — kept out of the components so it can be tested without a
 * DOM.
 *
 * Four questions live here:
 *
 *  - what a copy is called before anybody types anything;
 *  - what a refusal from the server means in words. The endpoints answer with
 *    a short static code on purpose (a message a server writes is a message no
 *    translator ever sees), so turning the code into a sentence is the
 *    client's job;
 *  - whether a plan is complete enough to send, which decides whether the
 *    confirm button is enabled rather than whether the POST fails;
 *  - what a follow-up may repeat as, and when a repeating one stops;
 *  - what the earliest date a follow-up may be planned for is, because a
 *    follow-up in the past is a case that appears immediately and reads as a
 *    bug.
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * The title a copy is proposed under.
 *
 * The prefix is applied ONCE: copying a copy proposes the same name back
 * rather than growing "Copy of Copy of Copy of", which is how a handler ends
 * up with three cases whose titles differ only in a prefix nobody reads.
 *
 * @param {string} title The source case's title.
 * @return {string} The proposed title.
 * @spec openspec/specs/case-management/spec.md
 */
export function proposedCopyTitle(title) {
	const source = String(title ?? '').trim()
	if (source === '') {
		return 'Copy'
	}
	if (source.startsWith('Copy of ')) {
		return source
	}
	return `Copy of ${source}`
}

// The sentence per case-actions refusal code. Each entry calls translate()
// on a literal key, so the string extraction reads every one.
const CASE_ACTION_REFUSALS = new Map([
	['case_not_found', (translate) => translate('This case could not be read.')],
	[
		'storage_unavailable',
		(translate) => translate('The case store is not available right now.'),
	],
	[
		'flows_unavailable',
		(translate) => translate('The case store is not available right now.'),
	],
	['invalid_date', (translate) => translate('Pick a date for the follow-up.')],
	['copy_failed', (translate) => translate('The copy could not be created.')],
	['plan_failed', (translate) => translate('The follow-up could not be planned.')],
	[
		'invalid_recurrence',
		(translate) => translate('Pick how often the follow-up comes back.'),
	],
	[
		'invalid_end',
		(translate) =>
			translate('Give the series an end date or a number, not both.'),
	],
	['stop_failed', (translate) => translate('The series could not be stopped.')],
])

/**
 * Turn a refusal from the case-actions endpoints into a sentence.
 *
 * Unknown codes fall through to a generic line rather than being printed
 * raw: a code is an identifier, and showing one to a handler tells them
 * nothing they can act on.
 *
 * @param {object} error The response body, `{code}`.
 * @param {(key: string) => string} translate The bound t(), taking one string.
 * @return {string} The message.
 * @spec openspec/specs/case-management/spec.md
 */
export function caseActionRefusal(error, translate) {
	const sentence = CASE_ACTION_REFUSALS.get(String(error?.code ?? ''))
	return sentence
		? sentence(translate)
		: translate('This did not work. Try again.')
}

/**
 * The sentence for a failed case-actions request, translated.
 *
 * @param {object} err The axios error.
 * @return {string} The message.
 * @spec openspec/specs/case-management/spec.md
 */
export function caseActionRefusalOf(err) {
	return caseActionRefusal(err?.response?.data ?? {}, (s) => t('dossiq', s))
}

/**
 * The earliest date a follow-up may be planned for: tomorrow.
 *
 * Today is excluded deliberately. A schedule trigger fires on a cron minute,
 * and a follow-up planned for today would fire either in a few hours or not
 * until next year depending on the clock — two behaviours from one gesture.
 *
 * @param {Date} [now] The current moment, injectable for tests.
 * @return {string} The date as `YYYY-MM-DD`.
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
export function earliestFollowUpDate(now = new Date()) {
	const next = new Date(now.getTime())
	next.setDate(next.getDate() + 1)
	return next.toISOString().slice(0, 10)
}

/**
 * The recurrences a follow-up may carry, in the order the form offers them.
 *
 * The ids match the server's tokens exactly. A recurrence the server does not
 * know is refused rather than treated as `none`, so a drifting list here is a
 * refusal a handler sees, not a series that quietly never repeats.
 *
 * @param {(key: string) => string} translate The bound t(), taking one string.
 * @return {Array<{id: string, label: string}>} The options.
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
export function recurrenceOptions(translate) {
	return [
		{ id: 'none', label: translate('Once') },
		{ id: 'monthly', label: translate('Every month') },
		{ id: 'quarterly', label: translate('Every quarter') },
		{ id: 'halfYearly', label: translate('Every half year') },
		{ id: 'yearly', label: translate('Every year') },
	]
}

/**
 * How a series may end, in the order the form offers them.
 *
 * @param {(key: string) => string} translate The bound t(), taking one string.
 * @return {Array<{id: string, label: string}>} The options.
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
export function endOptions(translate) {
	return [
		{ id: 'open', label: translate('Until you stop it') },
		{ id: 'until', label: translate('On a date') },
		{ id: 'count', label: translate('After a number of cases') },
	]
}

/**
 * Whether a planned follow-up is complete enough to send.
 *
 * The end is checked as well as the start. A series asked to end on a date
 * BEFORE its first occurrence has no occurrences at all, and a count of zero
 * is a series that never runs: both save without complaint and then do
 * nothing, which is the failure this change exists to end.
 *
 * @param {object} plan The form state, `{caseType, date, title, recurrence, end, until, count}`.
 * @param {string} earliest The earliest allowed date, as `YYYY-MM-DD`.
 * @return {boolean} True when every field is present and the dates agree.
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
export function isPlanComplete(plan, earliest) {
	const read = plan || {}
	const date = String(read.date ?? '').trim()
	if (hasPlanBasics(read) === false || date < String(earliest ?? '')) {
		return false
	}

	return String(read.recurrence ?? 'none') === 'none' || seriesEndIsComplete(read, date)
}

/**
 * Whether a plan names its case type, its date and its title.
 *
 * @param {object} plan The plan.
 * @return {boolean} True when none of the three is blank.
 */
function hasPlanBasics(plan) {
	return [plan.caseType, plan.date, plan.title].every(
		(value) => String(value ?? '').trim() !== '',
	)
}

/**
 * Whether a recurring plan's end is complete: an until date on or after the
 * first date, a count of at least one, or an open end.
 *
 * @param {object} plan The plan.
 * @param {string} date The plan's first date.
 * @return {boolean} True when the end is complete.
 */
function seriesEndIsComplete(plan, date) {
	const end = String(plan.end ?? 'open')
	if (end === 'until') {
		return untilIsComplete(plan, date)
	}
	if (end === 'count') {
		return Number(plan.count ?? 0) >= 1
	}
	return true
}

/**
 * Whether a series that ends on a date ends on or after its first date.
 *
 * @param {object} plan The plan.
 * @param {string} date The first date.
 * @return {boolean} True when the end date is filled in and not before it.
 */
function untilIsComplete(plan, date) {
	const until = String(plan.until ?? '').trim()
	return until !== '' && until >= date
}
