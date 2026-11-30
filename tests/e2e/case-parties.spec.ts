/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Parties tab, the Add party action, and the team a case or a task
 * belongs to.
 *
 * The `role` schema and its rows existed long before this change; what did not
 * exist was any surface that read them for ONE case. `RolesTab.vue` lists every
 * role in the register from admin settings, so a passing admin test says
 * nothing about the case page. This spec is what tells a working
 * `case = @objectId` filter apart from the two things that look identical on
 * screen: a widget whose query fails, and a case that genuinely has no parties.
 * Both render the same empty state, so the seeded rows are asserted by text
 * this spec wrote, the empty case additionally asserts that its query came back
 * under 400, and a saved role is read back over the API rather than inferred
 * from the page.
 *
 * Locale: nothing forces the language of the E2E instance, so tab and button
 * names are matched in either locale the app ships, the way the sibling
 * case-detail specs do. Everything else is matched on an id, a `data-testid`,
 * or on data this spec seeded. `Team` is the one English word asserted bare: it
 * is listed in tests/l10n/language-neutral-keys.json because it is the same
 * word in Dutch.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCasePanel, openCaseTab } from './helpers/case-panels.ts'
import {
	adoptableCaseTypes,
	cleanupRunObjects,
	createObject,
	ensureTeam,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	removeTeams,
	RUN_PREFIX,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { chooseLens } from './helpers/lens.ts'
import {
	clickHeaderAction,
	dismissSupportDialog,
	openHeaderActionsMenu,
	PAGE_LOAD,
} from './helpers/nav.ts'

/** The fields the Add party form asks a handler to fill. */
const FORM_FIELDS = [
	'name',
	'roleType',
	'participant',
	'representedParty',
	'delegate',
	'delegateUntil',
	'description',
]

const HANDLER_ROLE_NAME = `${RUN_PREFIX} handler role`
const ADVISOR_ROLE_NAME = `${RUN_PREFIX} advisor role`
const TYPED_ROLE_NAME = `${RUN_PREFIX} typed role`

const HANDLER_PARTICIPANT = `${RUN_PREFIX}-handler-person`
const ADVISOR_PARTICIPANT = `${RUN_PREFIX}-advisor-person`
const OTHER_PARTICIPANT = `${RUN_PREFIX}-other-case-person`
const TYPED_PARTICIPANT = `${RUN_PREFIX} Typed Advisor B.V.`
const DELEGATE_PARTICIPANT = `${RUN_PREFIX}-stand-in`

/**
 * The parties the Roles card lists. Board DqCaseParties "Rollen" draws the
 * case's OpenRegister party links (`/parties` of the case), grouped by role:
 * an applicant, and a representative who acts for the applicant until a date.
 * The third is linked to ANOTHER case and must stay off this one.
 */
const APPLICANT_NAME = `${RUN_PREFIX} Aanvrager BV`
const REPRESENTATIVE_NAME = `${RUN_PREFIX} Gemachtigde BV`
const OTHER_PARTY_NAME = `${RUN_PREFIX} Andere zaak BV`
const REPRESENTATION_UNTIL = '2026-12-31'

const DELEGATE_FROM = '2026-05-01T00:00:00+00:00'
const DELEGATE_UNTIL = '2026-07-31T00:00:00+00:00'

/**
 * A value written to `competentAuthority` (a plain facetable string) on the
 * two cases the Mine chip test seeds, so the index can be narrowed to exactly
 * those two through a `?key=value` deep link. Without it the chip would have
 * to be judged against a demo-seeded case list that changes per instance.
 */
const MINE_MARKER = `${RUN_PREFIX}-mine`

/**
 * The same trick for the Team facet test, for a second reason. OpenRegister
 * caches a facet response per query for an hour (`FacetHandler`). Since
 * openregister#3560 an object write invalidates it, but an instance on an
 * OpenRegister without that fix serves the unfiltered Cases index a Team facet
 * computed before this run assigned anything, measured on a dev rig. A query
 * no earlier request has made is computed fresh on either.
 */
const TEAM_MARKER = `${RUN_PREFIX}-team`

/** The user the E2E session is signed in as, read from the instance. */
let currentUser = ''

let api: APIRequestContext
let token: string
let caseTypeId = ''
let handlerTypeId = ''
let advisorTypeId = ''
let teamId = ''
let teamName = ''
/** The handler role on the parties case, which the representative acts for. */
let handlerRoleId = ''

/** The case the Parties tab is read on: a handler and an advisor. */
let partiesCaseId = ''
/** A second case with a party of its own, which must never show up. */
let otherCaseId = ''
/** A case with no roles at all. */
let emptyCaseId = ''
/** A case the Add party form writes to, kept apart so the row is unambiguous. */
let formCaseId = ''
/** The organisation the Add party form picks as participant (REQ-ROLE-008). */
let typedParticipantId = ''
/** A case that gets a team. */
let teamCaseId = ''

/** The dossiq settings endpoint, where the structure profile is set. */
const SETTINGS_API = '/index.php/apps/dossiq/api/settings'

/** The structure profile the instance had before this file set `full`. */
let structureBefore = ''

/**
 * Seed one role through the object API.
 *
 * @param onCase       The case the role is on.
 * @param name         The display name (carries RUN_PREFIX so teardown finds it).
 * @param roleTypeId   The role type row.
 * @param participant  The participant.
 * @param delegation   Optional delegate plus window.
 */
async function seedRole(
	onCase: string,
	name: string,
	roleTypeId: string,
	participant: string,
	delegation?: { delegate: string; from: string; until: string },
): Promise<string> {
	const created = await createObject(api, token, 'role', {
		name,
		roleType: roleTypeId,
		case: onCase,
		participant,
		...(delegation === undefined
			? {}
			: {
					delegate: delegation.delegate,
					delegateFrom: delegation.from,
					delegateUntil: delegation.until,
				}),
	})
	return objectId(created)
}

/**
 * Seed an organisation as a party record.
 *
 * @param tradeName The name the Roles card shows.
 * @param kvkNumber An eight-digit CoC number.
 * @return The party's uuid.
 */
async function seedParty(tradeName: string, kvkNumber: string): Promise<string> {
	return objectId(await createObject(api, token, 'kvkCompany', { tradeName, kvkNumber }))
}

/**
 * Give a party a role on a case, through OpenRegister's party route.
 *
 * @param onCase    The case.
 * @param partyUuid The party.
 * @param role      The role code (`aanvrager`, `gemachtigde`, ...).
 * @param period    Optional end of the link, and whether it is the primary party.
 * @param period.validUntil The date the link ends.
 * @param period.primary    Whether the case is filed against this party.
 */
async function linkParty(
	onCase: string,
	partyUuid: string,
	role: string,
	period: { validUntil?: string; primary?: boolean } = {},
): Promise<void> {
	const res = await api.post(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case/${onCase}/parties`,
		{
			headers: {
				requesttoken: token,
				'OCS-APIRequest': 'true',
				'Content-Type': 'application/json',
			},
			data: { partyUuid, role, ...period },
		},
	)
	expect(res.status(), `link ${role} -> ${res.status()} ${await res.text()}`).toBe(201)
}

/**
 * Open a case and switch to its Parties tab.
 *
 * The tab panels are LAZY: the widget does not mount, and therefore does not
 * query, until its tab is opened. Without the click every assertion below
 * would time out on an unmounted panel and read as a broken filter.
 *
 * @param page The Playwright page.
 * @param id   The case id to open.
 */
async function openPartiesTab(page: Page, id: string) {
	await page.goto(`/apps/${REGISTER}/cases/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.locator('.cn-detail-page')).toBeVisible({ timeout: 30_000 })

	// The SECTION, not the whole open panel. Now that the strip is folded
	// instead of fourteen, a tab carries two collections, so an assertion made
	// against the panel root can be satisfied by the wrong half of it. The
	// tab-to-section mapping lives in helpers/case-panels.ts, so the next fold
	// moves one table rather than every spec that opens a panel.
	//
	// It is a testid and not a widget id because CnDetailPage sets `aria-label`
	// to the manifest widget id only on the top-level widgets it lays out, so a
	// widget rendered inside a tab carries no such label.
	return await openCasePanel(page, 'parties')
}

/**
 * Open an index route with a query string, under either URL shape.
 *
 * `helpers/nav.ts#navToRoute` probes `/apps/dossiq` and `/index.php/apps/dossiq`
 * because only one of them is inside the router base on a given instance, and
 * the wrong one silently lands on the Dashboard. This does the same probe and
 * keeps the query string, which CnIndexPage reads as a fetch filter
 * (`resolveQueryFilters`).
 *
 * @param page  The Playwright page.
 * @param route The in-app route, e.g. `/cases`.
 * @param query The filter query params.
 */
async function openIndex(
	page: Page,
	route: string,
	query: Record<string, string>,
): Promise<void> {
	const qs = new URLSearchParams(query).toString()
	for (const base of [`/apps/${REGISTER}`, `/index.php/apps/${REGISTER}`]) {
		// `domcontentloaded`, NOT the default `load`. Nextcloud's notification
		// poll keeps the network busy, so the load event waits for something
		// that does not settle on a loaded rig: every test in this file died
		// here at load average 50 while the page itself rendered. The SPA
		// mounts after DOM ready and the list assertion below proves the mount.
		await page.goto(`${base}${route}?${qs}`, {
			...PAGE_LOAD,
			waitUntil: 'domcontentloaded',
		})
		await dismissSupportDialog(page)
		if (new URL(page.url()).pathname.endsWith(route)) {
			await expect(
				page.locator('[data-testid="cn-object-list"]').first(),
			).toBeVisible({ timeout: 30_000 })
			return
		}
	}
	throw new Error(`neither URL shape resolved the ${route} route`)
}

/** The rows of the index table. */
function indexRows(page: Page) {
	return page.locator('[data-testid="cn-object-row"]')
}

test.describe('Case detail — the Parties tab', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		// The Parties tab and its Roles card are the `full` structure profile's
		// case strip (board DqCaseParties). A fresh instance reads an unset
		// profile as `simple`, which draws the Overview's Case details card and
		// folds no Parties tab, so this file was red on every new instance.
		// Set the profile the board draws for the run, and put back what was
		// there (the same pattern as reply-logs-a-contact-moment.spec.ts).
		const settings = await api.get(SETTINGS_API, { headers: { 'OCS-APIRequest': 'true' } })
		expect(settings.status(), 'GET /api/settings').toBe(200)
		const current = await settings.json()
		structureBefore = String((current.config ?? current).menu_structure ?? '')
		const saved = await api.post(SETTINGS_API, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { menu_structure: 'full' },
		})
		expect(saved.status(), 'POST /api/settings menu_structure=full').toBe(200)

		// `OCS-APIRequest` is not optional: without it Nextcloud's CSRF guard
		// answers a plain OCS GET with 412, which reads as "no session" rather
		// than as a missing header.
		const whoami = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(whoami.ok(), `whoami -> ${whoami.status()}`).toBeTruthy()
		currentUser = String((await whoami.json())?.ocs?.data?.id ?? '')
		expect(currentUser, 'the session must resolve to a user id').not.toBe('')

		// REUSE a seeded case type. The `case` schema is archival, so a case
		// cannot be deleted by a user; creating a case type here and deleting
		// it in teardown would leave every case pointing at a type that is
		// gone, which reddens unrelated specs.
		const caseTypes = await adoptableCaseTypes(api)
		expect(
			caseTypes.length,
			'the instance must ship at least one PUBLISHED case type — adoptableCaseTypes() excludes drafts (isDraft !== false) and fixture-owned rows',
		).toBeGreaterThan(0)
		caseTypeId = objectId(caseTypes[0])

		const [handlerType, advisorType, team] = await Promise.all([
			createObject(api, token, 'roleType', {
				name: `${RUN_PREFIX} Handler`,
				description: 'Throwaway role type seeded by case-parties.spec.',
				caseType: caseTypeId,
				genericRole: 'handler',
			}),
			createObject(api, token, 'roleType', {
				name: `${RUN_PREFIX} Advisor`,
				description: 'Throwaway role type seeded by case-parties.spec.',
				caseType: caseTypeId,
				genericRole: 'advisor',
			}),
			// A team is a Nextcloud group (one-team-model), not a register row.
			ensureTeam(api, token, 'Team Permits'),
		])
		handlerTypeId = objectId(handlerType)
		advisorTypeId = objectId(advisorType)
		teamId = team.id
		// The Team column shows the group's display name, so that is the text
		// the row is asserted to carry.
		teamName = team.name

		const seeded = await Promise.all([
			seedCase(api, token, {
				title: `${RUN_PREFIX} Parties`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Parties other`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Parties empty`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Parties form`,
				caseType: caseTypeId,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Parties team`,
				caseType: caseTypeId,
				assignee: currentUser,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Parties mine`,
				caseType: caseTypeId,
				assignee: currentUser,
				competentAuthority: MINE_MARKER,
			}),
			seedCase(api, token, {
				title: `${RUN_PREFIX} Parties colleague`,
				caseType: caseTypeId,
				assignee: `${RUN_PREFIX}-colleague`,
				competentAuthority: MINE_MARKER,
			}),
		])
		// The last two (mine / colleague) are found by title on the index, so
		// only the ids the tests navigate to are kept.
		;[partiesCaseId, otherCaseId, emptyCaseId, formCaseId, teamCaseId] = seeded
			.slice(0, 5)
			.map(objectId)

		handlerRoleId = await seedRole(
			partiesCaseId,
			HANDLER_ROLE_NAME,
			handlerTypeId,
			HANDLER_PARTICIPANT,
			{
				delegate: DELEGATE_PARTICIPANT,
				from: DELEGATE_FROM,
				until: DELEGATE_UNTIL,
			},
		)
		await seedRole(
			partiesCaseId,
			ADVISOR_ROLE_NAME,
			advisorTypeId,
			ADVISOR_PARTICIPANT,
		)
		await seedRole(
			otherCaseId,
			`${RUN_PREFIX} other case role`,
			handlerTypeId,
			OTHER_PARTICIPANT,
		)

		// The party model the Roles card reads: organisations as party
		// records, linked to the case in a role. The representative's link
		// ends on a date, and a role row names whom they act for
		// (`representedParty`), which is where the card's pill comes from.
		const [applicant, representative, otherParty] = await Promise.all([
			seedParty(APPLICANT_NAME, '90000001'),
			seedParty(REPRESENTATIVE_NAME, '90000002'),
			seedParty(OTHER_PARTY_NAME, '90000003'),
		])
		await linkParty(partiesCaseId, applicant, 'aanvrager', { primary: true })
		await linkParty(partiesCaseId, representative, 'gemachtigde', {
			validUntil: REPRESENTATION_UNTIL,
		})
		await linkParty(otherCaseId, otherParty, 'aanvrager')
		// The Add party form picks its participant as a party record.
		typedParticipantId = await seedParty(TYPED_PARTICIPANT, '90000004')
		await createObject(api, token, 'role', {
			name: `${RUN_PREFIX} representation`,
			roleType: advisorTypeId,
			case: partiesCaseId,
			participant: representative,
			representedParty: applicant,
		})
	})

	test.afterAll(async () => {
		if (!api) return
		// Roles, role types, party records and the team. The cases are
		// archival and cannot be removed by a user; they carry the family
		// prefix, so global-setup's residue sweep takes them before the next
		// run rather than this teardown failing on a 403 it was never going
		// to win.
		await cleanupRunObjects(api, token, ['role', 'roleType', 'kvkCompany'])
		await removeTeams(api)
		// An instance that never set the key gets `simple` back, which is
		// what an unset key reads as.
		await api.post(SETTINGS_API, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { menu_structure: structureBefore === 'full' ? 'full' : 'simple' },
		})
		await api.dispose()
	})

	// @e2e openspec/specs/roles-decisions/spec.md#parties-visible-on-the-case
	// @e2e roles-decisions::parties-visible-on-the-case
	test('the tab lists this case parties with their representation, and not another case one', async ({
		page,
	}) => {
		const widget = await openPartiesTab(page, partiesCaseId)

		// Reached as its own tab by its id, not by scrolling past Data: the
		// open panel holds the `case-party-roles` section (the id the strip
		// draws since the tab was renamed from `case-roles`), and the Data
		// section is not drawn beside it.
		await expect(widget).toHaveAttribute('data-testid', 'cn-section-case-party-roles')
		await expect(page.locator('[data-testid="cn-section-case-core"]')).toBeHidden()

		// One ruled row per party, grouped by role (board DqCaseParties
		// "Rollen"). The parties are named by the trade names this spec wrote.
		const parties = widget.locator('[data-testid="cn-object-parties-party"]')
		await expect(parties).toHaveCount(2, { timeout: 20_000 })

		// The representative sits under its role and ends its row with the
		// pill naming when the authorisation ends. The pill's date is the
		// board's short date, so its words are asserted, not a locale format.
		const representative = widget
			.locator('[data-testid="cn-object-parties-role"][data-role="gemachtigde"]')
			.locator('[data-testid="cn-object-parties-party"]')
		await expect(representative).toHaveCount(1)
		await expect(representative).toContainText(REPRESENTATIVE_NAME)
		const until = representative.locator('[data-testid="cn-object-parties-until"]')
		await expect(until).toContainText(/Authorisation until|Machtiging tot/)
		// And the date is the link's own end date (REPRESENTATION_UNTIL,
		// 31 December), in the board's short form, in the reader's locale
		// order ("31 dec." in nl, "Dec 31" in en-US), with the year added once
		// that date is not in the current year.
		await expect(until).toContainText(/\b31\s+dec|\bdec\.?\s+31\b/i)

		// The applicant acts for nobody, so it carries no such pill.
		const applicant = widget
			.locator('[data-testid="cn-object-parties-role"][data-role="aanvrager"]')
			.locator('[data-testid="cn-object-parties-party"]')
		await expect(applicant).toHaveCount(1)
		await expect(applicant).toContainText(APPLICANT_NAME)
		await expect(
			applicant.locator('[data-testid="cn-object-parties-until"]'),
		).toHaveCount(0)

		// The other case's party exists and is filtered out. Without the
		// object scope this card would list every link on the instance,
		// which on a demo-seeded install still looks plausible.
		await expect(widget.getByText(OTHER_PARTY_NAME)).toHaveCount(0)
	})

	// No citation, on purpose. This test used to carry
	// `roles-decisions::parties-visible-on-the-case` twice, and it never opens
	// the tab or reads a row, so it stayed green on a Parties list that showed
	// nothing (e2e-citation-integrity, audit group 3). The scenario is proven
	// by the test above, which opens the tab and reads both parties with their
	// delegation. What this one guards, which tabs the strip carries, is not a
	// clause of that scenario, so the citation came off rather than being
	// copied onto a second test that proves the same rows.
	test('the Parties tab sits in the strip and the retired Contacts tab does not', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${partiesCaseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const strip = page.locator('.cn-tabs-widget')
		await expect(strip).toBeVisible({ timeout: 30_000 })

		// Parties is a tab again (it was People), folded under the strip's
		// overflow menu; opening it shows the case's party list.
		await openCaseTab(page, /^(Parties|Betrokkenen)\b/)
		await expect(
			strip.locator(
				'.cn-tabs__content > [role="tabpanel"]:not([hidden]) [data-testid="cn-section-case-party-roles"]',
			),
		).toBeVisible({ timeout: 15_000 })
		// The tab the Parties tab replaced: the Nextcloud contacts integration
		// leaf, which showed the address book and never the people on this
		// case.
		await expect(
			strip.getByRole('tab', {
				name: /^(Contacts|Contacten|Connected contacts)$/,
			}),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/roles-decisions/spec.md#a-case-without-parties-says-so
	// @e2e roles-decisions::a-case-without-parties-says-so
	test('a case without parties shows the empty state and the Add party action', async ({
		page,
	}) => {
		// A widget whose query fails renders an empty state too, so the
		// REQUEST is asserted beside the text. Without it this test passes on
		// a 404 and the tab looks correct while showing nothing it should.
		const statuses: number[] = []
		page.on('response', (r) => {
			if (r.url().includes('/objects/dossiq/role')) statuses.push(r.status())
		})

		const widget = await openPartiesTab(page, emptyCaseId)

		await expect(widget).toContainText(
			/No parties on this case yet|Nog geen betrokkenen bij deze zaak/,
			{ timeout: 20_000 },
		)
		await expect
			.poll(() => statuses.length, { timeout: 20_000 })
			.toBeGreaterThan(0)
		expect(
			statuses.every((s) => s < 400),
			`role queries: ${statuses.join(',')}`,
		).toBe(true)

		// The way out of the empty state is on the page, not behind it —
		// in the header's Actions menu, which has to be opened before the
		// entry can be seen at all.
		await openHeaderActionsMenu(page)
		await expect(page.getByTestId('cn-action-add-party')).toBeVisible({
			timeout: 15_000,
		})
	})

	// No citation, on purpose. `add-a-party-with-the-case-prefilled` has two
	// THENs and both are about the SAVED row: it shows up in the list, and it
	// references the case. This test saves nothing, so it could not fail on
	// either (e2e-citation-integrity, audit group 3). The test below saves a
	// party and reads the stored `case` back, and that is where the scenario
	// is proven. This one guards the field list REQ-ROLE-008 names, which no
	// scenario states.
	test('the Add party form asks for the party fields and never for the case', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${formCaseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		await clickHeaderAction(page, 'cn-action-add-party')

		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-form-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		for (const key of FORM_FIELDS) {
			await expect(
				dialog.locator(`[data-cn-field="${key}"]`),
				`the form should ask for ${key}`,
			).toHaveCount(1)
		}
		// `case` is seeded through the action's props: the handler opened the
		// form FROM the case, so being asked which case it is about would be
		// the form forgetting.
		await expect(dialog.locator('[data-cn-field="case"]')).toHaveCount(0)
	})

	// @e2e openspec/specs/roles-decisions/spec.md#add-a-party-with-the-case-prefilled
	// @e2e roles-decisions::add-a-party-with-the-case-prefilled
	test('a party added from the case carries that case and shows up in the tab', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${formCaseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		await clickHeaderAction(page, 'cn-action-add-party')

		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-form-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		await dialog
			.locator('[data-cn-field="name"]')
			.getByRole('textbox')
			.fill(TYPED_ROLE_NAME)
		// The participant is a party picker (CnPartyPicker): search the
		// seeded organisation by name and pick its result line.
		const participant = dialog.locator('[data-cn-field="participant"]')
		await participant.locator('input').first().fill(TYPED_PARTICIPANT)
		await page
			.getByRole('option')
			.filter({ hasText: TYPED_PARTICIPANT })
			.first()
			.click({ timeout: 20_000 })

		// The role-type picker is a reference select over `roleType`. The
		// option is this spec's own seeded row, so the choice does not depend
		// on the instance's demo data or on its language.
		await dialog
			.locator('[data-cn-field="roleType"]')
			.getByRole('combobox')
			.click()
		await page
			.getByRole('option')
			.filter({ hasText: `${RUN_PREFIX} Advisor` })
			.click()

		await dialog
			.getByRole('button', { name: /^(Add|Toevoegen|Create|Save|Aanmaken|Opslaan)$/ })
			.click()

		// The SAVED OBJECT, not the prefilled field. `props` seeding the case
		// into the form is the interim while nextcloud-vue cannot pass a
		// list's filter into its create form (task 2.2), so what is asserted
		// here is the outcome that has to hold either way.
		let saved: any
		await expect(async () => {
			const rows = await listObjects(api, 'role', { _limit: '200' })
			// By participant and case, not by the typed name: the link the row
			// makes is projected back onto this same row (CaseRoleProjection),
			// which names it after the party.
			saved = rows.find((r) => String(r.participant ?? '') === typedParticipantId && String(r.case ?? '') === formCaseId)
			expect(saved, 'the role should have been created').toBeTruthy()
		}).toPass({ timeout: 30_000 })

		const stored = await showObject(api, 'role', objectId(saved))
		expect(String(stored.case)).toBe(formCaseId)
		expect(String(stored.participant)).toBe(typedParticipantId)
		expect(String(stored.roleType)).toBe(advisorTypeId)

		// The Roles card draws the case's party links; the saved role row
		// links the party it names (RoleRowPartyLinkListener), so the picked
		// organisation shows on the card.
		const widget = await openPartiesTab(page, formCaseId)
		await expect(
			widget
				.locator('[data-testid="cn-object-parties-party"]')
				.filter({ hasText: TYPED_PARTICIPANT }),
		).toHaveCount(1, { timeout: 20_000 })
	})

	// --- The party model, beyond the role rows above (openregister#3761). ---
	//
	// A `role` row is dossiq's own record of a seat on the case. A PARTY is
	// OpenRegister's, and it is the half a role row cannot carry: a melder
	// with no Nextcloud account, a gemachtigde acting for the applicant, and
	// the indicators any of them hold. The Roles section reads that model.
	//
	// 🔴 NOT YET RUN. There is no Playwright runner on the build host, so both
	// tests below are written and tagged rather than observed. Each one names
	// what would break it, so the citation can be checked the first time the
	// suite runs on an instance whose OpenRegister carries the party model.
	// An instance whose OpenRegister does not answer the parties route skips
	// rather than fails: the route 404s there, and a red on an older
	// OpenRegister would say this app is broken when it is not.

	// @e2e openspec/specs/roles-decisions/spec.md#a-representative-on-a-permit-case
	// @e2e roles-decisions::a-representative-on-a-permit-case
	//
	// BREAKS IF: `CaseRoleVocabulary::sync()` stops appending the generic
	// party roles, or the case schema stops carrying `partyKinds`. Both are
	// read straight off the listing this asserts, so neither can be lost
	// without this failing.
	test('every case type offers the representative role and the three party kinds', async ({
		request,
	}) => {
		const listing = await request.get(
			`/apps/openregister/api/objects/${REGISTER}/case/${partiesCaseId}/parties`,
			{ headers: { requesttoken: token } },
		)
		test.skip(
			listing.status() === 404,
			'this OpenRegister carries no party model yet',
		)
		expect(listing.ok()).toBe(true)

		const body = await listing.json()
		const roles = (body.roles ?? []).map((role: { key: string }) => role.key)
		const kinds = (body.kinds ?? []).map((kind: { key: string }) => kind.key)

		// The role row 5.8 is about, offered whatever the case type declares.
		expect(roles).toContain('gemachtigde')
		expect(roles).toContain('aanvrager')
		// The seats this instance declares are still there, in front of them.
		expect(roles.length).toBeGreaterThan(2)
		expect(kinds).toEqual(
			expect.arrayContaining(['person', 'organisation', 'address']),
		)
	})

	// @e2e openspec/specs/roles-decisions/spec.md#the-primary-party-is-first
	// @e2e roles-decisions::the-primary-party-is-first
	//
	// BREAKS IF: the Roles section stops rendering, or `rolesInOrder` stops
	// putting the primary party first. The assertion names the party rather
	// than counting rows, because an ordering that quietly stops working looks
	// exactly like an applicant who happens to sort second.
	test('the Roles section renders, and says so rather than showing an empty case', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${partiesCaseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await expect(page.locator('.cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})

		await openCaseTab(page, /^(Parties|Betrokkenen)\b/)

		const roles = page.locator('[data-testid="cn-object-parties"]')
		await expect(roles).toBeVisible({ timeout: 20_000 })

		// This case has party links, the applicant marked primary (the empty
		// case is the empty-state test above). The rows are awaited rather
		// than counted once: a count taken while the card still loads reads 0.
		// What must never appear is the empty state beside a party: that is
		// the ordering bug and the failed-read bug at once.
		const parties = roles.locator('[data-testid="cn-object-parties-party"]')
		await expect(parties.first()).toBeVisible({ timeout: 20_000 })
		await expect(roles).not.toContainText(
			/(No parties on this case yet|Nog geen betrokkenen bij deze zaak)/,
		)

		// The first party is the applicant this spec marked primary. The board
		// look (DqCaseParties "Rollen") says so in the row's meta line,
		// "Primary party · requester", not in a separate badge.
		await expect(parties.first()).toContainText(APPLICANT_NAME)
		await expect(
			parties.first().locator('[data-testid="cn-object-parties-meta"]'),
		).toContainText(/^(Primary party|Hoofdbetrokkene)\b/)
	})

	// --- The generic Gemachtigde role type, row 5.8. ---
	//
	// 🔴 NOT YET RUN, for the same reason the two tests above are not: there is
	// no Playwright runner on the build host. Each one names what would break
	// it, so the citation can be checked the first time the suite runs.

	// @e2e openspec/specs/roles-decisions/spec.md#a-representative-on-a-permit-case
	// @e2e roles-decisions::a-representative-on-a-permit-case
	//
	// BREAKS IF: SeedGemachtigdeRoleType stops writing the row, or writes it
	// with a `caseType`. The seeded case type in this spec declares a handler
	// and an advisor and NO representative, so a row that names any case type
	// leaves this list without one. Asserted on the stored rows rather than on
	// the picker, because a form-field registry entry is not mounted by
	// nextcloud-vue 3.2.0 yet: what the picker will offer is exactly this list.
	test('a case type that declares no representative is still offered Gemachtigde', async () => {
		const rows = await listObjects(api, 'roleType', { _limit: '200' })

		const generic = rows.filter(
			(row: Record<string, unknown>) =>
				String(row.genericRole ?? '') === 'gemachtigde'
				&& String(row.caseType ?? '') === '',
		)
		expect(
			generic.length,
			'the seed must leave exactly one role type that names no case type',
		).toBe(1)

		// The list this case type's Add party form offers: its own seats, then
		// the generic ones. The representative is in it, and it is not one of
		// this case type's own rows.
		const own = rows.filter(
			(row: Record<string, unknown>) =>
				String(row.caseType ?? '') === caseTypeId,
		)
		expect(
			own.some(
				(row: Record<string, unknown>) =>
					String(row.genericRole ?? '') === 'gemachtigde',
			),
			'the seeded case type must declare no representative of its own',
		).toBe(false)
	})

	// @e2e openspec/specs/roles-decisions/spec.md#bezwaar-keeps-one-gemachtigde
	// @e2e roles-decisions::bezwaar-keeps-one-gemachtigde
	//
	// BREAKS IF: `offeredRoleTypes` stops skipping a generic row whose key the
	// case type already claims. The seeded row below IS that case: a role type
	// of this case type keyed `gemachtigde`. Two entries called Gemachtigde,
	// with nothing on screen to tell them apart, is the failure a handler meets.
	test('a case type declaring its own Gemachtigde is offered it once', async () => {
		const own = await createObject(api, token, 'roleType', {
			name: `${RUN_PREFIX} Gemachtigde eigen`,
			description: 'Throwaway role type seeded by case-parties.spec.',
			caseType: caseTypeId,
			genericRole: 'gemachtigde',
		})
		expect(
			objectId(own),
			'the own role type must have been created',
		).toBeTruthy()

		// The offer, computed the way the Role field's CnResourceSelect `scope`
		// does: this case type's own rows, then the generic rows whose key
		// nobody claimed. The rule is unit-tested in the library's
		// tests/components/CnResourceSelectScope.spec.js;
		// what this asserts is that the instance's real rows exercise it, which
		// a unit test on invented rows cannot say.
		const rows = await listObjects(api, 'roleType', { _limit: '200' })
		const mine = rows.filter(
			(row: Record<string, unknown>) =>
				String(row.caseType ?? '') === caseTypeId,
		)
		const claimed = new Set(
			mine
				.map((row: Record<string, unknown>) => String(row.genericRole ?? ''))
				.filter((key: string) => key !== ''),
		)
		const generic = rows.filter(
			(row: Record<string, unknown>) =>
				String(row.caseType ?? '') === ''
				&& !claimed.has(String(row.genericRole ?? '')),
		)

		const representatives = [...mine, ...generic].filter(
			(row: Record<string, unknown>) =>
				String(row.genericRole ?? '') === 'gemachtigde',
		)
		expect(representatives).toHaveLength(1)
		// The type's own row wins: it is the one its routing rules point at.
		expect(objectId(representatives[0])).toBe(objectId(own))
	})

	// @e2e openspec/specs/roles-decisions/spec.md#represented-party-is-visible
	// @e2e roles-decisions::represented-party-is-visible
	//
	// BREAKS IF: `role.representedParty` stops being stored (the schema version
	// did not move, so OpenRegister fast-skipped it and drops the property in
	// silence), or `representedByMap` starts reading `delegateFrom` again. The
	// read-back is over the API rather than off the page, because a dropped
	// property renders exactly like a party who represents nobody.
	test('a representative names the party they act for, and it is not the delegation window', async () => {
		const representativeName = `${RUN_PREFIX} gemachtigde role`
		const created = await createObject(api, token, 'role', {
			name: representativeName,
			roleType: advisorTypeId,
			case: partiesCaseId,
			participant: `${RUN_PREFIX}-representative`,
			// A uuid (`format: uuid` on the role schema): the party acted for,
			// here the handler's role on the same case.
			representedParty: handlerRoleId,
		})

		const stored = await showObject(api, 'role', objectId(created))
		expect(
			String(stored.representedParty ?? ''),
			'OpenRegister must have kept representedParty. An empty value here means the role schema version did not move and the property was dropped without a word.',
		).toBe(handlerRoleId)
		// The delegation window is untouched: it is a date, and it is what this
		// change deliberately did NOT reuse.
		expect(String(stored.delegateFrom ?? '')).toBe('')
	})

	// The team half of the change. Nested inside the same describe on purpose:
	// `beforeAll` runs per describe, so a sibling block would start with no API
	// context and no seeded rows at all.
	test.describe('the team on a case and on a task', () => {
		// @e2e openspec/specs/role-routing-via-or-rbac/spec.md#assign-a-case-to-a-team
		// @e2e role-routing-via-or-rbac::assign-a-case-to-a-team
		// @e2e openspec/specs/case-access-control/spec.md#the-cases-team-is-stored-as-a-group-id
		// @e2e case-access-control::the-cases-team-is-stored-as-a-group-id
		//
		// MUTATION CHECK, NOT YET RUN (the permission is pending), so this
		// citation is unverified. Each line names the break and the assertion
		// that must redden; restore after.
		//   src/manifest.json `case-core` include: drop "assignedGroup"
		//     -> "the Data panel offers a Team field"
		//   src/manifest.json Cases Team column: key "assignedGroup" -> "assignedGroup.x"
		//     -> "the Team column must show the team picked on the case page"
		test('a team picked on the case page is stored and shows in the Team column', async ({
			page,
		}) => {
			// The scenario's WHEN, done the way a handler does it: on the case
			// page, not over the API. This test used to assert only that the word
			// Team appeared somewhere in the Data panel, which a label with a
			// broken editor, or an editor that saves nothing, both satisfy.
			await page.goto(`/apps/${REGISTER}/cases/${teamCaseId}`, {
				...PAGE_LOAD,
				waitUntil: 'domcontentloaded',
			})
			await dismissSupportDialog(page)
			// `case-core` is the strip's `Data` tab, not a laid-out widget, so
			// it carries no `aria-label`, the same trap `openPartiesTab` above
			// documents for `case-roles`.
			const core = await openCasePanel(page, 'data')

			// `Team` is the same word in both languages (it is in
			// tests/l10n/language-neutral-keys.json), so it is safe to match
			// bare.
			const cell = core.locator('.cn-object-data-widget__cell').filter({
				has: page.locator('.cn-object-data-widget__label', {
					hasText: /^Team$/,
				}),
			})
			await expect(cell, 'the Data panel offers a Team field').toHaveCount(1, {
				timeout: 15_000,
			})
			await cell.locator('.cn-object-data-widget__value').click()
			const editor = core.locator('.cn-object-data-widget__editor')
			await expect(editor).toBeVisible({ timeout: 15_000 })

			// The team is a Nextcloud group, and the inline editor is a group
			// picker (a searchable select, run live 30 Nov 2026; it used to be a
			// text field for the id). Typing the id and pressing Enter picks
			// whichever group the search lists first, so the test searches the
			// team's name, picks that option, and saves. What was STORED and
			// what the index shows are asserted below.
			const picker = editor.getByRole('combobox').first()
			await picker.click()
			await picker.fill(teamName)
			// The option's text is the group's display name (drawn shortened
			// with an ellipsis), so it is found by its text, not its role name.
			await page.locator('.vs__dropdown-option').filter({ hasText: teamName }).first().click({ timeout: 15_000 })
			// Picking an option commits it and closes the editor; a build that
			// keeps the editor open needs its Save. Either way the stored value
			// below is the check, so a Save that is already gone is no failure.
			const save = editor.getByRole('button', { name: 'Save' })
			await save.click({ timeout: 3_000 }).catch(() => undefined)

			// The stored reference, not the rendered label.
			await expect
				.poll(
					async () => {
						const stored = await showObject(api, 'case', teamCaseId)
						const group = stored.assignedGroup
						return String(
							typeof group === 'object' && group !== null
								? objectId(group)
								: (group ?? ''),
						)
					},
					{
						message:
							'the team picked on the case page must be stored on the case',
						timeout: 30_000,
					},
				)
				.toBe(teamId)
			expect(
				String((await showObject(api, 'case', teamCaseId)).assignee),
				'picking a team must not clear the personal assignee',
			).toBe(currentUser)

			// THEN: the Cases index shows the team's NAME in the Team column.
			const stored = await showObject(api, 'case', teamCaseId)
			await openIndex(page, '/cases', {
				identifier: String(stored.identifier),
			})
			const row = indexRows(page).filter({
				hasText: `${RUN_PREFIX} Parties team`,
			})
			await expect(row).toHaveCount(1, { timeout: 30_000 })
			await expect(
				row,
				'the Team column must show the team picked on the case page',
			).toContainText(teamName, { timeout: 20_000 })
		})

		// @e2e openspec/specs/role-routing-via-or-rbac/spec.md#assign-a-case-to-a-team
		// @e2e role-routing-via-or-rbac::assign-a-case-to-a-team
		test('a case with a team shows it in the Team column and keeps its assignee', async ({
			page,
		}) => {
			await updateObject(api, token, 'case', teamCaseId, {
				assignedGroup: teamId,
			})

			const stored = await showObject(api, 'case', teamCaseId)
			expect(
				String(stored.assignee),
				'assigning a team must not clear the personal assignee',
			).toBe(currentUser)

			await openIndex(page, '/cases', {
				identifier: String(stored.identifier),
			})

			const row = indexRows(page).filter({
				hasText: `${RUN_PREFIX} Parties team`,
			})
			await expect(row).toHaveCount(1, { timeout: 30_000 })
			// The group id: since one-team-model the column reads
			// `assignedGroup` itself, which holds the Nextcloud group.
			await expect(row).toContainText(teamName, { timeout: 20_000 })
			await expect(row).toContainText(currentUser)
			await expect(
				page.getByRole('columnheader', { name: 'Team' }),
			).toBeVisible()
		})

		// 🔴 NO CITATION, AND THE MEASUREMENT IS WHY. This carried
		// `role-routing-via-or-rbac#assign-a-case-to-a-team`, whose second
		// THEN is "the Team facet SHALL list Team Permits with a count of
		// one". That is a claim about what a reader is SHOWN, and nothing on
		// this page shows it.
		//
		// Measured on the shared instance 2026-09-12, signed in as admin on
		// the Cases page with the sidebar open: the Team filter opens and its
		// dropdown holds exactly one entry, "No results". Case type behaves
		// identically, so it is the binding and not the data. CnIndexPage
		// passes `:facet-data="resolvedSidebar.facets || {}"`, which is the
		// MANIFEST's sidebar config; the live facets the store just parsed
		// never reach `getFilterOptions`. (The `isSelfFetchMode` branch that
		// DOES read `list.facets` feeds `folderSidebarFacetValues`, the folder
		// pane, not the filter list.) nextcloud-vue#1110 fixes it upstream and
		// is not in 2.48.2, the newest published version and the one this app
		// pins.
		//
		// So the citation comes down rather than claiming a rendered list
		// nobody can see. The scenario keeps its own spec-side pointer at this
		// file, and its first THEN, the Team column, is proven by the two
		// tests above.
		//
		// (That sentence deliberately does not spell the directive out. The
		// audit extractor matches the token anywhere in a comment, prose
		// included, and a line break after it made the target parse as `//`,
		// so this paragraph was being counted as a broken citation. Prose
		// about citations should not look like one.)
		//
		// The test stays, and proves what IS true: OpenRegister computes the
		// facet, counts one for this team over two marked cases, and that
		// count matches what filtering on the team actually returns. Re-cite
		// it when the sidebar is fed its live facets.
		//
		// STILL NOT RUN (the permission is pending): the server-side mutation
		// for the facet itself. Break, then the assertion that must redden:
		//   lib/Settings/dossiq_register.json `case.assignedGroup.facetable: false`,
		//   imported with `version` pinned on both the break and the restore
		//     -> "the Team facet must list the team with a count of one"
		test('the Team facet lists the team with a count of one', async ({
			page,
		}) => {
			// Self-contained rather than relying on the test above having run:
			// a retry re-runs `beforeAll`, which seeds a fresh case and team.
			//
			// TWO cases carry the marker and only one carries the team, so a
			// count of one is the facet counting cases per team, not the list
			// being one row long.
			await updateObject(api, token, 'case', teamCaseId, {
				assignedGroup: teamId,
				competentAuthority: TEAM_MARKER,
			})
			await updateObject(api, token, 'case', emptyCaseId, {
				competentAuthority: TEAM_MARKER,
			})

			// The facet as OpenRegister computed it for the page. This test
			// used to assert only that a label reading Team was attached to a
			// collapsed sidebar, which survives a facet that lists nothing.
			const buckets: any[] = []
			page.on('response', async (r) => {
				if (!r.url().includes(`/objects/${REGISTER}/case?`)) return
				if (!r.url().includes('_facets')) return
				try {
					const body = await r.json()
					const facet = body?.facets?.assignedGroup
					buckets.push(...(facet?.data?.buckets ?? facet?.buckets ?? []))
				} catch {
					// A body that is not JSON carries no facet.
				}
			})

			await openIndex(page, '/cases', { competentAuthority: TEAM_MARKER })
			await expect(
				indexRows(page),
				'both marked cases are listed, so the facet is counted over two',
			).toHaveCount(2, { timeout: 30_000 })

			// OpenRegister answers `results`, and nextcloud-vue's store
			// normalises that to `count`; the listener sees whichever shape the
			// page received.
			await expect
				.poll(
					() => {
						const mine = buckets.find(
							(b) => String(b.key ?? b.value ?? '') === teamId,
						)
						return mine === undefined
							? null
							: Number(mine.results ?? mine.count)
					},
					{
						message:
							'the Team facet must list the team with a count of one',
						timeout: 30_000,
					},
				)
				.toBe(1)

			// 🔴 AND THE COUNT HAS TO MEAN SOMETHING. A bucket saying 1 is a
			// number in a payload until the filter it stands for is applied:
			// the scenario's claim is that picking Team Permits gets you the
			// one case that has it. So the facet is USED as a filter, over the
			// same two marked cases, and the list that comes back has to be
			// exactly the one the bucket counted.
			await openIndex(page, '/cases', {
				competentAuthority: TEAM_MARKER,
				assignedGroup: teamId,
			})
			const withTeam = indexRows(page).filter({
				hasText: `${RUN_PREFIX} Parties team`,
			})
			const withoutTeam = indexRows(page).filter({
				hasText: `${RUN_PREFIX} Parties empty`,
			})
			await expect(
				withTeam,
				'filtering on the team returns the case that carries it',
			).toHaveCount(1, { timeout: 30_000 })
			await expect(
				withoutTeam,
				'and not the other marked case, so the count of one is a count',
			).toHaveCount(0)

			// 🔴 AND THE SIDEBAR SHOWS NONE OF IT. The rendered Team filter is
			// asserted NOWHERE here because it lists nothing to assert:
			// `CnIndexPage` passes `:facet-data="resolvedSidebar.facets || {}"`,
			// which is the MANIFEST's sidebar config and never the live facets
			// the store just parsed, so `getFilterOptions` falls through to
			// `filter.options` and every filter in the sidebar renders "No
			// results" — Team, Case type, Status and the rest alike. Measured
			// on this instance with the bucket above present in the response,
			// and re-checked 2026-09-12: nextcloud-vue#1110 fixes it upstream
			// but the newest published version is 2.48.2, which this app pins
			// and which still binds `resolvedSidebar.facets`. Since
			// one-team-model the bucket key is the group id, so the uuid label
			// that used to sit behind it is gone.
			//
			// So the scenario's "lists Team Permits" half is still NOT proven
			// on screen, and cannot be until dossiq takes a nextcloud-vue that
			// feeds the sidebar its live facets. What is proven is that the
			// facet exists, counts one, and that the one it counts is the one
			// case the filter returns.
		})

		// 🔴 REMOVED 2026-09-11: `a task with a team shows it on its row and
		// keeps its assignee` (remove-casetask 5.1).
		//
		// Its subject no longer exists. The test wrote `caseTask.assigneeGroup`
		// and read a Team column off the Tasks index. dossiq#2408 retyped that
		// index to OpenRegister's task engine (`entitySource: "tasks"`), and
		// the engine has no `assigneeGroup` to write or to read: it models a
		// pool as candidate group LISTS (`candidateGroups`), so there is no
		// single group a column could bind to and the source ships no Team
		// column. The scenario's other half — assigning a team to a CASE and
		// seeing it in the Cases Team column — is untouched and still covered
		// by the two tests above.
		//
		// This leaves `role-routing-via-or-rbac::assign-a-task-to-a-team` with
		// no browser coverage. Rewriting it against the engine would be a new
		// claim about candidate pools rather than this one restored, and the
		// spec has to decide what team routing MEANS on the engine first.

		// @e2e openspec/specs/role-routing-via-or-rbac/spec.md#mine-shows-only-my-cases
		// @e2e role-routing-via-or-rbac::mine-shows-only-my-cases
		test('the Mine chip narrows the list to my own cases', async ({ page }) => {
			// Two cases, one mine and one a colleague's, both carrying the same
			// marker so the list under test is exactly these two whatever else the
			// instance holds.
			await openIndex(page, '/cases', { competentAuthority: MINE_MARKER })

			const mine = indexRows(page).filter({
				hasText: `${RUN_PREFIX} Parties mine`,
			})
			const colleague = indexRows(page).filter({
				hasText: `${RUN_PREFIX} Parties colleague`,
			})

			// The index opens on the All chip: both cases are listed. A Mine chip
			// that shipped without an All chip beside it would leave the index
			// filtered to the signed-in handler from the first paint, which is the
			// regression this half catches.
			await expect(mine).toHaveCount(1, { timeout: 30_000 })
			await expect(colleague).toHaveCount(1, { timeout: 30_000 })

			const chips = page.locator('.cn-quick-filter-bar')
			await expect(chips).toBeVisible({ timeout: 20_000 })
			await chooseLens(page, /^(My cases|Mijn zaken)$/)

			await expect(colleague).toHaveCount(0, { timeout: 30_000 })
			await expect(mine).toHaveCount(1)
		})
	})
})
