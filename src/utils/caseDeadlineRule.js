/**
 * The deadline rule of a case, as lines a handler can read.
 *
 * The dates are the server's: CaseAnchoredDeadlineListener computed them from
 * the case type's `deadlineRule` and the dates on the case. This module only
 * chooses the sentences and formats the dates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

/**
 * An ISO date as a long date in the locale, or the ISO string when it cannot be read.
 *
 * @param {string} iso    A `Y-m-d` date.
 * @param {string} locale A BCP 47 locale.
 *
 * @return {string} The date.
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
export function longDate(iso, locale) {
	const parsed = new Date(`${iso}T00:00:00Z`)
	if (Number.isNaN(parsed.getTime())) {
		return iso
	}
	try {
		return new Intl.DateTimeFormat(String(locale || 'nl').replace('_', '-'), {
			day: 'numeric',
			month: 'long',
			year: 'numeric',
			timeZone: 'UTC',
		}).format(parsed)
	} catch {
		return iso
	}
}

/**
 * The window and the rule rows, or null when the case type declares no rule.
 *
 * @param {object|null} rule   `{opensAt, deadline, basis}` from /api/cases/{id}/terms.
 * @param {(app: string, text: string, vars?: object) => string} t The `t` binding.
 * @param {string} locale      The reader's locale.
 *
 * @return {{window: string, rows: Array<object>}|null} The lines to render.
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
export function deadlineRuleLines(rule, t, locale) {
	const basis = Array.isArray(rule?.basis) ? rule.basis : []
	if (basis.length === 0) {
		return null
	}

	const window = deadlineWindow(rule, { t, locale })
	const rows = basis.map((row, index) => ({
		key: `${row.edge || 'term'}-${index}`,
		label: row.label || row.anchor || '',
		detail: rowDetail(row, { t, locale }),
		note: rowNote(row, t),
		decides: row.decides === true,
		waiting: !row.date,
	}))

	return { window, rows }
}

/**
 * The window a rule sets: from the opening day to the deadline, or only the
 * deadline; '' when it sets no deadline.
 *
 * @param {object} rule `{opensAt, deadline}`.
 * @param {{t: (app: string, text: string, vars?: object) => string, locale: string}} reader The `t` binding and the reader's locale.
 *
 * @return {string} The window.
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
function deadlineWindow(rule, { t, locale }) {
	if (!rule.deadline) {
		return ''
	}
	if (rule.opensAt) {
		return t('dossiq', 'From {from} to {to}', {
			from: longDate(rule.opensAt, locale),
			to: longDate(rule.deadline, locale),
		})
	}
	return t('dossiq', 'At the latest {date}', {
		date: longDate(rule.deadline, locale),
	})
}

/**
 * What a basis row shows: its date, or what it still waits for.
 *
 * @param {object} row One basis row.
 * @param {{t: (app: string, text: string, vars?: object) => string, locale: string}} reader The `t` binding and the reader's locale.
 *
 * @return {string} The detail.
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
function rowDetail(row, { t, locale }) {
	return row.date
		? longDate(row.date, locale)
		: t('dossiq', 'Waiting for {field}', { field: row.anchor || '' })
}

/**
 * The note under a basis row: that it sets the deadline, or opens the term.
 *
 * @param {object} row One basis row.
 * @param {(app: string, text: string, vars?: object) => string} t The `t` binding.
 *
 * @return {string} The note, or ''.
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
function rowNote(row, t) {
	if (row.decides) {
		return t('dossiq', 'This sets the deadline')
	}
	return row.edge === 'opens' ? t('dossiq', 'The term opens') : ''
}
