/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rows and figures of the admin card that edits a year's plan and its
 * categories (board DqVthSettings, card Toezichtplan): the frequency by risk
 * in words, and the demand in hours the categories ask, counted as
 * SupervisionPlanProgress::demandOf() counts it on the plan page.
 *
 * @spec openspec/specs/vth-module/spec.md#requirement-the-supervision-plan-has-a-page-of-its-own
 */

/**
 * The inspections a category asks in a year: objects times visits, rounded up
 * per risk profile; the planned count when it names no risk frequency.
 *
 * @param {object} category A plan category record.
 * @return {number} The inspections it demands.
 */
export function demandOf(category) {
	const rows = Array.isArray(category?.riskFrequency) ? category.riskFrequency : []
	if (rows.length === 0) {
		return Math.max(0, Number(category?.planned) || 0)
	}
	return rows.reduce((sum, row) => {
		const objects = Math.max(0, Number(row?.objects) || 0)
		const visits = Math.max(0, Number(row?.visitsPerYear) || 0)
		return sum + Math.ceil(objects * visits)
	}, 0)
}

/**
 * The plan's figures: capacity, the demand in hours and the planned count.
 *
 * @param {object|null} plan The year's plan record.
 * @param {Array<object>} categories Its category records.
 * @return {{capacityHours: number, demandHours: number, planned: number}} The figures.
 */
export function planFigures(plan, categories) {
	const list = Array.isArray(categories) ? categories : []
	return {
		capacityHours: Math.max(0, Number(plan?.capacityHours) || 0),
		demandHours: list.reduce(
			(sum, category) =>
				sum
				+ demandOf(category)
					* Math.max(0, Number(category?.hoursPerInspection) || 0),
			0,
		),
		planned: list.reduce(
			(sum, category) => sum + Math.max(0, Number(category?.planned) || 0),
			0,
		),
	}
}

/**
 * The translate and plural translate functions the frequency words use.
 *
 * @typedef {{t: (app: string, text: string, vars?: object) => string, n: (app: string, one: string, other: string, count: number, vars?: object) => string}} PlanL10n
 */

/**
 * How often one risk profile is visited, in words: "2 times a year",
 * "yearly", "every 2 years".
 *
 * @param {PlanL10n} l10n The translate and plural translate functions.
 * @param {number} visitsPerYear Visits a year.
 * @return {string} The frequency in words.
 */
export function frequencyWords({ t, n }, visitsPerYear) {
	const visits = Number(visitsPerYear) || 0
	if (visits <= 0) {
		return t('dossiq', 'not visited')
	}
	if (visits === 1) {
		return t('dossiq', 'yearly')
	}
	if (visits > 1) {
		return n('dossiq', '%n time a year', '%n times a year', Math.round(visits))
	}
	return n('dossiq', 'every %n year', 'every %n years', Math.round(1 / visits))
}

/**
 * A category's frequency by risk in one line, high first:
 * "High: 10 objects, 2 times a year · Medium: 20 objects, yearly".
 *
 * @param {PlanL10n} l10n The translate and plural translate functions.
 * @param {Array<object>} riskFrequency The category's rows of profile, objects and visits.
 * @return {string} The line, empty without rows.
 */
export function riskFrequencyLine(l10n, riskFrequency) {
	const rows = (Array.isArray(riskFrequency) ? riskFrequency : [])
		.slice()
		.sort((a, b) => riskRank(a) - riskRank(b))
	return rows.map((row) => riskRowWords(l10n, row)).join(' · ')
}

/**
 * Where a risk row sorts: high, medium, low, then anything else.
 *
 * @param {object} row One row of profile, objects and visits.
 * @return {number} The rank.
 */
function riskRank(row) {
	return { high: 0, medium: 1, low: 2 }[row?.profile] ?? 3
}

/**
 * One risk row in words: "High: 10 objects, 2 times a year".
 *
 * @param {PlanL10n} l10n The translate and plural translate functions.
 * @param {object} row One row of profile, objects and visits.
 * @return {string} The words.
 */
function riskRowWords(l10n, row) {
	const { t, n } = l10n
	const labels = {
		high: t('dossiq', 'High'),
		medium: t('dossiq', 'Medium'),
		low: t('dossiq', 'Low'),
	}
	const objects = Math.max(0, Number(row?.objects) || 0)
	return t('dossiq', '{profile}: {objects}, {frequency}', {
		profile: labels[row?.profile] || String(row?.profile || ''),
		objects: n('dossiq', '%n object', '%n objects', objects),
		frequency: frequencyWords(l10n, row?.visitsPerYear),
	})
}

/**
 * The plan the card opens on: the current year's, else the latest.
 *
 * @param {Array<object>} plans The plan records.
 * @param {number} currentYear This year.
 * @return {object|null} The plan to show.
 */
export function initialPlan(plans, currentYear) {
	const list = (Array.isArray(plans) ? plans : []).filter((plan) =>
		Number.isInteger(Number(plan?.year)),
	)
	if (list.length === 0) {
		return null
	}
	return (
		list.find((plan) => Number(plan.year) === currentYear)
		|| list.slice().sort((a, b) => Number(b.year) - Number(a.year))[0]
	)
}
