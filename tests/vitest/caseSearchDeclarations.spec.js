// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Every case field a person searches says how it is searched.
 *
 * 🔴 A DECLARED MATCH TYPE ALSO ENLISTS THE COLUMN IN THE FREE-TEXT SCAN.
 * `PropertySearchProfile::participatesInFreeText()` asks a different question
 * of a declared property than of a silent one: a silent property joins the
 * `_search` scan when it is a string whose format is not a date, and a
 * declared one joins it unless its type is `range`. So `matchType: exact` on
 * `isDraft` would put `isDraft::text ILIKE 'true'` into every free-text
 * search, and a search for the word "true" would return every draft. There is
 * no value meaning "filterable, never scanned", and `range` on a boolean is a
 * lie, so a boolean declares its control and nothing else. That is asserted
 * here rather than described in a note, because the failure is silent: the
 * extra rows look like a search that matched more.
 *
 * 🔴 THE VOCABULARIES ARE OPENREGISTER'S AND A WRONG VALUE IS REFUSED AT
 * SCHEMA SAVE. `PropertyValidatorHandler` checks `matchType` against
 * `PropertySearchProfile::MATCH_TYPES` and `inputControl` against
 * `INPUT_CONTROLS`. A typo here does not degrade to the old behaviour, it
 * fails the import, so the values are pinned against the constants.
 *
 * The register is merged the way `RegisterFragmentMerger` merges it, monolith
 * first and then `register.d/*.json` in sorted filename order, because that is
 * what OpenRegister imports. Asserting the fragment alone would pass while
 * a later fragment overwrote it.
 *
 * @spec openspec/changes/archive/2026-11-28-case-search-declares-its-fields/specs/case-search-via-or-unified-search/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const FRAGMENT_DIR = path.join(ROOT, 'lib', 'Settings', 'register.d')

/** `PropertySearchProfile::MATCH_TYPES`, openregister development. */
const MATCH_TYPES = ['exact', 'prefix', 'range', 'fuzzy', 'fulltext']

/** `PropertySearchProfile::INPUT_CONTROLS`, openregister development. */
const INPUT_CONTROLS = [
	'text',
	'select',
	'multiselect',
	'range',
	'date-range',
	'boolean',
]

/**
 * The properties that deliberately declare neither: an object, an array of
 * objects, or a JSON document held in a string column. None of them is typed
 * into a search box or offered as a filter, and declaring a match type would
 * put a serialised blob into the free-text scan.
 *
 * Kept alphabetical, so a name is looked up rather than scanned for, and so
 * two branches adding an entry collide in the merge instead of silently
 * listing it twice.
 */
const SILENT = [
	'aanvulling',
	'acknowledgementDuty',
	'actionResult',
	'activity',
	'admissibility',
	'approvalRefs',
	'attentionFlag',
	'attentionFlagHistory',
	'attentionMarkers',
	'commissieBesluit',
	'conversations',
	'erasureCounts',
	'erasureOutcome',
	'erasureProtected',
	'geometry',
	'handoverRecord',
	'intakeObligations',
	'intakeRefusal',
	'majorChannel',
	'mergeRelinked',
	'missingFields',
	'outboundCommunications',
	'portalDocuments',
	'portalFacts',
	'portalWrites',
	'properties',
	'publications',
	'relatedCases',
	'riskAssessment',
	'routing',
	'routingNote',
	'routingTakeBacks',
	'selectionListClass',
	'skippedPhases',
	'splitMovedItems',
	'statusDwellTotals',
	'statusHistory',
	'taskAttachments',
	'toetsRegisterB',
	'tweedeToets',
	'voorbereiding',
	'wooRequest',
	// Read-only calculations the PORTAL projects, not fields a desk list
	// filters on: who the resident is told is at turn, and the handling team's
	// public name (site-resident-portal-design D2, D4). Both are
	// `visible: false` and are written by the register's own expressions, so
	// there is no input to control.
	'portalTurn',
	// The case list's milestone line ("2/5 Besluit"), written by
	// CaseMilestoneProgressListener on every milestone save or delete: a display
	// value, never a filter (dossiq#5322).
	'milestoneProgress',
	// The channel as it arrived when it was not a slug: a ZGW URL kept so a ZGW
	// client reads back what it wrote (decision 171), never a filter.
	'communicationChannelSource',
	'assignedGroupPublicName',
	// The handler's name the resident reads (handler-public-name): written by
	// dossiq on every save when the team opts in, `visible: false`, a portal
	// line and never a desk filter, like the team's public name above.
	'assigneePublicName',
	// The case type's title copied onto the case for the portal's head line
	// (case-type-name): a desk filters by caseType itself, never by this copy.
	'caseTypeName',
	// The earlier Woo request this one started from: a reference the draft search
	// plan is copied from, `visible: false`, never a filter (woo-request-corpus-collection).
	'wooStartFrom',
	// What dossiq writes for the Woo requester (woo-dossier-shared-with-the-requester
	// REQ-WDS-002, REQ-WDS-003): a sentence and a link the portal shows, never a filter.
	'termNote',
	'resultLink',
	// The documents a requester sent with a request (decision 179): a list of
	// file references the case page shows, never typed into a search box.
	'attachments',
	// The subject's BSN and the sensitive answers (social-domain-lookup-over-cases):
	// only dossiq-sensitive reads them, so no desk list searches or filters on them.
	'subjectBsn',
	'sensitiveProperties',
	// Days from start to end of a completed case, a stored calculation a
	// dashboard averages (dossiq#10846): `readOnly`, `facetable: false`, never a
	// list filter.
	'turnaroundDays',
	// The co-applicant's pseudonymous portal subject (#7597): a one-way
	// reference dossiq seats as a role row, never typed into a search box.
	'coApplicantSubject',
	// The case type's acknowledgement term copied as an ISO 8601 duration
	// (#7861), a calculation the acknowledgement row reads, never a filter.
	'acknowledgementTerm',
	// How the deadline rule produced the deadline (0bec9e9ad, anchored terms):
	// rows of objects written by CaseAnchoredDeadlineListener.
	'deadlineBasis',
	// The site form's answers as filed (#7828): a JSON document, never a filter.
	'intakeAnswers',
	// The applicant's words in the portal's other languages (#8145): a map
	// dossiq writes on save and portaliq reads per language, `visible: false`,
	// never typed into a search box or offered as a filter.
	'portalTranslations',
	// The case type's closing survey and its wait (#8300, survey-object hand-over):
	// read-only calculations the closing-survey flow reads, `visible: false`,
	// never typed into a search box or offered as a filter.
	'closureSurvey',
	'closureSurveyDelay',
]

/**
 * Deep-merge an override onto a base, as `RegisterFragmentMerger::deepMerge`
 * does: objects key by key, lists concatenated, scalars overwritten.
 *
 * @param {object} base The base value.
 * @param {object} over The override value.
 * @return {object} The merged value.
 */
function deepMerge(base, over) {
	const out = { ...base }
	Object.entries(over).forEach(([key, value]) => {
		const current = out[key]
		if (Array.isArray(value) && Array.isArray(current)) {
			out[key] = current.concat(value)
			return
		}
		if (
			value
			&& typeof value === 'object'
			&& !Array.isArray(value)
			&& current
			&& typeof current === 'object'
			&& !Array.isArray(current)
		) {
			out[key] = deepMerge(current, value)
			return
		}
		out[key] = value
	})
	return out
}

/**
 * The `case` properties OpenRegister actually imports.
 *
 * @return {object} The merged property map.
 */
function mergedCaseProperties() {
	const readJson = (file) => JSON.parse(fs.readFileSync(file, 'utf8'))
	let register = readJson(
		path.join(ROOT, 'lib', 'Settings', 'dossiq_register.json'),
	)
	fs.readdirSync(FRAGMENT_DIR)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.forEach((name) => {
			register = deepMerge(register, readJson(path.join(FRAGMENT_DIR, name)))
		})
	return register.components.schemas.case.properties
}

const properties = mergedCaseProperties()

describe('the case declares how each of its fields is searched', () => {
	it('uses only match types and input controls openregister accepts', () => {
		const offenders = Object.entries(properties)
			.filter(
				([, definition]) =>
					(definition.matchType !== undefined
						&& !MATCH_TYPES.includes(definition.matchType))
					|| (definition.inputControl !== undefined
						&& !INPUT_CONTROLS.includes(definition.inputControl)),
			)
			.map(
				([name, definition]) =>
					`${name}: ${definition.matchType}/${definition.inputControl}`,
			)

		expect(offenders).toEqual([])
	})

	it('declares an input control on every property a list can filter on', () => {
		const undeclared = Object.entries(properties)
			.filter(([name]) => !SILENT.includes(name))
			.filter(([, definition]) => definition.inputControl === undefined)
			.map(([name]) => name)

		// A new case property lands here on purpose: either it says how it is
		// searched, or it joins SILENT with a reason.
		expect(undeclared).toEqual([])
	})

	it('gives a boolean a control and never a match type', () => {
		const booleans = Object.entries(properties).filter(
			([, definition]) => definition.type === 'boolean',
		)

		expect(booleans.length).toBeGreaterThan(0)
		booleans.forEach(([name, definition]) => {
			expect(`${name}:${definition.inputControl}`).toBe(`${name}:boolean`)
			expect(`${name}:${definition.matchType}`).toBe(`${name}:undefined`)
		})
	})

	it('reads the identifier whole and the prose by substring', () => {
		expect(properties.identifier.matchType).toBe('exact')
		expect(properties.title.matchType).toBe('fulltext')
		expect(properties.description.matchType).toBe('fulltext')
	})

	it('brackets every date rather than matching a term against it', () => {
		const dates = Object.entries(properties).filter(
			([name, definition]) =>
				!SILENT.includes(name)
				&& ['date', 'date-time'].includes(definition.format),
		)

		expect(dates.length).toBeGreaterThan(10)
		dates.forEach(([name, definition]) => {
			expect(`${name}:${definition.matchType}`).toBe(`${name}:range`)
			expect(`${name}:${definition.inputControl}`).toBe(`${name}:date-range`)
		})
	})

	it('picks a status, a type and a priority from a list', () => {
		;[
			'status',
			'caseType',
			'priority',
			'impact',
			'urgency',
			'confidentiality',
		].forEach((name) => {
			expect(`${name}:${properties[name].matchType}`).toBe(`${name}:exact`)
			expect(`${name}:${properties[name].inputControl}`).toBe(`${name}:select`)
		})
	})

	it('matches a tag loosely and a party name from the front', () => {
		expect(properties.tags.matchType).toBe('fuzzy')
		expect(properties.initiatorDisplayName.matchType).toBe('prefix')
		expect(properties.competentAuthority.matchType).toBe('prefix')
	})

	it('keeps the facetable flags the monolith already carried', () => {
		expect(properties.tags.facetable).toBe(true)
		expect(properties.status.facetable).toBe(true)
		expect(properties.isDraft.facetable).toBe(true)
	})
})
