// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Table and fact configuration for the admin cards that report rather than
 * edit: the Woo refusal grounds on Integrations, and the advice and
 * publication cards on VTH.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { translatePlural as n } from '@nextcloud/l10n'

/** Where the full list of Woo refusal grounds is kept and a ground is added. */
export const WOO_REFUSAL_GROUNDS_PATH = '/apps/dossiq/settings/woo-refusal-grounds'

/**
 * The Woo refusal grounds table's source: dossiq's grounds, by code.
 *
 * @return {object} The table source.
 * @spec openspec/specs/woo-refusal-grounds/spec.md
 */
export function wooRefusalGroundSource() {
	return {
		register: 'dossiq',
		schema: 'wooRefusalGround',
		sort: { field: 'code', dir: 'asc' },
	}
}

/**
 * The Woo refusal grounds table's columns: code, label, article, kind and
 * whether the ground can still be cited.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The columns.
 * @spec openspec/specs/woo-refusal-grounds/spec.md
 */
export function wooRefusalGroundColumns(t) {
	return [...wooRefusalGroundColumnsPart1(t), ...wooRefusalGroundColumnsPart2(t)]
}

/**
 * Part of what wooRefusalGroundColumns returns.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The part.
 */
function wooRefusalGroundColumnsPart1(t) {
	return [
		...wooRefusalGroundColumnsPart1Part1(t),
		...wooRefusalGroundColumnsPart1Part2(t),
	]
}

/**
 * Part of what wooRefusalGroundColumnsPart1 returns.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The part.
 */
function wooRefusalGroundColumnsPart1Part1(t) {
	return [
		{ key: 'code', label: t('dossiq', 'Code'), cellClass: 'cn-cell--strong' },
		{ key: 'label', label: t('dossiq', 'Label') },
		{ key: 'article', label: t('dossiq', 'Article') },
	]
}

/**
 * Part of what wooRefusalGroundColumnsPart1 returns.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The part.
 */
function wooRefusalGroundColumnsPart1Part2(t) {
	return [
		{
			key: 'kind',
			label: t('dossiq', 'Kind'),
			enum: ['absolute', 'relative', 'temporary'],
			enumLabels: {
				absolute: 'Absolute',
				relative: 'Relative',
				temporary: 'Temporary',
			},
		},
	]
}

/**
 * Part of what wooRefusalGroundColumns returns.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The part.
 */
function wooRefusalGroundColumnsPart2(t) {
	return [
		{
			key: 'status',
			label: t('dossiq', 'Active'),
			enum: ['active', 'retired'],
			enumLabels: { active: 'Yes', retired: 'No' },
			widget: 'badge',
			widgetProps: { colorMap: { active: 'success' } },
		},
	]
}

/**
 * Whole weeks when a number of days is a whole number of weeks, else days.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {number} days The days.
 * @return {string} The term in words.
 */
function termText(t, days) {
	return days > 0 && days % 7 === 0
		? n('dossiq', '{weeks} week', '{weeks} weeks', days / 7, { weeks: days / 7 })
		: n('dossiq', '{days} day', '{days} days', days, { days })
}

/**
 * How one advisory body is listed: internal, external, or external by email.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {{type: string, email?: string, name: string}} body The advisory body.
 * @return {string} The label.
 */
function adviserLabel(t, body) {
	if (body.type !== 'external') {
		return t('dossiq', '{name} (internal)', { name: body.name })
	}
	return body.email
		? t('dossiq', '{name} (external, by email)', { name: body.name })
		: t('dossiq', '{name} (external)', { name: body.name })
}

/**
 * The advice card's rows: the standard term, who is asked and when a reminder goes out.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} settings The `consultationSettings` initial state.
 * @param {Array<object>} bodies The active advisory bodies (`name`, `type`, `email`).
 * @return {Array<{label: string, value: string}>} The rows.
 * @spec openspec/specs/vth-admin-settings/spec.md
 */
export function adviceRows(t, settings, bodies) {
	const deadline = Number(settings.defaultDeadlineDays ?? 28)
	const warning = Number(settings.warningOffsetDays ?? 5)
	const advisers = bodies.map((body) => adviserLabel(t, body))
	return [
		standardTermRow(t, deadline),
		advisersRow(t, advisers),
		{ label: t('dossiq', 'Reminder'), value: termText(t, warning) },
	]
}

/**
 * The row with the standard advice term.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {number} deadline The standard term in days.
 * @return {object} The row.
 */
function standardTermRow(t, deadline) {
	return {
		label: t('dossiq', 'Standard term'),
		value: t('dossiq', '{term} after the request, adjustable per adviser', {
			term: termText(t, deadline),
		}),
	}
}

/**
 * The row with the advisers, muted while there are none.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {Array<string>} advisers The adviser labels.
 * @return {object} The row.
 */
function advisersRow(t, advisers) {
	return {
		label: t('dossiq', 'Advisers'),
		value: advisers.length > 0 ? advisers.join(', ') : t('dossiq', 'None yet'),
		muted: advisers.length === 0,
	}
}

/**
 * The publication date rules, by key, in words.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Record<string, string>} The rule texts.
 */
function publicationDateRules(t) {
	return {
		'first-wednesday': t('dossiq', 'First Wednesday after the decision'),
		'decision-date': t('dossiq', 'The day of the decision'),
	}
}

/**
 * The publication card's rows: the template, the publication date and the
 * objection period that runs from it.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} settings The `publicationSettings` initial state (`template`, `dateRule`).
 * @return {Array<{label: string, value: string}>} The rows.
 * @spec openspec/specs/vth-admin-settings/spec.md
 */
export function publicationRows(t, settings) {
	const dateRules = publicationDateRules(t)
	const notSet = t('dossiq', 'Not set')
	return [
		{
			label: t('dossiq', 'Template'),
			value: settings.template || notSet,
			muted: !settings.template,
		},
		publicationDateRow(t, dateRules[settings.dateRule], notSet),
		objectionPeriodRow(t),
	]
}

/**
 * The row with the publication date rule, muted while none is set.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {string|undefined} rule The rule in words.
 * @param {string} notSet The text for no rule.
 * @return {object} The row.
 */
function publicationDateRow(t, rule, notSet) {
	return {
		label: t('dossiq', 'Publication date'),
		value: rule ?? notSet,
		muted: !rule,
	}
}

/**
 * The row with the objection period.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The row.
 */
function objectionPeriodRow(t) {
	return {
		label: t('dossiq', 'Objection period'),
		value: t(
			'dossiq',
			'6 weeks after the publication date, unless the case type sets its own term; a reminder goes out one week before',
		),
	}
}
