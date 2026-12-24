/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lenses, the deadline column and the bulk actions on the two index
 * pages, as the manifest declares them.
 *
 * Three of these assertions exist because the failure they catch is silent.
 *
 * A `quickFilters` list ACTIVATES A CHIP ON MOUNT — the one marked
 * `default`, and the FIRST one when none is marked. So a page that ships a
 * Mine chip without an All chip marked `default` narrows every reader's
 * first paint to their own rows, and an empty result reads as an empty
 * register rather than as a filter. The default assertion is the guard.
 *
 * The Unclaimed chip and the team queue view's filter are the same two
 * conditions written twice. Nothing at runtime compares them, so they drift
 * the moment one side is edited; the deep-equal here is what makes "the two
 * lists agree" a fact rather than an intention.
 *
 * An operator filter is spelled `deadline[lt]`, a FLAT key. The nested
 * `{ deadline: { lt: '@today' } }` form is what a reader reaches for, and
 * `buildQueryString` JSON-stringifies a nested object value — the API then
 * receives the literal string `{"lt":"@today"}` and matches nothing, with no
 * error anywhere. The shape assertion is the only place that shows.
 *
 * @spec openspec/specs/my-work/spec.md
 * @spec openspec/specs/task-management/spec.md
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/specs/signalering-widgets/spec.md
 * @spec openspec/specs/case-bulk-status-transition/spec.md
 */

import { TODAY_DELTA_RE } from '@conduction/nextcloud-vue/src/utils/sentinelTokens.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { pageWidgets } from './helpers/pageViews.js'

const ROOT = path.resolve(__dirname, '../..')
const MANIFEST_PATH = path.join(ROOT, 'src', 'manifest.json')

const manifest = JSON.parse(fs.readFileSync(MANIFEST_PATH, 'utf8'))
const iconsSource = fs.readFileSync(path.join(ROOT, 'src', 'icons.js'), 'utf8')
const bulkActionsSource = fs.readFileSync(
	path.join(ROOT, 'src', 'utils', 'caseBulkActions.js'),
	'utf8',
)
const registrySource = fs.readFileSync(path.join(ROOT, 'src', 'registry.js'), 'utf8')

/**
 * One page as the manifest declares it.
 *
 * @param {string} id The manifest page id.
 * @return {object} The page entry.
 */
const page = (id) => manifest.pages.find((entry) => entry.id === id)

/**
 * The quick-filter chips of one index page.
 *
 * @param {string} id The manifest page id.
 * @return {Array<object>} The chips, in declaration order.
 */
const chips = (id) => page(id).config.quickFilters

/**
 * One chip by its label.
 *
 * @param {string} id The manifest page id.
 * @param {string} label The chip label.
 * @return {object|undefined} The chip entry.
 */
const chip = (id, label) => chips(id).find((entry) => entry.label === label)

/**
 * The six lens labels, in the order both index pages declare them.
 *
 * ONE list, asserted against both pages, because the parallel between the
 * two lists is the point rather than a coincidence: a person who learned the
 * Cases chips has learned the Tasks chips, and only the field underneath
 * differs. Two separate literals would let the pages drift apart while both
 * tests stayed green, which is the failure `a-test-that-feeds-two-different-
 * literals` names.
 */
const LENSES = [
	'All',
	'My cases',
	'Unclaimed',
	'Closed',
	'Overdue',
	'Deadline this week',
]

/**
 * The lens the Cases list gained with `lifecycle-acts-on-the-case`.
 *
 * A draft binds no statutory term and belongs in no working list, so every
 * other lens excludes it and My drafts is the only way back to one. It has no
 * counterpart on a list of tasks, so it is filtered out of the parity check
 * below exactly as Unread is.
 */
const DRAFTS_LENS = 'My drafts'

/**
 * The lens that shows drafts beside the working set (decision 201).
 *
 * A draft is its own object in the status draft (decision 180), and a list of
 * tasks holds none, so this chip has no counterpart there either.
 */
const WITH_DRAFTS_LENS = 'With drafts'

/**
 * The Cases chips, which carry one lens the Tasks list does not.
 *
 * Unread is a per-USER lens over OpenRegister's read state, not a field of the
 * row, so it has no counterpart on a list of tasks and the parallel above is
 * deliberately left unbroken. It is asserted in its own file,
 * `caseListUnread.spec.js`, which names the chip, its flat boolean key and the
 * column beside it.
 *
 * Handed on is the second such lens, and it is spelled out here rather than
 * spliced into LENSES because the list is no longer LENSES plus one: two
 * Cases-only chips sit at different positions, and `slice(1)` with two
 * insertions reads as arithmetic rather than as an order anybody chose. Its
 * key and its filter are asserted in `handingACaseOver.spec.js`.
 */
/** How many of the chips below render in the strip; the rest sit behind the '⋯' chip. */
const VISIBLE_LENS_COUNT = 4

const CASE_LENSES = [
	// The first VISIBLE_LENS_COUNT are the pills; everything after them sits
	// behind the '⋯' chip, so the order of this array is what the reader sees.
	'All',
	'Unread',
	// Two lenses over a stored, facetable boolean on the case. `Waiting on the
	// applicant` (aanvullingsverzoek-as-a-record row 1.17, #2858) is what the
	// APPLICANT still owes; `Needs attention`
	// (markers-and-assessments-on-the-case row 2.36, #2837) is the flag a named
	// person raised. They are the everyday two, which is why they are pills.
	'Waiting on the applicant',
	'Needs attention',
	// Two lenses over per-user platform state rather than a field of the case
	// (case-followers row 13.18, openregister `object-watchers`;
	// case-number-and-favourites row 2.19). They answer about YOU, not about
	// the case: the cases you follow and the ones you last opened. Following
	// is the one lens for the cases you picked out since a favourite became a
	// follow with notifications off (one-follow-control), and it sits before
	// Recently opened because a case you chose outranks one you happened to
	// open. Both are behind the '⋯' chip rather than in the strip: the cap
	// keeps the pills for the lenses a handler reaches for every morning.
	'Following',
	'Recently opened',
	// The risk this organisation assessed
	// (markers-and-assessments-on-the-case row 2.40, #2837). It sits before
	// Mine because it is about the CASE, and Mine onwards are about who is
	// holding it.
	'Assessed high risk',
	'My cases',
	'Unclaimed',
	'Handed on',
	'Closed',
	// The one lens that ASKS for archived cases (archived-cases-leave-the-lenses
	// REQ-CM-42). It sits after Closed because a case is closed before it is
	// filed, and every lens above it is the working set the platform already
	// excludes the archive from, which is why not one of them spells the
	// exclusion out.
	'Archived',
	// case-search-declares-its-fields REQ-CSD-04: closed, with nobody having
	// recorded what the outcome was. It sits after Closed because it narrows
	// that set, and is deliberately not folded into it: Closed is finished
	// work.
	'Closed with no result',
	DRAFTS_LENS,
	// The one lens that asks for drafts beside the working set (decision 201,
	// REQ-CM-79). OpenRegister leaves drafts out of every list by default, so
	// this chip is the filter that shows them. It sits beside My drafts
	// because both are about drafts: that one is yours alone, this one is the
	// working set with every draft you may read in it.
	WITH_DRAFTS_LENS,
	'Overdue',
	'Deadline this week',
	// fees-and-payments-on-the-case (#2930): the cases whose type makes a fee
	// due and whose payment shillinq has not confirmed. It sits with the two
	// clock lenses because it is the same question about a different clock:
	// what this case is waiting on before it can move.
	'Awaiting payment',
	'Stuck',
	// The cases whose term stands still (DqCases "Opgeschort"): a term clock of
	// the case is paused under Awb 4:5. Last, because it is the newest lens and
	// the full structure shows only the first four.
	'Suspended',
]

/**
 * The four chips the Cases list carries and the Tasks list cannot.
 *
 * Named once so the parity test below subtracts exactly these and nothing
 * else: a hand-written `filter` per exception is how a fifth Cases-only lens
 * would quietly stop being compared at all.
 *
 * Each is Cases-only for its own reason. Unread is a per-USER lens over
 * OpenRegister's read state on the `case` schema. Handed on is about a case
 * moving between teams, which a task does not do on its own. My drafts is a
 * case nobody has accepted yet, and a task belongs to a case that already
 * exists. Stuck reads `statusDwellBreached`, written when a case sits in a
 * STATUS longer than that status allows, and a task has neither a status type
 * nor a maximum dwell. Closed with no result narrows on `result_isnull`, and a
 * result is the OUTCOME of a case: a task carries none, so the Tasks lens
 * vocabulary (`scope`, `isTerminal`, `overdue`, `dueAfter`) has nothing to say
 * it with.
 */
const CASES_ONLY = [
	'Unread',
	'Following',
	'Recently opened',
	'Waiting on the applicant',
	'Needs attention',
	'Assessed high risk',
	'Handed on',
	// A task is not archived through the case's marker: the Tasks index reads
	// OpenRegister's task engine through a named entity source, not the `case`
	// schema, so `_archived` on that list would narrow nothing.
	'Archived',
	// A case closes with or without a result; a task completes and has none.
	'Closed with no result',
	DRAFTS_LENS,
	WITH_DRAFTS_LENS,
	// A fee is due on a CASE, under its type's own rule; a task carries no
	// payment of its own and nothing on the Tasks list could answer this.
	'Awaiting payment',
	'Stuck',
	// A pause belongs to a case's term; a task has no term of its own to pause.
	'Suspended',
]

describe('Cases index lenses', () => {
	it('declares the seventeen chips in order', () => {
		expect(chips('Cases').map((entry) => entry.label)).toEqual(CASE_LENSES)
	})

	it('narrows Suspended on a paused term of the open case, through the term rows that point at it', () => {
		const suspended = chip('Cases', 'Suspended')
		expect(suspended.filter).toEqual({
			'_related[deadlineInstance][case][status]': 'paused',
			isFinalStatus: false,
			statusHiddenInLists: false,
			isDraft: false,
		})
	})

	it('shows four chips and hands the rest to the overflow chip', () => {
		const cases = page('Cases').config
		expect(cases.quickFilterMaxVisible).toBe(VISIBLE_LENS_COUNT)
		// Seventeen pills wrap the actions bar and squeeze the count beside them.
		// The cap makes the ORDER above load-bearing, so the four are named
		// here: moving a lens up or down moves it in or out of the strip.
		expect(
			cases.quickFilters
				.slice(0, VISIBLE_LENS_COUNT)
				.map((entry) => entry.label),
		).toEqual(['All', 'Unread', 'Waiting on the applicant', 'Needs attention'])
	})

	it('marks All as the default chip and nothing else', () => {
		const defaults = chips('Cases').filter((entry) => entry.default === true)
		expect(defaults).toHaveLength(1)
		expect(defaults[0].label).toBe('All')
		// All was literally `{}` until `case-type-authoring-extras` gave a
		// status a `hiddenInLists` flag: a status marked hidden keeps its
		// cases off every lens but Closed, and All is the lens the index
		// opens on. The ONE condition is still the whole filter — no
		// assignee, no case type, nothing that narrows to a person's own
		// work — which is what this test has always been guarding.
		// Two conditions now, and neither narrows to a person's own work,
		// which is what this test has always been guarding. A hidden status
		// and a draft are properties of the CASE: one is a status its
		// administrator marked hidden, the other is a case nobody has accepted
		// yet. An assignee condition here would still be the defect.
		expect(defaults[0].filter).toEqual({
			statusHiddenInLists: false,
			isDraft: false,
		})
	})

	it('keeps closed cases out of Mine and Unclaimed', () => {
		expect(chip('Cases', 'My cases').filter.isFinalStatus).toBe(false)
		expect(chip('Cases', 'Unclaimed').filter.isFinalStatus).toBe(false)
	})

	it('scopes Mine to the signed-in user through @me', () => {
		expect(chip('Cases', 'My cases').filter.assignee).toBe('@me')
	})

	it('shows closed cases under Closed only', () => {
		expect(chip('Cases', 'Closed').filter).toEqual({ isFinalStatus: true })
	})

	it('gives Unclaimed the same filter as the team queue view', () => {
		expect(chip('Cases', 'Unclaimed').filter).toEqual(
			page('Cases').config.defaultSavedViews.find(
				(view) => view.slug === 'team-queue',
			).overrides.lockedFilters,
		)
	})

	it('offers exactly one lens that asks for archived cases', () => {
		// REQ-CM-42. One lens rather than a toggle on every page (D-3), and a
		// chip rather than a menu entry (ADR-097).
		const asking = chips('Cases').filter(
			(entry) => entry.filter && '_archived' in entry.filter,
		)
		expect(asking).toHaveLength(1)
		expect(asking[0].label).toBe('Archived')
		expect(asking[0].filter).toEqual({ _archived: true })
	})

	it('offers exactly one lens that shows drafts beside the working set', () => {
		// Decision 201, REQ-CM-79. `_drafts` is OpenRegister's lens over the
		// stored status: absent is the work list, `any` is drafts beside the
		// rest. A flat string, because a nested value is JSON-stringified into
		// the query and matches nothing.
		const asking = chips('Cases').filter(
			(entry) => entry.filter && '_drafts' in entry.filter,
		)
		expect(asking).toHaveLength(1)
		expect(asking[0].label).toBe(WITH_DRAFTS_LENS)
		expect(asking[0].filter).toEqual({
			isFinalStatus: false,
			statusHiddenInLists: false,
			_drafts: 'any',
		})
	})

	it('is not the default lens, so drafts are hidden on the first paint', () => {
		expect(chip('Cases', WITH_DRAFTS_LENS).default).toBeUndefined()
		expect(
			chips('Cases').findIndex((entry) => entry.label === WITH_DRAFTS_LENS),
		).toBeGreaterThanOrEqual(VISIBLE_LENS_COUNT)
	})

	it('asks for drafts on no other staff list', () => {
		// The exclusion is the platform's default. A page that spelled
		// `_drafts: false` would be a second copy of that rule, and a page
		// that spelled `any` in its base filter would show drafts to
		// everybody who opens it.
		const asking = manifest.pages
			.filter((entry) => entry.type === 'index')
			.filter((entry) =>
				JSON.stringify(entry.config?.filter ?? {}).includes('_drafts'),
			)
		expect(asking).toEqual([])
		expect(
			'_drafts'
				in page('Cases').config.defaultSavedViews.find(
					(view) => view.slug === 'team-queue',
				).overrides.lockedFilters,
		).toBe(false)
	})

	it('is not the default lens, so the archive is never the first paint', () => {
		expect(chip('Cases', 'Archived').default).toBeUndefined()
	})

	it('adds no navigation entry for the archive', () => {
		// REQ-CM-42, ADR-097. The Archived lens is reachable from the Cases
		// page and nowhere else. A menu entry would make the archive look like
		// a second place cases live, which is exactly what an archive is not.
		const archiveEntries = (manifest.menu ?? []).filter((entry) =>
			JSON.stringify(entry).toLowerCase().includes('archived'),
		)
		expect(archiveEntries).toEqual([])
	})

	it('leaves every working lens free of an archive filter', () => {
		// 🔴 THE EXCLUSION IS THE PLATFORM'S, NOT THIS PAGE'S. OpenRegister's
		// object list, aggregation endpoint and search providers all exclude
		// archived objects unless a query asks for them, so a working lens
		// that spelled `_archived: false` would be a second copy of a rule
		// that already holds. Two spellings of one rule is how a list and the
		// tile beside it come to disagree.
		const spelled = chips('Cases').filter(
			(entry) =>
				entry.label !== 'Archived'
				&& entry.filter
				&& '_archived' in entry.filter,
		)
		expect(spelled).toEqual([])
	})

	it('keeps the archive out of the team queue by the same default', () => {
		// The team queue view's filter carries no archive condition either, and it
		// does not need one twice over: the platform excludes archived objects
		// from every list, and a case can only be archived after it has ended,
		// which `isFinalStatus: false` already keeps out.
		const queue = page('Cases').config.defaultSavedViews.find(
			(view) => view.slug === 'team-queue',
		).overrides.lockedFilters
		expect('_archived' in queue).toBe(false)
		expect(queue.isFinalStatus).toBe(false)
	})

	it('spells the Overdue operator as a flat bracket key', () => {
		expect(chip('Cases', 'Overdue').filter).toEqual({
			isFinalStatus: false,
			statusHiddenInLists: false,
			isDraft: false,
			'deadline[lt]': '@today',
		})
	})

	it('gives Due this week the half-open window on deadline', () => {
		expect(chip('Cases', 'Deadline this week').filter).toEqual({
			isFinalStatus: false,
			statusHiddenInLists: false,
			isDraft: false,
			'deadline[gte]': '@today',
			'deadline[lt]': '@today+7d',
		})
	})
})

describe('Tasks index lenses', () => {
	it('declares the same six labels as the Cases list shares with it, in order', () => {
		expect(chips('Tasks').map((entry) => entry.label)).toEqual(LENSES)
		// The parity is still asserted, with the three lenses a task list
		// cannot carry taken out rather than the whole comparison dropped.
		// Unread is a per-USER lens over OpenRegister's read state on the
		// `case` schema, and a task is a different object with a read state of
		// its own. Handed on reads `handoverPending`, which a case carries
		// because a case is what moves between teams; a task moves with its
		// case. Stuck reads a case sitting in a STATUS longer than that status
		// allows, and a task has neither a status type nor a maximum dwell.
		// The day any of the three grows a counterpart, this filter says so.
		expect(chips('Tasks').map((entry) => entry.label)).toEqual(
			chips('Cases')
				.map((entry) => entry.label)
				.filter((label) => CASES_ONLY.includes(label) === false),
		)
	})

	it('marks All as the default chip', () => {
		const defaults = chips('Tasks').filter((entry) => entry.default === true)
		expect(defaults).toHaveLength(1)
		expect(defaults[0].label).toBe('All')
	})

	it('keeps completed tasks out of Mine and Unclaimed', () => {
		// The two person-scoped lenses, and the only two. `scope` says so
		// rather than relying on the default, which is the point of the
		// test below.
		expect(chip('Tasks', 'My cases').filter).toEqual({
			scope: 'assigned',
			isTerminal: false,
		})
		expect(chip('Tasks', 'Unclaimed').filter).toEqual({
			scope: 'pooled',
			isTerminal: false,
		})
	})

	it('shows completed tasks under Closed only', () => {
		expect(chip('Tasks', 'Closed').filter).toEqual({
			scope: 'all',
			isTerminal: true,
		})
	})

	/**
	 * 🔴 EVERY LENS NAMES ITS SCOPE, and four of the six name `all`.
	 *
	 * The task endpoint defaults to `scope: assigned`. A lens that left
	 * `scope` off would therefore answer "my closed tasks" where this list
	 * has always meant "closed tasks", and it would do it quietly: the
	 * table renders, the count is plausible, and only somebody who knows
	 * what their colleagues are working on would notice the rows missing.
	 * That is why this is asserted per lens rather than left to the reader
	 * of the manifest note.
	 */
	it('names a scope on every lens, so none inherits the assigned default', () => {
		for (const entry of chips('Tasks')) {
			expect(
				entry.filter.scope,
				`${entry.label} declares no scope`,
			).toBeTruthy()
		}

		const personal = chips('Tasks')
			.filter((entry) => entry.filter.scope !== 'all')
			.map((entry) => entry.label)
			.sort()
		expect(personal).toEqual(['My cases', 'Unclaimed'])
	})

	it('asks the engine for the two due windows rather than deriving them', () => {
		// `overdue` is the engine's own derived filter, so dossiq stops
		// comparing a date string against a `dueDate` column that no longer
		// exists. The week window is a real pair of instants. The engine's
		// `overdue` compares the deadline with now and nothing else, so the
		// lens asks for open tasks too: a task completed after its deadline
		// is not overdue (the Cases Overdue lens leaves closed cases out the
		// same way; seen listed on the Zuiddrecht set, 5 Dec 2026).
		expect(chip('Tasks', 'Overdue').filter).toEqual({
			scope: 'all',
			isTerminal: false,
			overdue: true,
		})
		expect(chip('Tasks', 'Deadline this week').filter).toEqual({
			scope: 'all',
			isTerminal: false,
			dueAfter: '@today',
			dueBefore: '@today+7d',
		})
	})

	it('takes its columns from the source, priority included', () => {
		// REQ-TASK-004's first scenario names priority in the row. The page
		// no longer declares columns at all: the `tasks` source supplies
		// six, and its state and priority columns are badges whose colour
		// maps are built from the same t() calls as their labels. A copy
		// here would be a divergent one, which is what this change removes.
		expect(page('Tasks').config.columns).toBeUndefined()
		expect(page('Tasks').config.entitySource).toBe('tasks')
	})

	/**
	 * task-search-fields: a lens answers one of six fixed questions, a field
	 * lets you ask your own. Both reach the server and they compose.
	 *
	 * The sidebar only offers a filter for a property marked `facetable`, so
	 * a sidebar switched on with no declaration is a search box and nothing
	 * else. That is what this page shipped before, and it looks identical to
	 * a sidebar whose filters happen to match everything.
	 *
	 * Whether each declared field reaches a real inbox argument is asserted
	 * in `tests/vitest/taskSearchFields.spec.js`, under "every declared field
	 * maps to an inbox argument".
	 */
	it('declares five search fields beside the six lenses', () => {
		const config = page('Tasks').config
		expect(config.sidebar.enabled).toBe(true)

		const filters = Object.entries(config.sidebar.fields)
			.filter(([, prop]) => prop.facetable === true)
			.map(([key]) => key)
		// `kind` joined the four with case-reminder-as-task (#2920): a
		// reminder is an engine task like any other, so the only thing that
		// tells it apart from the work a flow scheduled is what sort of task
		// it is, and the list could not be asked that.
		expect(filters).toEqual(['objectUuid', 'state', 'priority', 'kind', 'dueAt'])
	})
})

/**
 * The two chips per page whose filter carries an `@`-token with arithmetic
 * in it.
 *
 * A token that is not in nextcloud-vue's CLOSED sentinel vocabulary does not
 * error: `resolveFilterValue` returns the string unchanged, `buildQueryString`
 * sends the literal `@today+7d` to OpenRegister, and the lens shows an empty
 * list that reads exactly like "no work due this week". `npm run
 * check:manifest` rejects an out-of-vocabulary token through the schema's
 * `$defs`, and this holds the same line for the delta grammar specifically,
 * against the library's own regex rather than a copy of it.
 */
describe('the relative-date tokens the windows are built from', () => {
	it('spells the week edge the way the library parses it', () => {
		for (const id of ['Cases', 'Tasks']) {
			const window = chip(id, 'Deadline this week').filter
			const far = Object.values(window).find(
				(value) => typeof value === 'string' && value.startsWith('@today+'),
			)
			expect(far, `${id} declares a forward day-delta token`).toBeTruthy()
			expect(TODAY_DELTA_RE.test(far)).toBe(true)
			expect(far.match(TODAY_DELTA_RE)[1]).toBe('+7')
		}
	})
})

/**
 * The dashboard / My Work widgets that link to the Cases page with a
 * deadline filter.
 *
 * `dashboard-tiles` merged `overdue-cases` and `deadline-alerts` into one
 * `deadlines` table whose window is WIDER than the Overdue chip: everything
 * already past its deadline AND everything due within three days. So the two
 * are held to different standards, on purpose. `kpi-overdue` counts open
 * overdue cases and nothing else, so its link must reproduce the Overdue
 * chip exactly; `deadlines` must reproduce its OWN filter, which is what
 * makes its count and its View all agree.
 *
 * dashboard-my-work-split (2026-09-13) moved `deadlines` off the Dashboard
 * page onto the My Work landing page (`MyWorkHome`); `kpi-overdue` stayed on
 * the Dashboard. Both pages are read here so either widget resolves.
 *
 * @return {object} The two pages' widgets, by id.
 */
function dashboardWidgets() {
	const byId = {}
	for (const pageId of ['Dashboard', 'MyWorkHome']) {
		for (const widget of pageWidgets(page(pageId))) {
			byId[widget.id] = widget
		}
	}
	return byId
}

/**
 * One widget's route query, whichever key it carries the route under.
 *
 * @param {object} widget The dashboard widget.
 * @return {object} The route query.
 */
function routeQuery(widget) {
	const route = widget.content.route || widget.content.viewAllRoute
	return route.query
}

/**
 * A filter map with every value stringified, because a route query is a URL
 * and every value in one is a string — an invariant
 * `dashboardViewAllRoutes.spec.js` holds for the whole dashboard.
 *
 * @param {object} filter The filter map.
 * @return {object} The same map with string values.
 */
function asQuery(filter) {
	return Object.fromEntries(
		Object.entries(filter).map(([key, value]) => [key, String(value)]),
	)
}

describe('the deadline widgets and the Overdue chip', () => {
	it('the Overdue stat tile carries exactly the Overdue chip filter', () => {
		const tile = dashboardWidgets()['kpi-overdue']

		expect(tile.content.route.name).toBe('Cases')
		expect(routeQuery(tile)).toEqual(asQuery(chip('Cases', 'Overdue').filter))
	})

	it('the deadline signals table carries its own, wider window', () => {
		// Not the chip's filter: this table also lists cases in the last
		// quarter of their term, so landing on overdue-only would show fewer
		// cases than the table just listed. What must hold is that the filter survives
		// the trip at all (triage item 4) and reaches the page as a flat
		// bracket key rather than a JSON-stringified object.
		const table = dashboardWidgets().deadlines
		const query = routeQuery(table)

		expect(table.content.viewAllRoute.name).toBe('Cases')
		expect(query).toEqual(asQuery(flattenFilter(table.content.source.filter)))
		expect(query.isFinalStatus).toBe('false')
		expect(Object.keys(query)).toContain('termSignalFrom[lte]')
	})
})

/**
 * Flatten an object-table `source.filter` to OpenRegister's bracket grammar,
 * the same shaping `dashboardViewAllRoutes.spec.js` does.
 *
 * @param {object} filter The widget's source filter.
 * @return {object} Bracket-grammar pairs.
 */
function flattenFilter(filter) {
	const out = {}
	for (const [key, value] of Object.entries(filter || {})) {
		if (value && typeof value === 'object' && !Array.isArray(value)) {
			for (const [op, inner] of Object.entries(value)) {
				out[`${key}[${op}]`] = String(inner)
			}
		} else {
			out[key] = String(value)
		}
	}
	return out
}

describe('the Deadline column', () => {
	/**
	 * The Deadline column entry of the Cases page.
	 *
	 * @return {object} The column entry.
	 */
	const deadlineColumn = () =>
		page('Cases').config.columns.find(
			(column) => typeof column === 'object' && column.key === 'deadline',
		)

	it('renders through the library date cell as a countdown', () => {
		// The library's `date` cell with `due` reads the days overdue in the
		// error colour from the day after the deadline, "Due today" on the
		// day itself, and with `upcomingLabel` the days left before it.
		expect(deadlineColumn().widget).toBe('date')
		expect(deadlineColumn().widgetProps.due.upcomingLabel).toEqual({
			one: '{count} day left',
			other: '{count} days left',
		})
	})

	it('declares the same countdown on every deadline column', () => {
		const deadlineColumns = []
		const walk = (node) => {
			if (Array.isArray(node)) {
				node.forEach(walk)
			} else if (node && typeof node === 'object') {
				if (
					node.key === 'deadline'
					&& typeof node.widget === 'string'
					&& node.widgetProps?.due
				) {
					deadlineColumns.push(node)
				}
				Object.values(node).forEach(walk)
			}
		}
		walk(manifest.pages)
		expect(deadlineColumns.length).toBeGreaterThan(1)
		for (const column of deadlineColumns) {
			expect(column.widget).toBe('date')
			expect(column.widgetProps.due.upcomingLabel.other).toBe(
				'{count} days left',
			)
		}
	})

	it('names no app cell widget, so the library draws it', () => {
		expect(
			fs.existsSync(path.join(ROOT, 'src', 'services', 'cellWidgets.js')),
		).toBe(false)
	})

	it('sorts on the stored deadline, not on the rendered text', () => {
		expect(deadlineColumn().sortable).not.toBe(false)
	})

	it('keeps its place after the assignee column', () => {
		const keys = page('Cases').config.columns.map((column) =>
			typeof column === 'string' ? column : column.key,
		)
		expect(keys.indexOf('deadline')).toBeGreaterThan(keys.indexOf('assignee'))
	})
})

describe('bulk actions on the Cases index', () => {
	/**
	 * The Cases page's bulk actions.
	 *
	 * @return {Array<object>} The bulk-action entries, in order.
	 */
	const actions = () => page('Cases').config.bulkActions

	it('offers reassign, the four lifecycle gestures, the anonymised export and Publish to GitHub', () => {
		expect(actions().map((action) => action.id)).toEqual([
			'reassign',
			'transition',
			'suspend',
			'resume',
			'extend-term',
			'export-anonymised',
			'publish-github',
		])
	})

	it('keeps the band to the five buttons DqCases draws and puts the anonymised export under More', () => {
		const inline = actions()
			.filter((action) => action.menu !== true)
			.map((action) => action.id)
		expect(inline).toEqual([
			'reassign',
			'transition',
			'suspend',
			'resume',
			'extend-term',
		])
		expect(
			actions().find((action) => action.id === 'export-anonymised').menu,
		).toBe(true)
		expect(actions().find((action) => action.id === 'publish-github').menu).toBe(
			true,
		)
	})

	it('names a handler that caseBulkActions.js exports AND the registry registers', () => {
		// Both halves matter and neither errors on its own: a handler name
		// with no function is a bulk action that does nothing when clicked,
		// and a function the registry does not carry is invisible to the
		// manifest renderer, which resolves the name through that map.
		for (const action of actions()) {
			expect(bulkActionsSource).toMatch(
				new RegExp(`export (?:async )?function ${action.handler}\\(`),
			)
			expect(registrySource).toMatch(
				new RegExp(
					`\\n\\t${action.handler}: \\{\\n\\t\\tkind: 'handler',\\n\\t\\thandler: ${action.handler},\\n`,
				),
			)
		}
	})

	it('names an icon that src/icons.js registers', () => {
		// An unregistered icon name renders NO icon, not a fallback glyph
		// (hydra gate-60), so a bulk action would appear as a bare label.
		for (const action of actions()) {
			expect(iconsSource).toMatch(new RegExp(`^\\t${action.icon},$`, 'm'))
		}
	})

	it('gives every action a label the catalogue can translate', () => {
		for (const action of actions()) {
			expect(typeof action.label).toBe('string')
			expect(action.label.length).toBeGreaterThan(0)
		}
	})
})

describe('what this change does NOT move', () => {
	it('keeps the team queue and Assigned to me as views of the case list', () => {
		// They were pages; they are views of Cases now (Ruben, 19 October 2026).
		const slugs = page('Cases').config.defaultSavedViews.map((view) => view.slug)
		expect(slugs).toEqual(expect.arrayContaining(['team-queue', 'my-work']))
		expect(page('Queue')).toBeUndefined()
		expect(page('MyWork')).toBeUndefined()
	})

	it('changes no menu entry', () => {
		// The list is exact ON PURPOSE: this change moved no menu entry, and an
		// exact list is what makes that a fact rather than an intention. A
		// LATER change may legitimately add an entry, and then this list grows
		// by exactly that entry. `Objects` (custom-objects-on-the-case) is the
		// first such addition, `Integrations`
		// (pluggable-integration-registry) the second, `Contacts`
		// (contacts-domain) the third and the `Organisations` right after it
		// (contacts-you-can-find) the fourth; every entry this change was
		// about is unmoved, in the same order. `Deleted cases`
		// (case-recycle-window) came and went again: cases are archival and
		// never deleted (cases-are-archival-no-delete).
		//
		// ONE ENTRY IS LABELLED `Organisations`: the KvK companies. The second
		// one, `TenantsMenu` (the multitenancy tenant), retired with dossiq's
		// tenant store (tenancy-onto-openregister-organisation step 5); a
		// tenant is an OpenRegister organisation and is administered there.
		// `Objection advisory committees` retired with its pages
		// (page-topology-cleanup D2.2): committees are decidiq governance bodies.
		expect(manifest.menu.map((entry) => entry.label)).toEqual([
			'Dashboard',
			// `Your queue` and `Close out your day` are the sixth and seventh
			// later additions (one-personal-queue, #2842): one page holding
			// everything waiting on the reader across four stores, and the
			// screen that closes the day against what they opened in it.
			'Your queue',
			'Team queue',
			'Assigned to me',
			'My work',
			'Contacts',
			'Organisations',
			'All cases',
			'Objects',
			'Tasks',
			'Close the day',
			'Workflow board',
			'Reports',
			'Lead time',
			'Process mining',
			// `Map` retired with the CaseMap page; the map is the Cases list
			// in map view, and `/map` redirects there.
			'Settings',
			'Documentation',
			'Marketplace',
			'Map layers',
			'Woo refusal grounds',
			'Case types',
			// The eighth later addition (attribute-catalogue-folders): the
			// attribute catalogue, beside the case types it files for. It
			// spends no top-level slot either, because it carries
			// `section: "settings"` like `Case types` and `Flows` do.
			'Attributes (catalogue)',
			'Flows',
			'Deadline monitoring',
			// Eight schemas that shipped with a register entry and no way in
			// (#2959, #2961, #2958): the offline inspection trio, the three
			// remaining sociaal domein records, the supplier portal accounts
			// and the data breach register. Each spends no top-level slot,
			// because all eight carry `section: "settings"`, and each existed
			// as stored data only an admin reading the register could see.
			'Field evidence',
			'Offline sync queue',
			'Offline sync conflicts',
			'Needs assessments',
			'Multidisciplinary consultations',
			'Supplier portal accounts',
			'Data breach register',
			'Integrations',
			'Features & roadmap',
			'Processing activities (AVG)',
			'AI oversight',
			// The register behind every case type, reachable from the app
			// rather than only from OpenRegister (#2911). It reads last
			// because it is the only entry that leaves dossiq.
			'Data model',
		])
	})
})
