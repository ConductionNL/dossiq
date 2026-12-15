/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contacts as a place you can go: the entry, the index, and the two pages.
 *
 * The entry is the point of the guard. ADR-097 leaves dossiq two spare
 * top-level slots and this change spends one, so what has to stay true is
 * that it spends exactly one: a second entry, or a `Contacts` id that
 * `menu-layout.json` later relocates into the gear, breaks the decision
 * without breaking anything a browser would notice. Everything else here is
 * the same class of silent failure the manifest specs guard: an icon outside
 * `src/icons.js` renders nothing rather than a fallback glyph, a widget whose
 * `@objectId` filter names a property no schema carries returns an empty list
 * that reads as "this person has no cases", and a header action prefilling a
 * field the form does not include drops the prefill without a word.
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
 * @spec openspec/specs/initiator-display/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandedManifest } from './helpers/expandedManifest.js'

const ROOT = path.resolve(__dirname, '../..')

const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readJson = (...parts) => JSON.parse(read(...parts))

const manifest = expandedManifest()
const menuLayout = readJson('src', 'menu-layout.json')
const iconsSource = read('src', 'icons.js')
const registrySource = read('src', 'registry.js')
const kccRegister = readJson('lib', 'Settings', 'register.d', '40-kcc-werkplek.json')
const mockRegister = readJson('lib', 'Settings', 'dossiq_mock_register.json')
const brpRegister = readJson('lib', 'Settings', 'register.d', '25-brp-kvk.json')

const page = (id) => manifest.pages.find((p) => p.id === id)
const menuEntry = manifest.menu.find((m) => m.id === 'Contacts')
const contacts = page('Contacts')
const contactDetail = page('ContactDetail')
const organisationDetail = page('OrganisationDetail')

/** A page's widget by id. */
const widget = (p, id) => p.config.widgets.find((w) => w.id === id)
/** A page's header action by id. */
const action = (p, id) => p.config.headerActions.find((a) => a.id === id)

describe('the Contacts menu entry', () => {
	it('is one top-level leaf, after My work', () => {
		expect(menuEntry).toBeDefined()
		expect(menuEntry.route).toBe('Contacts')
		expect(menuEntry.order).toBe(25)
		expect(menuEntry.section).toBeUndefined()
		expect(menuEntry.children).toBeUndefined()

		const workGroup = manifest.menu.find((m) => m.id === 'WorkGroup')
		expect(menuEntry.order).toBeGreaterThan(workGroup.order)
	})

	it('names an icon src/icons.js registers (gate-60)', () => {
		expect(menuEntry.icon).toBe('AccountMultipleOutline')
		expect(iconsSource).toContain(`\n\t${menuEntry.icon},`)
	})

	it('is left where the manifest put it', () => {
		expect(menuLayout.relocations.Contacts).toBeUndefined()
		expect(menuLayout.removals).not.toContain('Contacts')
		expect(menuLayout.settingsSection).not.toContain('Contacts')
		expect(menuLayout.integrationsSection).not.toContain('Contacts')
	})

	it('leaves the effective top level at Dashboard, My work and Contacts', () => {
		const relocated = new Set(Object.keys(menuLayout.relocations))
		const removed = new Set(menuLayout.removals)
		const lifted = new Set([
			...menuLayout.settingsSection,
			...menuLayout.integrationsSection,
		])

		const topLevel = manifest.menu
			.filter((m) => (m.section ?? 'main') === 'main')
			.filter(
				(m) =>
					!relocated.has(m.id) && !removed.has(m.id) && !lifted.has(m.id),
			)
			.map((m) => m.id)

		// FOUR, not the design's three. The design and the delta spec both say
		// the top level is Dashboard, My work and Contacts; the extra is
		// `SettingsGroup`, the gear group's own header, which carries no route
		// and is not a domain. `CaseObjectsMenu` (Objects) is relocated under
		// Cases, so it spends no top-level slot (Ruben, 6 November 2026).
		// Asserting the design's three would have been a test that fails on a
		// correct tree, so the measurement is what is written down.
		expect(topLevel).toEqual([
			'Dashboard',
			'WorkGroup',
			'Contacts',
			'SettingsGroup',
		])
		// ADR-097 allows six. This change spends the fifth, so the NEXT domain
		// is the last one that fits — which is exactly why the number is
		// asserted here rather than counted off a diff.
		expect(topLevel.length).toBeLessThanOrEqual(6)
	})

	it('is the only entry routing at the Contacts page', () => {
		const routing = manifest.menu.filter((m) => m.route === 'Contacts')
		expect(routing).toHaveLength(1)
	})

	it('adds no other menu entry', () => {
		for (const id of ['ContactDetail', 'OrganisationDetail']) {
			expect(manifest.menu.some((m) => m.route === id)).toBe(false)
		}
	})
})

describe('the Contacts index', () => {
	it('lists people from the register set dossiq already carries', () => {
		expect(contacts.type).toBe('index')
		expect(contacts.route).toBe('/contacts')
		expect(contacts.config.register).toBe('dossiq')
		expect(contacts.config.schema).toBe('brpPerson')
		expect(contacts.component).toBeUndefined()
	})

	it('shows the columns you would search on', () => {
		const keys = contacts.config.columns.map((c) => c.key)
		expect(keys).toContain('displayName')
		expect(keys).toContain('citizenServiceNumber')
	})

	it('reads only properties brpPerson actually has', () => {
		const props = brpRegister.components.schemas.brpPerson.properties
		for (const column of contacts.config.columns) {
			const root = column.key.split('.')[0]
			expect(Object.keys(props)).toContain(root)
		}
	})

	it('opens a row on the contact page', () => {
		const view = contacts.config.actions.find((a) => a.id === 'view')
		expect(view.route).toBe('ContactDetail')
		expect(contacts.config.showViewAction).toBe(false)
	})

	it('ships NO folder sidebar, and says why in the manifest', () => {
		// The design asked for one. CnFolderTree renders every entry of
		// `folders[]` — there is no `hidden` — so the Organisations folder
		// would appear and filter this page's brpPerson rows to nothing; and
		// `filterField: "@self.schema"` is not a filter OpenRegister answers,
		// so even the People folder would have emptied the list on its first
		// click. Shipping neither is the honest state, and the note carries
		// the block to restore when the seam lands.
		expect(contacts.config.folderSidebar).toBeUndefined()
		expect(contacts.config._folderSidebarNote).toContain('kvkCompany')
		expect(contacts.config._folderSidebarNote).toContain('@self.schema')
	})
})

describe.each([
	['ContactDetail', () => contactDetail, 'brpPerson', '/contacts/:id'],
	[
		'OrganisationDetail',
		() => organisationDetail,
		'kvkCompany',
		'/organisations/:id',
	],
])('%s', (id, get, schema, route) => {
	it('is a detail page over its own schema, not a custom page', () => {
		const p = get()
		expect(p.type).toBe('detail')
		expect(p.route).toBe(route)
		expect(p.config.schema).toBe(schema)
		expect(p.component).toBeUndefined()
	})

	it('carries the card, the cases, the moments and the documents', () => {
		const p = get()
		expect(
			p.config.widgets
				.map((w) => w.id)
				.filter(
					(id) =>
						![
							'org-key-facts',
							'org-establishments',
							'org-officers',
							'org-beneficial-owners',
							'org-related',
						].includes(id),
				),
		).toEqual([
			'contact-card',
			// The Overview stack of the relation-page shape (DqContact): the
			// open cases and the latest contact moments under the card.
			'contact-open-cases',
			// The latest letters and files (board DqContact Documenten).
			...(id === 'ContactDetail' ? ['contact-latest-documents'] : []),
			'contact-latest-moments',
			// Notes on the contact with the note templates (board DqContact Notities).
			...(id === 'ContactDetail' ? ['contact-notes'] : []),
			// The party's open pipelinq tickets (DqContact/DqOrganisation Tickets card).
			'contact-open-tickets',
			'contact-cases',
			'contact-moments',
			// The third question this page is for (#2993): what did we send
			// them, and what did they send us. It reads last because the other
			// three answer who they are and what is running, and a document is
			// only meaningful against those.
			'contact-documents',
			// The tab strip the board draws (DqContact): the four above are
			// its panels.
			'contact-panels',
			// History, last as on pipelinq's relation pages: the last tab,
			// with a last-changed card closing the side column.
			'contact-history',
			// An organisation's contact persons (DqOrganisation Hoofdcontact, "Alle 2 contactpersonen").
			...(id === 'OrganisationDetail' ? ['org-contact-persons'] : []),
		])
		// A facts card in two columns, as the board draws it; facts are read only.
		expect(widget(p, 'contact-card').type).toBe('facts')
		expect(widget(p, 'contact-card').content.columns).toBe(2)
	})

	it('filters both lists on this object, not on a field that does not exist', () => {
		const p = get()
		expect(widget(p, 'contact-cases').content.filter).toEqual({
			requester: '@objectId',
		})
		expect(widget(p, 'contact-moments').content.filter).toEqual({
			contact: '@objectId',
		})
	})

	it('opens a case row on the case page and offers a way to all of them', () => {
		const cases = widget(get(), 'contact-cases').content
		expect(cases.rowRoute).toBe('CaseDetail')
		expect(cases.viewAllRoute).toBe('Cases')
		expect(cases.viewAllQuery).toEqual({ requester: '@objectId' })
		expect(cases.emptyText).toBeTruthy()
	})

	it('shows the newest contact moment first', () => {
		expect(widget(get(), 'contact-moments').content.sort).toEqual({
			field: 'startTime',
			dir: 'desc',
		})
	})

	it('fills the grid with one tab strip: an Overview stack, then the three lists', () => {
		const p = get()
		expect(p.config.layout.map((l) => l.widgetId)).toEqual(['contact-panels'])
		for (const item of p.config.layout) {
			expect(item.gridX + item.gridWidth).toBeLessThanOrEqual(12)
			expect(item.gridWidth).toBe(12)
		}
		const strip = widget(p, 'contact-panels')
		expect(strip.type).toBe('tabs')
		expect(
			strip.content.tabs[0].widgetIds.filter((id) => !id.startsWith('org-')),
		).toEqual([
			'contact-card',
			'contact-open-cases',
			'contact-open-tickets',
			...(id === 'ContactDetail' ? ['contact-latest-documents'] : []),
			'contact-latest-moments',
			...(id === 'ContactDetail' ? ['contact-notes'] : []),
		])
		expect(strip.content.tabs.map((tab) => tab.widgetId)).toEqual([
			undefined,
			'contact-cases',
			'contact-moments',
			...(id === 'OrganisationDetail' ? ['org-contact-persons'] : []),
			'contact-documents',
			// The register tabs are not on the board: after Files, so a narrow
			// strip moves them under More before a board tab.
			...(id === 'OrganisationDetail'
				? ['org-establishments', 'org-officers', 'org-beneficial-owners']
				: []),
			'contact-history',
		])
		expect(p.config.sideColumn[p.config.sideColumn.length - 1].id).toBe(
			'side-history',
		)
	})

	it('names the page the way the board does: breadcrumb, two quick acts, no follow', () => {
		const c = get().config
		expect(c.follow).toBe(false)
		expect(c.quickActions).toEqual(['log-contact', 'new-case-for-contact'])
		expect(c.breadcrumb.route).toMatch(/^(Contacts|Organisations)$/)
		expect(c.sideColumn.length).toBeGreaterThan(0)
	})

	it('carries the audit sidebar, which is the timeline', () => {
		expect(get().config.sidebar.tabs[0].widgets[0].type).toBe('audit')
	})

	it('files a case with the contact already chosen', () => {
		const p = get()
		const a = action(p, 'new-case-for-contact')
		expect(a.type).toBe('open-form')
		expect(a.schema).toBe('case')
		expect(a.props).toEqual({ requester: '@objectId' })
		// A prefill of a field the form does not ask for is dropped silently.
		expect(a.includeFields).toContain('requester')
		expect(a.fieldOverrides.requester.widget).toBe('party')
	})

	it('logs a contact moment against this contact', () => {
		const p = get()
		const a = action(p, 'log-contact')
		expect(a.type).toBe('open-form')
		expect(a.schema).toBe('contactmoment')
		expect(a.props).toEqual({ contact: '@objectId' })
		expect(a.includeFields).toEqual([
			'notificationChannel',
			'direction',
			'startTime',
			'nature',
			'summary',
			'relatedCases',
		])
	})

	it('names icons src/icons.js registers (gate-60)', () => {
		const p = get()
		for (const icon of [
			...p.config.headerActions.map((a) => a.icon),
			...p.config.widgets.map((w) => w.icon),
		]) {
			expect(iconsSource).toContain(`\n\t${icon},`)
		}
	})
})

describe('the contact on a contact moment', () => {
	it('is a uuid with the requester semantic type, in both register files', () => {
		for (const register of [kccRegister, mockRegister]) {
			const schema = register.components.schemas.contactmoment
			const contact = schema.properties.contact
			expect(contact.type).toBe('string')
			expect(contact.format).toBe('uuid')
			expect(contact.referenceSemanticType).toBe(
				'https://openregister.app/ns#Requester',
			)
			expect(contact.facetable).toBe(true)
			// Optional: a moment logged before this change has no contact, and
			// making it required would make every one of them invalid.
			expect(schema.required || []).not.toContain('contact')
		}
	})

	it('bumps the version past what development holds, in both files', () => {
		// OpenRegister FAST-SKIPS a schema whose version did not move, so the
		// property would be inert on every existing install. Development is at
		// 1.2.0 here, not the design's 1.1.0, so the bump was to 1.3.0.
		//
		// 1.3.0 -> 1.5.0: `timeline-entries-default-internal` (#2907) added
		// `visibleToApplicant` and `citizen-lookup-is-guarded-and-recorded`
		// (#2931) the sensitive-field read rules. The two files are asserted
		// TOGETHER and against one value on purpose: #2907 bumped the live
		// register and left the mock behind, and a mock one version short
		// looks exactly like a mock that is up to date. 1.6.0 added the paper
		// letter (`brief`) as a channel (contact-channel-letter). 1.7.0 added
		// subject, note and attachmentCount (contact-message-subject-note);
		// 1.8.0 the full message (contact-message-text); 1.9.0 the automatic
		// marker (contact-log-skips-automatic).
		for (const register of [kccRegister, mockRegister]) {
			expect(register.components.schemas.contactmoment.version).toBe('1.9.0')
		}
	})

	it('leaves geidentificeerdeBurgerId alone for the KCC bridge', () => {
		expect(
			kccRegister.components.schemas.contactmoment.properties
				.geidentificeerdeBurgerId,
		).toBeDefined()
	})

	it('is asked through the same party picker as case.requester, or not asked at all', () => {
		// Both fields resolve ns#Requester, so a form that asks the contact
		// must declare the `party` widget the requester forms declare, or it
		// renders the field as a bare uuid box. The Log contact forms do not
		// ask it: they preset it to the contact the page is about.
		const forms = []
		;(function walk(node) {
			if (node && typeof node === 'object') {
				if (
					node.schema === 'contactmoment'
					&& Array.isArray(node.includeFields)
				) {
					forms.push(node)
				}
				Object.values(node).forEach(walk)
			}
		})(manifest)
		expect(forms.length).toBeGreaterThan(0)
		for (const form of forms) {
			if (form.includeFields.includes('contact')) {
				expect(form.fieldOverrides?.contact?.widget).toBe('party')
			}
		}
		for (const p of [contactDetail, organisationDetail]) {
			expect(action(p, 'log-contact').props.contact).toBe('@objectId')
		}
		expect(registrySource).not.toContain('InitiatorPicker: {')
	})
})
