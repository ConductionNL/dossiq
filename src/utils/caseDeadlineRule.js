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

	let window = ''
	if (rule.opensAt && rule.deadline) {
		window = t('dossiq', 'From {from} to {to}', {
			from: longDate(rule.opensAt, locale),
			to: longDate(rule.deadline, locale),
		})
	} else if (rule.deadline) {
		window = t('dossiq', 'At the latest {date}', {
			date: longDate(rule.deadline, locale),
		})
	}

	const rows = basis.map((row, index) => {
		const label = row.label || row.anchor || ''
		let detail
		if (row.date) {
			detail = longDate(row.date, locale)
		} else {
			detail = t('dossiq', 'Waiting for {field}', { field: row.anchor || '' })
		}
		let note = ''
		if (row.decides) {
			note = t('dossiq', 'This sets the deadline')
		} else if (row.edge === 'opens') {
			note = t('dossiq', 'The term opens')
		}
		return {
			key: `${row.edge || 'term'}-${index}`,
			label,
			detail,
			note,
			decides: row.decides === true,
			waiting: !row.date,
		}
	})

	return { window, rows }
}
