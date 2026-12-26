/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Presentation logic for the capability comparison. Pure functions over
 * `openspec/parity/capabilities.json`, unit-testable in the node environment
 * (vitest.config.js: component specs need jsdom, these do not).
 *
 * THE APP BUNDLE DOES NOT IMPORT THIS ANY MORE. The comparison was a tab on
 * the in-app Features & roadmap page until 2026-10-07 and is now the
 * "How dossiq compares" page on dossiq.conduction.nl, which imports this file
 * from `docs/src/components/CapabilityComparison`. It stays here, beside the
 * data and its tests, so the docs page and the data have one set of helpers.
 *
 * ROWS AND PROPOSALS ARE TWO LISTS, AND ONLY ONE OF THEM IS SCORED.
 * `data.capabilities` holds the rows: every system has been read against each
 * of them, which is what makes a tally over them mean something.
 * `data.pending` holds the proposals: questions raised against one product and
 * not yet read against the rest. Every function here that counts, tallies or
 * compares reads `capabilities` and never `pending`, because a proposal has
 * one rated column out of five and putting it in a total would move our score
 * against cells nobody has filled. The page renders them, clearly marked, so a
 * reader can see the questions we are about to be measured on.
 *
 * The tallies are DERIVED here rather than stored in the JSON on purpose. A
 * stored total is a second copy of the truth that goes stale the moment a row
 * is corrected, and nothing would fail: the page would simply show a number
 * that no longer counts its own rows.
 *
 * @module utils/capabilityComparison
 */

/**
 * Ratings in the order they are counted and rendered. The audit emits no
 * other value; an unknown rating is counted under `unknown` rather than
 * dropped, so a bad row shows up as a number that does not add up instead of
 * disappearing silently.
 *
 * @type {ReadonlyArray<string>}
 */
export const RATINGS = Object.freeze(['yes', 'partial', 'no'])

/**
 * The columns the totals table and the legend show, ratings plus `unknown`.
 *
 * `unknown` is a real answer here, not a data error. A later round can add a
 * capability row without re-reading the products the earlier round rated, and
 * the honest cell for those three columns is empty. Leaving `unknown` out of
 * the totals would hide that: a reader would see three systems scored over a
 * smaller list than ours and no column explaining the difference.
 *
 * @type {ReadonlyArray<string>}
 */
export const RATING_COLUMNS = Object.freeze([...RATINGS, 'unknown'])

/**
 * Pick the reader's language variant of a labelled entry.
 *
 * The data file carries `name` (English) and `name_nl` (Dutch) side by side,
 * the same shape `docs/features.json` uses for `title`/`title_nl`. Dutch wins
 * only for a Dutch locale AND only when the Dutch string is actually present,
 * so a half-translated file degrades to English rather than to a blank cell.
 *
 * @param {{name: string, name_nl?: string}} entry Labelled entry from the data file.
 * @param {string} [locale] BCP 47 locale, e.g. `nl`, `nl_NL`, `en-GB`; English when absent.
 * @return {string} The label to render.
 * @spec openspec/specs/docs-product-pages/spec.md#requirement-every-user-visible-string-must-exist-in-dutch
 */
export function labelFor(entry, locale) {
	if (!entry) {
		return ''
	}
	if (isDutchLocale(locale) && hasDutchName(entry)) {
		return entry.name_nl
	}
	return entry.name ?? ''
}

/**
 * @param {string} [locale] BCP 47 locale.
 * @return {boolean} Whether the locale is a Dutch one (`nl`, `nl_NL`, `nl-BE`).
 */
function isDutchLocale(locale) {
	return String(locale || '')
		.toLowerCase()
		.startsWith('nl')
}

/**
 * @param {{name_nl?: string}} entry Labelled entry from the data file.
 * @return {boolean} Whether the entry carries a non-blank Dutch name.
 */
function hasDutchName(entry) {
	return typeof entry.name_nl === 'string' && entry.name_nl.trim() !== ''
}

/**
 * Count one system's ratings across a set of capability rows.
 *
 * @param {Array<object>} capabilities Capability rows.
 * @param {string} systemKey Key of the system column, e.g. `dossiq`.
 * @return {{yes: number, partial: number, no: number, unknown: number, total: number}} The tally.
 * @spec openspec/specs/docs-product-pages/spec.md#requirement-the-comparison-data-must-match-the-audit-it-came-from
 */
export function tally(capabilities, systemKey) {
	const counts = { yes: 0, partial: 0, no: 0, unknown: 0, total: 0 }
	for (const row of capabilities ?? []) {
		const rating = row?.[systemKey]
		counts[RATINGS.includes(rating) ? rating : 'unknown'] += 1
		counts.total += 1
	}
	return counts
}

/**
 * The proposals: questions raised against one product, not yet read against
 * the rest.
 *
 * A separate list rather than a flag on the rows, because every counting
 * function here would otherwise have to remember to exclude them, and the one
 * that forgot would publish a score over cells nobody had filled. A reader of
 * `data.capabilities` gets the scored list and cannot get this by accident.
 *
 * @param {object} data Parsed `openspec/parity/capabilities.json`.
 * @return {Array<object>} The pending proposals, or an empty list.
 * @spec openspec/specs/docs-product-pages/spec.md#requirement-the-page-must-present-the-capability-comparison-by-area
 */
export function pendingRows(data) {
	return data?.pending ?? []
}

/**
 * Group the capabilities by area, resolving labels for the given locale and
 * tallying every system per area.
 *
 * Areas come out in the order the data file declares them, which is the
 * audit's own numbering (1 Intake through 17 Multi-organisation). The row
 * `id` a reader sees is that numbering, so re-sorting the areas here would
 * put "13.1" above "1.1" on a page whose first column is the number.
 *
 * `capabilities` are the scored rows and `pending` are the proposals filed
 * under the same area. `tallies` counts the rows ONLY. An area can hold
 * proposals and no rows, which is what areas 14 to 17 are today: four
 * questions round 4 raised that had nowhere to go, each still waiting on
 * every column but ours.
 *
 * @param {object} data Parsed `openspec/parity/capabilities.json`.
 * @param {string} [locale] BCP 47 locale used to pick labels.
 * @return {Array<object>} One entry per area, each with its rows, proposals and tallies.
 * @spec openspec/specs/docs-product-pages/spec.md#requirement-the-page-must-present-the-capability-comparison-by-area
 */
export function groupByArea(data, locale = 'en') {
	const systems = (data?.systems ?? []).map((s) => s.key)
	const rows = data?.capabilities ?? []
	const proposals = pendingRows(data)
	return (data?.areas ?? []).map((area) => {
		const capabilities = rows
			.filter((row) => row.area === area.key)
			.map((row) => ({ ...row, label: labelFor(row, locale) }))
		const pending = proposals
			.filter((row) => row.area === area.key)
			.map((row) => ({ ...row, label: labelFor(row, locale) }))
		const tallies = {}
		for (const key of systems) {
			tallies[key] = tally(capabilities, key)
		}
		return {
			key: area.key,
			label: labelFor(area, locale),
			capabilities,
			pending,
			tallies,
		}
	})
}

/**
 * Tally every system over the whole comparison.
 *
 * @param {object} data Parsed `openspec/parity/capabilities.json`.
 * @return {Record<string, {yes: number, partial: number, no: number, unknown: number, total: number}>} Tally per system key.
 * @spec openspec/specs/docs-product-pages/spec.md#requirement-the-page-must-present-the-capability-comparison-by-area
 */
export function overallTallies(data) {
	const out = {}
	for (const system of data?.systems ?? []) {
		out[system.key] = tally(data?.capabilities ?? [], system.key)
	}
	return out
}

/**
 * Format the comparison date for the reader.
 *
 * The date is load-bearing copy, not decoration: it is the only thing on the
 * page that tells a reader how much to discount a rating by. It is rendered
 * through `Intl` so a Dutch reader gets `7 september 2026`, and falls back to
 * the raw ISO string when the runtime has no `Intl` data for the locale.
 *
 * @param {string} iso ISO 8601 date, e.g. `2026-09-07`.
 * @param {string} [locale] BCP 47 locale.
 * @return {string} A human-readable date.
 * @spec openspec/specs/docs-product-pages/spec.md#requirement-the-comparison-must-state-its-own-limits
 */
export function formatComparedOn(iso, locale = 'en') {
	if (typeof iso !== 'string' || iso.trim() === '') {
		return ''
	}
	return longUtcDateOrRaw(iso, locale)
}

/**
 * Intl options for a long date read in UTC: `7 september 2026`.
 *
 * @type {object}
 */
const LONG_UTC_DATE = {
	day: 'numeric',
	month: 'long',
	year: 'numeric',
	timeZone: 'UTC',
}

/**
 * An ISO date as a long UTC date in the locale, or the ISO string itself when
 * it is not a date or the runtime has no `Intl` data for the locale.
 *
 * @param {string} iso ISO 8601 date, e.g. `2026-09-07`.
 * @param {string} locale BCP 47 locale.
 * @return {string} A human-readable date.
 */
function longUtcDateOrRaw(iso, locale) {
	const parsed = new Date(`${iso}T00:00:00Z`)
	if (Number.isNaN(parsed.getTime())) {
		return iso
	}
	try {
		return new Intl.DateTimeFormat(
			locale.replace('_', '-'),
			LONG_UTC_DATE,
		).format(parsed)
	} catch {
		// No Intl data for this locale in this runtime. The ISO string is
		// still a date a reader can act on, which is the whole job here.
		return iso
	}
}

/**
 * The rows where every rival has the capability and we do not.
 *
 * DERIVED, never stored, for the same reason the tallies are. This answers the
 * one question a reader of a vendor's own comparison actually has, and it is
 * the question a stored sentence would go on answering after it stopped being
 * true. When the list comes back empty the page may say so; when a future
 * round fills it, the page names the rows instead of keeping the boast.
 *
 * `partial` on our side still counts as behind: the claim being made is that
 * three independent teams shipped something we did not, and a half-built
 * version of it does not refute that.
 *
 * @param {object} data Parsed `openspec/parity/capabilities.json`.
 * @return {Array<object>} Rows where every non-self system is `yes` and we are not.
 * @spec openspec/specs/docs-product-pages/spec.md#requirement-the-comparison-must-state-its-own-limits
 */
export function behindEveryRival(data) {
	const systems = data?.systems ?? []
	const self = systems.find((system) => system.isSelf)
	const rivals = systems.filter((system) => !system.isSelf)
	if (!self || rivals.length === 0) {
		return []
	}
	return (data?.capabilities ?? []).filter(
		(row) =>
			row[self.key] !== 'yes'
			&& rivals.every((rival) => row[rival.key] === 'yes'),
	)
}
