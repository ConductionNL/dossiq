// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
/**
 * The line a covered case carries on Assigned to me: whom the reader covers
 * it for, and until when ("Voor Anouk Bakker, tot 10 okt", board
 * DqAssignedToMe). The work queue puts `coveredFor: { absentee, name,
 * until }` on every case it adds for a substitution, `null` on the reader's
 * own.
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */
import { getLanguage, translate as t } from '@nextcloud/l10n'

/**
 * The trimmed name of whom the reader covers.
 *
 * @param {object|null} value The case's `coveredFor`.
 * @return {string} The name, or ''.
 */
function coveredName(value) {
	return value && typeof value.name === 'string' ? value.name.trim() : ''
}

/**
 * The day a coverage runs until, at noon so the zone never moves the date.
 *
 * @param {string|undefined} until The `until` value (YYYY-MM-DD...).
 * @return {Date|null} The day, or null when it is missing or not a date.
 */
function untilDay(until) {
	if (typeof until !== 'string' || !/^\d{4}-\d{2}-\d{2}/.test(until)) {
		return null
	}
	const day = new Date(`${until.slice(0, 10)}T12:00:00`)
	return Number.isNaN(day.getTime()) ? null : day
}

/**
 * The covered-for line of one case.
 *
 * @param {object|null} value The case's `coveredFor`.
 * @param {string} [locale] The locale the day is written in; the user's by default.
 * @return {string} The line, or '' for the reader's own case.
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */
export function coveredForLabel(value, locale = getLanguage()) {
	const name = coveredName(value)
	if (name === '') {
		return ''
	}
	const day = untilDay(value.until)
	if (day === null) {
		return t('dossiq', 'For {name}', { name })
	}
	const date = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short' })
		.format(day)
		.replace(/\.$/, '')
	return t('dossiq', 'For {name}, until {date}', { name, date })
}
