/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-HINGE-01, REQ-HINGE-04 and REQ-HINGE-05: the Objects tab shows the
 * linked object's own title, the object's page names the cases it carries,
 * and a case location inherits the object's geometry with its provenance.
 *
 * WHY THIS IS AN E2E AND NOT ONLY A UNIT SUITE. Everything this change ships
 * is a DECLARATION, and a declaration is only true if OpenRegister reads it.
 * `caseObjectHinge.spec.js` asserts that the lens, the list surface, the name
 * field and the geometry declaration are well formed and name properties that
 * exist. It cannot assert that any of them was honoured, and OpenRegister's
 * HingeAnnotationValidator reports a malformed one as a log WARNING and then
 * carries on, so the failure mode this suite exists for is an empty column and
 * a green pipeline.
 *
 * Three things only a live instance can answer:
 *
 *  - A lens holds the path, not the value, so the proof is that renaming the
 *    object in its own register changes what the case shows while nothing on
 *    the case is written.
 *  - `objectNameField` is applied at SAVE time, so the proof that the reverse
 *    view lists cases by name is a read of `/referenced-by` after a save.
 *  - Inherited geometry comes from the referenced record's own `@self.geo` in
 *    one hop, so the proof is a feature carrying `_source: inherited` and
 *    `_through`, which no stub can produce.
 *
 * WHAT THIS SUITE DOES NOT DO. It seeds its own object, its own case and its
 * own link under RUN_PREFIX and touches nothing else. A case object is a link
 * row on somebody's real case if it is selected by anything broader, so
 * nothing here is ever selected by a filter broader than the run prefix.
 *
 * NOT RUN IN THIS LANE. There is no Playwright host here; this suite is
 * written and tagged against the scenarios and runs in the nightly.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { openCaseTab } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

/** OpenRegister's object API, which owns every endpoint under test. */
const OR = '/index.php/apps/openregister/api'

/**
 * The schema the linked object is seeded in. The lenses on caseObject read
 * `name` and `status` through `objectUrl`, so any OpenRegister object that
 * carries both is a valid target. The suite used to seed into a schema named
 * `object`, which the dossiq register does not declare (404 'Schema not
 * found: object'); `inspectionChecklistForm` is a dossiq schema with a `name`, a
 * `status` and only `name` + `caseType` required, so the hinge is exercised
 * on a real register object without inventing a schema.
 */
const TARGET_SCHEMA = 'inspectionChecklistForm'

/** The seeded case, the seeded object and the link between them. */
let caseId = ''
let objectUuid = ''
let linkId = ''

/** The CSRF request-token for every write in this suite. */
let token = ''

/**
 * The linked object's absolute url. `objectUrl` is declared `format: uri`,
 * so a path alone is refused 400; OpenRegister's lens reads the uuid off the
 * url's last segment.
 *
 * @return The url of the seeded target object.
 */
function targetUrl(): string {
	return `${BASE_URL}${OR}/objects/${REGISTER}/${TARGET_SCHEMA}/${objectUuid}`
}

/**
 * Open the Referenced by tab of the object page that is loaded. OpenRegister
 * greets a fresh instance with its setup wizard and, a moment later, its
 * support dialog; either one's mask swallows the click on the tab, and
 * neither is what these tests are about, so whichever is open is closed and
 * the click is tried again until it lands.
 *
 * @param page The page showing an OpenRegister object.
 */
async function openReferencedBy(page: Page): Promise<void> {
	await expect(async () => {
		for (const id of ['cn-wizard-dialog', 'cn-support-dialog']) {
			const modal = page.locator(`[data-testid-modal="${id}"]`)
			if (await modal.isVisible().catch(() => false)) {
				await page.keyboard.press('Escape')
				await modal
					.waitFor({ state: 'hidden', timeout: 3000 })
					.catch(() => {})
			}
		}
		await page
			.getByRole('tab', { name: /^Referenced by/ })
			.click({ timeout: 3000 })
	}).toPass({ timeout: 60_000 })
}

test.describe('Objects as the hinge between cases', () => {
	test.beforeAll(async ({ request }) => {
		token = await getRequestToken(request)

		// The thing the case is about: an object with a title, a status and a
		// point, in the mock register rather than in dossiq's own.
		// `createObject` already addresses the `dossiq` register, so the
		// register is not an argument. Passing it shifted every later one:
		// the schema became "dossiq", the payload became the schema, and the
		// real payload was dropped.
		const caseType = await ensureCaseType(request, token)
		const target = await createObject(request, token, TARGET_SCHEMA, {
			name: `${RUN_PREFIX} Pand Kerkstraat 1`,
			caseType: caseType.id,
			status: 'draft',
			'@self': {
				geo: {
					type: 'FeatureCollection',
					features: [
						{
							type: 'Feature',
							geometry: { type: 'Point', coordinates: [4.9, 52.37] },
							properties: { _purpose: 'address' },
						},
					],
				},
			},
		})
		objectUuid = objectId(target)

		caseId = objectId(
			await seedCase(request, token, {
				title: `${RUN_PREFIX} Handhaving Kerkstraat`,
				caseType: caseType.id,
			}),
		)

		const link = await createObject(request, token, 'caseObject', {
			case: caseId,
			objectType: 'pand',
			objectIdentification: '0363010000000001',
			objectUrl: targetUrl(),
		})
		linkId = objectId(link)
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, token)
	})

	// @e2e case-management::the-object-is-renamed-in-its-own-register
	test('shows the linked object title on the case, and follows a rename', async ({
		request,
		page,
	}) => {
		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		await openCaseTab(page, /^Related$/)
		await expect(page.getByText(`${RUN_PREFIX} Pand Kerkstraat 1`)).toBeVisible()

		// A lens holds the path. Renaming the object in its own register moves
		// what the case shows, and writes nothing on the case.
		const before = await showObject(request, 'caseObject', linkId)
		// A RENAME IS AN UPDATE. This was a `createObject` with a register in
		// front and an object id behind, which `createObject` accepts neither
		// of: it would have created a SECOND object rather than renaming the
		// one the case points at, and the assertion below would then compare
		// the case against a record nothing links to.
		await updateObject(request, token, TARGET_SCHEMA, objectUuid, {
			name: `${RUN_PREFIX} Pand Kerkstraat 1a`,
			status: 'draft',
		})

		await page.reload(PAGE_LOAD)
		await openCaseTab(page, /^Related$/)
		await expect(
			page.getByText(`${RUN_PREFIX} Pand Kerkstraat 1a`),
		).toBeVisible()

		const after = await showObject(request, 'caseObject', linkId)
		expect(after['@self'].updated).toBe(before['@self'].updated)
	})

	// @e2e case-management::a-lens-is-refused-on-write
	test('refuses a write that names a lens property', async ({ request }) => {
		const read = await showObject(request, 'caseObject', linkId)
		const response = await request.put(
			`${OR}/objects/dossiq/caseObject/${linkId}`,
			{
				headers: { requesttoken: token },
				data: read,
			},
		)

		expect(response.status()).toBe(400)
		expect(await response.text()).toContain('objectTitle')
	})

	test('names the case in the reverse view on the object, from the first save', async ({
		request,
	}) => {
		// The link row was created in beforeAll and has not been edited since, so
		// this also answers the ordering question: the name is written by the save
		// that creates the record, not by a later one. A calculated mirror of the
		// case title would be empty here, because metadata is hydrated before the
		// event that materialises a calculation.
		const response = await request.get(
			`${OR}/objects/${REGISTER}/${TARGET_SCHEMA}/${objectUuid}/referenced-by`,
		)
		expect(response.ok()).toBe(true)

		const body = await response.json()
		const group = body.groups.find((entry) => entry.schema.slug === 'caseObject')
		expect(group).toBeTruthy()
		expect(group.results.map((row) => row.title)).toContain(
			`${RUN_PREFIX} Handhaving Kerkstraat`,
		)
	})

	test('answers the declared list surface for case objects', async ({
		request,
	}) => {
		const response = await request.get(
			`${OR}/schemas/caseObject/list-presentation`,
		)
		expect(response.ok()).toBe(true)

		const body = await response.json()
		expect(body.declared).toBe(true)
		expect(body.columns.map((column) => column.property)).toEqual([
			'objectType',
			'objectIdentification',
			'description',
		])
	})

	// @e2e case-management::a-case-about-an-address-shows-the-address-point
	test('inherits the object geometry onto the case location, marked inherited', async ({
		request,
	}) => {
		const location = await createObject(request, token, 'case-location', {
			case: caseId,
			label: `${RUN_PREFIX} Inspectielocatie`,
			source: 'free',
			linkedObject: targetUrl(),
		})

		const response = await request.get(
			`${OR}/objects/dossiq/case-location/${objectId(location)}/geo-features`,
		)
		expect(response.ok()).toBe(true)

		const body = await response.json()
		const inherited = body.features.find(
			(feature) => feature.properties._source === 'inherited',
		)
		expect(inherited).toBeTruthy()
		expect(inherited.properties._through).toBe('linkedObject')
		expect(inherited.properties._fromObject).toBe(objectUuid)
		expect(inherited.properties._relationLabel).toBe('Linked object')
	})

	/**
	 * The reverse view as a handler reads it: OpenRegister's own object page,
	 * its Referenced by tab. Two more cases are linked to the seeded building,
	 * so with the beforeAll link it carries three, and each row must read the
	 * title of its case (the caseObject name written by its first save).
	 */
	/**
	 * The reverse view as a handler reads it, for a link that was created and
	 * never edited: its own object, its own case and one caseObject row, all
	 * seeded here so no other test can have touched them. The row must carry
	 * the case's title already, which only a name written by the creating save
	 * can give (a later save, or a calculation hydrated after the read, would
	 * leave it untitled or named by the object identification).
	 */
	// @e2e case-management::the-first-save-names-the-record
	test('a link never edited since its creation already reads its case title on the object', async ({
		request,
		page,
	}) => {
		const caseType = await ensureCaseType(request, token)
		const object = objectId(
			await createObject(request, token, TARGET_SCHEMA, {
				name: `${RUN_PREFIX} Pand Molenweg 8`,
				caseType: caseType.id,
				status: 'draft',
			}),
		)
		const title = `${RUN_PREFIX} Sloopmelding Molenweg`
		const freshCase = objectId(
			await seedCase(request, token, { title, caseType: caseType.id }),
		)
		const link = await createObject(request, token, 'caseObject', {
			case: freshCase,
			objectType: 'pand',
			objectIdentification: '0363010000000008',
			objectUrl: `${BASE_URL}${OR}/objects/${REGISTER}/${TARGET_SCHEMA}/${object}`,
		})
		// Never edited: nothing below writes the link again before it is read.
		expect(objectId(link)).toBeTruthy()

		await page.goto(
			`/index.php/apps/openregister/objects/${REGISTER}/${TARGET_SCHEMA}/${object}`,
			PAGE_LOAD,
		)
		await openReferencedBy(page)
		const group = page
			.locator('.referenced-by-tab .referenced-by-tab__group')
			.filter({
				has: page.locator('.referenced-by-tab__heading', {
					hasText: /case object/i,
				}),
			})
		await expect(
			group.locator('.referenced-by-tab__count'),
			'one record points at the object',
		).toHaveText('1', PAGE_LOAD)
		await expect(
			group.getByText(title, { exact: true }),
			'the never-edited record carries its case title',
		).toBeVisible()
		// Not the fallbacks: the identification or the object type would mean
		// the title was not there at the first save.
		await expect(
			group.getByText('0363010000000008', { exact: true }),
		).toHaveCount(0)
	})

	// @e2e case-management::a-building-with-three-cases-on-it
	test("the building's Referenced by tab lists its three cases by title", async ({
		request,
		page,
	}) => {
		const caseType = await ensureCaseType(request, token)
		const titles = [`${RUN_PREFIX} Handhaving Kerkstraat`]
		for (const suffix of ['Bouwvergunning Kerkstraat', 'Melding Kerkstraat']) {
			const title = `${RUN_PREFIX} ${suffix}`
			const other = objectId(
				await seedCase(request, token, { title, caseType: caseType.id }),
			)
			await createObject(request, token, 'caseObject', {
				case: other,
				objectType: 'pand',
				objectIdentification: '0363010000000001',
				objectUrl: targetUrl(),
			})
			titles.push(title)
		}

		await page.goto(
			`/index.php/apps/openregister/objects/${REGISTER}/${TARGET_SCHEMA}/${objectUuid}`,
			PAGE_LOAD,
		)
		await openReferencedBy(page)
		const tab = page.locator('.referenced-by-tab')
		const group = tab.locator('.referenced-by-tab__group').filter({
			has: page.locator('.referenced-by-tab__heading', {
				hasText: /case object/i,
			}),
		})
		await expect(
			group.locator('.referenced-by-tab__count'),
			'three records point at the building',
		).toHaveText('3', PAGE_LOAD)
		for (const title of titles) {
			await expect(
				group.getByText(title, { exact: true }),
				`a row carries the case title ${title}`,
			).toBeVisible()
		}
	})
})
