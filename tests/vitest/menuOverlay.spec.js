/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The instance's overlay on the structure profile (app config `menu_overlay`).
 *
 * Built with the library's REAL `buildManifest`, like structureProfile.spec.js,
 * because the overlay leans on its "first definition of a key wins" rule.
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import {
	buildProfiledManifest,
	OVERLAY_SETTING,
	withProfileOverlay,
} from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
const simpleFile = readJson('src', 'menu-layout.simple.json')

function build(file) {
	return buildProfiledManifest(
		buildManifest,
		readJson('src', 'manifest.json'),
		fragments,
		file,
	)
}
function main(menu) {
	return menu
		.filter((entry) => (entry.section || 'main') === 'main')
		.sort((a, b) => (a.order ?? 0) - (b.order ?? 0))
		.map((entry) => entry.id)
}
const byId = (menu, id) => menu.find((entry) => entry.id === id)

/** A register-office story: one caption renamed, definitions in the main list. */
const OVERLAY = {
	menu: [
		{ id: 'CasesCaption', label: 'Register' },
		{ id: 'CaseTypesMenu', section: 'main', order: 29 },
		{ id: 'OrganisationsMenu', label: 'Companies', order: 81 },
		{ id: 'Contacts', label: 'People', order: 83 },
	],
	removals: ['CaseObjectsMenu'],
	pages: [{ id: 'CaseTypes', title: 'Register case types' }],
}

describe('withProfileOverlay', () => {
	it('spells the setting as the PHP half does', () => {
		expect(OVERLAY_SETTING).toBe('menu_overlay')
	})

	it('leaves the profile as it is without an overlay or with a malformed one', () => {
		for (const overlay of [null, undefined, '', 'menu', [], 42]) {
			expect(withProfileOverlay(simpleFile, overlay)).toBe(simpleFile)
		}
		expect(build(withProfileOverlay(simpleFile, {})).menu).toEqual(
			build(simpleFile).menu,
		)
	})

	it('renames, moves, brings in and removes entries the way the overlay says', () => {
		const menu = build(withProfileOverlay(simpleFile, OVERLAY)).menu
		expect(byId(menu, 'CasesCaption').label).toBe('Register')
		expect(byId(menu, 'OrganisationsMenu').label).toBe('Companies')
		expect(byId(menu, 'Contacts').label).toBe('People')
		expect(byId(menu, 'CaseObjectsMenu')).toBeUndefined()

		const ids = main(menu)
		const caption = ids.indexOf('CasesCaption')
		const relations = ids.indexOf('RelationsCaption')
		const caseTypes = ids.indexOf('CaseTypesMenu')
		expect(caseTypes).toBeGreaterThan(caption)
		expect(caseTypes).toBeLessThan(relations)
		expect(ids.indexOf('OrganisationsMenu')).toBeLessThan(
			ids.indexOf('Contacts'),
		)
	})

	it('keeps what the overlay does not name', () => {
		const menu = build(withProfileOverlay(simpleFile, OVERLAY)).menu
		const plain = build(simpleFile).menu
		expect(byId(menu, 'CaseTypesMenu').route).toBe(
			byId(plain, 'CaseTypesMenu').route,
		)
		expect(byId(menu, 'Cases')).toEqual(byId(plain, 'Cases'))
	})

	it("applies its page overlays after the profile's", () => {
		const file = withProfileOverlay(simpleFile, OVERLAY)
		expect(file.pages.slice(0, simpleFile.pages.length)).toEqual(
			simpleFile.pages,
		)
		const page = build(file).pages.find((p) => p.id === 'CaseTypes')
		expect(page.title).toBe('Register case types')
	})

	it('brings back an entry the profile removed when the overlay lists it', () => {
		const removed = simpleFile.removals[0]
		const file = withProfileOverlay(simpleFile, { menu: [{ id: removed }] })
		expect(file.removals).not.toContain(removed)
		expect(simpleFile.removals).toContain(removed)
	})

	it('keeps an integrations section id the overlay brings back as a menu entry', () => {
		const file = withProfileOverlay({ integrationsSection: ['calendar'] }, { menu: [{ id: 'calendar' }] })
		expect(file.integrationsSection).toEqual(['calendar'])
	})

	it('merges nav and relocations key by key', () => {
		const file = withProfileOverlay(simpleFile, {
			nav: { primaryAction: { label: 'New' } },
		})
		expect(file.nav.brand).toEqual(simpleFile.nav.brand)
		expect(file.nav.primaryAction).toEqual({ label: 'New' })
	})
})

describe("the kvk example set's overlay", () => {
	const set = readJson('lib', 'Settings', 'example-sets', 'kvk.json')
	const entry = (set.appConfig || []).find((item) => item.key === OVERLAY_SETTING)

	it('is a JSON object the PHP half keeps whole', () => {
		expect(typeof entry?.value).toBe('string')
		const overlay = JSON.parse(entry.value)
		expect(
			Object.keys(overlay).every((key) =>
				[
					'menu',
					'removals',
					'settingsSection',
					'integrationsSection',
					'pages',
					'relocations',
					'nav',
				].includes(key),
			),
		).toBe(true)
	})

	it('draws the main navigation of the boards: three groups, case types under the register caption', () => {
		const menu = build(
			withProfileOverlay(simpleFile, JSON.parse(entry.value)),
		).menu
		const ids = main(menu).filter((id) => !['Documentation'].includes(id))
		expect(ids).toEqual([
			'Dashboard',
			'WorkGroup',
			'Queue',
			'CasesCaption',
			'Cases',
			'WorkflowBoard',
			'Tasks',
			'CaseTypesMenu',
			'RelationsCaption',
			'OrganisationsMenu',
			'Contacts',
		])
		expect(byId(menu, 'CasesCaption').label).toBe('Handelsregister')
		expect(byId(menu, 'CasesCaption').type).toBe('caption')
		expect(byId(menu, 'OrganisationsMenu').label).toBe('Ondernemingen')
		expect(byId(menu, 'Contacts').label).toBe('Personen')
	})

	it("opens Werkvoorraad on the team view of the cases list, counting the team's open cases", () => {
		const menu = build(
			withProfileOverlay(simpleFile, JSON.parse(entry.value)),
		).menu
		const queue = byId(menu, 'Queue')
		expect(queue.label).toBe('Werkvoorraad')
		expect(queue.route).toBe('Cases')
		expect(queue.query).toEqual({ savedView: 'default:werkvoorraad' })
		expect(queue.count.filter).toMatchObject({
			assignedGroup: '@myTeam',
			isFinalStatus: false,
		})
		expect(queue.count.filter.assignee).toBeUndefined()
	})

	it("adds the werkvoorraad view to the cases list with the board's columns and tabs", () => {
		const pages = build(
			withProfileOverlay(simpleFile, JSON.parse(entry.value)),
		).pages
		const cases = pages.find((page) => page.id === 'Cases')
		const views = cases.config.defaultSavedViews
		const view = views.find((item) => item.slug === 'werkvoorraad')
		expect(view.filters).toEqual({ assignedGroup: '@myTeam' })
		expect(view.overrides.title).toBe('Werkvoorraad Handelsregister')
		expect(view.overrides.columns.map((col) => col.label)).toEqual([
			'Zaak',
			'Onderneming',
			'KVK-nummer',
			'Stap',
			'Status',
			'Termijn',
			'Behandelaar',
		])
		const answers = view.overrides.columns.filter(
			(col) => col.formatter === 'caseAnswer',
		)
		expect(answers.map((col) => col.formatterOptions.name)).toEqual([
			'handelsnaam',
			'kvkNummer',
		])
		expect(view.overrides.columns.find((col) => col.key === 'step').hidden).toBe(
			false,
		)
		// The handler reads as the person, as on the cases list, not as an account id.
		expect(
			view.overrides.columns.find((col) => col.key === 'assignee'),
		).toMatchObject({ widget: 'avatar', widgetProps: { user: true } })
		expect(view.overrides.quickFilters.map((tab) => tab.label)).toEqual([
			'Open (state)',
			'Termijn deze week',
			'Wacht op ondernemer',
			'Afgesloten',
		])
		// 'Open' alone is the verb (nl 'Openen'); the state key reads 'Open' in both.
		expect(
			readJson('l10n', 'source', 'nl.json').translations['Open (state)'],
		).toBe('Open')
		expect(
			readJson('l10n', 'source', 'en.json').translations['Open (state)'],
		).toBe('Open')
		// The shipped views stay; the overlay only adds one.
		expect(views.some((item) => item.slug === 'team-queue')).toBe(true)
	})

	it('names the companies Ondernemingen and draws the company header of board DqCompany', () => {
		const pages = build(
			withProfileOverlay(simpleFile, JSON.parse(entry.value)),
		).pages
		const list = pages.find((page) => page.id === 'Organisations')
		expect(list.title).toBe('Ondernemingen')
		// The register is national: no municipality place filter.
		expect(list.config.defaultFilters).toBeUndefined()
		const detail = pages.find((page) => page.id === 'OrganisationDetail')
		expect(detail.config.breadcrumb).toEqual({
			label: 'Ondernemingen',
			route: 'Organisations',
		})
		expect(detail.config.statusPill).toEqual({
			field: 'legalStatus',
			variant: 'success',
		})
		// The KVK number moves off the pills row into the facts under the name.
		expect(detail.config.headerFields).toEqual([])
		expect(
			detail.config.headerFacts.map((fact) => [fact.label, fact.text]),
		).toEqual([
			['KVK-nummer', '{kvkNumber}'],
			['Hoofdvestiging', '{establishments.0.identifier}'],
			[
				'Bezoekadres',
				'{address.streetName} {address.houseNumber}, {address.postcode|postcode} {address.place}',
			],
		])
		expect(detail.config.headerFacts[1].when).toEqual({
			field: 'establishments.0.main',
			value: true,
		})
		expect(detail.config.headerMeta).toBe(
			'ingeschreven {registeredOn|longdate:year}',
		)
		// A continued company names its predecessor, as DqCompany's 'voortzetting van ...'.
		expect(detail.config.headerMetaWhen).toEqual([
			{
				when: {
					field: 'relatedOrganisations.0.relation',
					value: 'voorganger',
				},
				text: 'ingeschreven {registeredOn|longdate:year} · voortzetting van {relatedOrganisations.0.name}',
			},
		])
		expect(detail.config.headerMetaCounts).toBeUndefined()
		// The register cards of the template stay.
		expect(detail.config.widgets.length).toBe(
			build(simpleFile).pages.find((page) => page.id === 'OrganisationDetail')
				.config.widgets.length,
		)
	})

	it("draws a kvk company header with the board's three actions and no Meer (kvk/DqCompany)", () => {
		const pages = build(
			withProfileOverlay(simpleFile, JSON.parse(entry.value)),
		).pages
		const detail = pages.find((page) => page.id === 'OrganisationDetail')
		expect(detail.config.quickActions).toEqual([
			'kvk-extract',
			'kvk-report-change',
			'new-case-for-contact',
		])
		// The facts come from the Handelsregister and change through Wijziging doorgeven: no Edit.
		expect(detail.config.showEditAction).toBe(false)
		expect(detail.config.editInMenu).toBeUndefined()
		// The menu's own entries are off, so with nothing else in it the menu is not drawn.
		expect(detail.config.actionsMenu).toEqual({
			showRefresh: false,
			showHelpLinks: false,
			showMarkUnread: false,
			showOpenSidebar: false,
		})
		const ids = detail.config.headerActions.map((action) => action.id)
		expect(ids).not.toContain('log-contact')
		// What stays outside the three buttons is only portaliq's Create account, which shows where a portal offers one.
		const quick = new Set(detail.config.quickActions)
		const rest = detail.config.headerActions.filter(
			(action) => !quick.has(action.id),
		)
		expect(rest.map((action) => action.id)).toEqual(['create-portal-account'])
		expect(rest[0].visibleWhen).toBeTruthy()
		// Nieuwe zaak is the primary button, Wijziging doorgeven the outline, Uittreksel plain.
		const variant = (id) =>
			detail.config.headerActions.find((action) => action.id === id).variant
		expect(variant('new-case-for-contact')).toBe('primary')
		expect(variant('kvk-report-change')).toBe('outline')
		expect(variant('kvk-extract')).toBeUndefined()
		// Other sets keep the company page's own header.
		const plain = build(simpleFile).pages.find(
			(page) => page.id === 'OrganisationDetail',
		)
		expect(plain.config.headerActions.map((action) => action.id)).toContain(
			'log-contact',
		)
		expect(plain.config.actionsMenu).toBeUndefined()
	})

	it('reads header fields the kvk companies carry', () => {
		const companies = set.objects.filter(
			(object) => object.schema === 'kvkCompany',
		)
		expect(companies.length).toBeGreaterThan(0)
		for (const company of companies) {
			expect(company.data.kvkNumber).toBeTruthy()
			expect(company.data.legalStatus).toBeTruthy()
		}
		// The board's company has its registration date for the meta line.
		expect(
			companies.find((object) => object.key === 'bedrijf-groenwerkbv').data
				.registeredOn,
		).toBeTruthy()
		// ...and the facts and predecessor DqCompany draws.
		const groenwerk = companies.find(
			(object) => object.key === 'bedrijf-groenwerkbv',
		).data
		// (quoted from openregister's kvk cast, which holds the values themselves)
		expect(groenwerk.establishments).toBe('{{cast:groenwerkbv.establishments}}')
		expect(groenwerk.relatedOrganisations).toBe(
			'{{cast:groenwerkbv.relatedOrganisations}}',
		)
		expect(groenwerk.address.postcode).toBe(
			'{{cast:groenwerkbv.address.postcode}}',
		)
	})

	it('names only answers the kvk cases carry', () => {
		const cases = set.objects.filter((object) => object.schema === 'case')
		const open = cases.filter((object) => Array.isArray(object.data?.properties))
		expect(open.length).toBeGreaterThan(0)
		const named = (object, name) =>
			object.data.properties.some((answer) => answer.name === name)
		expect(
			open.filter((object) => named(object, 'kvkNummer')).length,
		).toBeGreaterThan(open.length / 2)
		expect(
			open.filter((object) => named(object, 'handelsnaam')).length,
		).toBeGreaterThan(open.length / 2)
	})

	it('gives every team queue case whose case type asks for them its company and KVK number', () => {
		const fieldsByCaseType = {}
		for (const pkg of [
			'handelsregister-inschrijving',
			'handelsregister-mutaties',
			'handelsregister-kwaliteit',
		]) {
			const file = readJson(
				'lib',
				'Settings',
				'packages',
				pkg,
				'case-type.json',
			)
			const caseTypes = Array.isArray(file.caseType)
				? file.caseType
				: [file.caseType]
			const identifierById = Object.fromEntries(
				caseTypes.map((caseType) => [caseType.id, caseType.identifier]),
			)
			for (const definition of file.propertyDefinitions) {
				const identifier = identifierById[definition.caseType]
				if (identifier) {
					;(fieldsByCaseType[identifier] ||= new Set()).add(
						definition.name,
					)
				}
			}
		}
		const queue = set.objects.filter(
			(object) =>
				object.schema === 'case'
				&& object.key.startsWith('kvk-werkvoorraad-'),
		)
		const asked = queue.filter((object) =>
			fieldsByCaseType[object.lookups.caseType.where.identifier]?.has(
				'handelsnaam',
			),
		)
		expect(asked.length).toBeGreaterThan(20)
		for (const object of asked) {
			const answers = Object.fromEntries(
				(object.data.properties || []).map((answer) => [
					answer.name,
					answer.value,
				]),
			)
			expect(answers.handelsnaam, object.key).toBeTruthy()
			expect(answers.kvkNummer, object.key).toMatch(
				/^([0-9]{8}|\{\{cast:[a-z]+\.kvk\}\})$/,
			)
			expect(object.lookups['veld-handelsnaam'], object.key).toBeTruthy()
			expect(object.lookups['veld-kvkNummer'], object.key).toBeTruthy()
		}
	})
})

describe('the voorbeeldzaken example set (board rijkshuisstijl/Sidebar)', () => {
	const set = readJson('lib', 'Settings', 'example-sets', 'voorbeeldzaken.json')
	const entry = set.appConfig.find((row) => row.key === 'menu_overlay')
	const built = () =>
		build(withProfileOverlay(simpleFile, JSON.parse(entry.value)))

	it("draws the board's groups: Beleid en wetgeving over Dossiers, Nota's, Kamervragen and Taken, then Relaties", () => {
		const menu = built().menu
		const ids = main(menu).filter((id) => !['Documentation'].includes(id))
		expect(ids).toEqual([
			'Dashboard',
			'WorkGroup',
			'CasesCaption',
			'Cases',
			'PolicyNotesMenu',
			'ParliamentaryQuestionsMenu',
			'Tasks',
			'RelationsCaption',
			'OrganisationsMenu',
			'Contacts',
		])
		expect(byId(menu, 'CasesCaption').label).toBe('Beleid en wetgeving')
		expect(byId(menu, 'Cases').label).toBe('Dossiers')
		expect(byId(menu, 'Contacts').label).toBe('Personen')
		expect(byId(menu, 'Documentation').label).toBe('Hulp en werkwijzen')
	})

	it("counts Mijn werk in the plain pill and keeps the profile's count, as the board draws it", () => {
		const work = byId(built().menu, 'WorkGroup')
		expect(work.counterVariant).toBe('default')
		expect(work.count.filter).toMatchObject({
			assignee: '@me',
			isFinalStatus: false,
		})
		const profileWork = simpleFile.menu.find((item) => item.id === 'WorkGroup')
		expect(work.count).toEqual(profileWork.count)
	})

	it("draws Dossiers, Kamervragen and Personen with the board's filled icons, each registered", () => {
		const menu = built().menu
		const icons = fs.readFileSync(path.join(ROOT, 'src', 'icons.js'), 'utf8')
		for (const [id, icon] of [
			['Cases', 'Folder'],
			['ParliamentaryQuestionsMenu', 'HelpCircle'],
			['Contacts', 'Account'],
		]) {
			expect(byId(menu, id).icon, id).toBe(icon)
			expect(icons, icon).toMatch(new RegExp(`^\\t${icon},$`, 'm'))
		}
	})

	it("opens Nota's and Kamervragen on saved views over their case types, Kamervragen with an attention count", () => {
		const { menu, pages } = built()
		const questions = byId(menu, 'ParliamentaryQuestionsMenu')
		expect(questions.query).toEqual({
			savedView: 'default:parliamentary-questions',
		})
		expect(questions.counterVariant).toBe('attention')
		expect(questions.count.filter).toMatchObject({
			isFinalStatus: false,
			isDraft: false,
		})
		const views = pages.find((page) => page.id === 'Cases').config
			.defaultSavedViews
		const slugs = views.map((view) => view.slug)
		expect(slugs).toEqual(
			expect.arrayContaining(['policy-notes', 'parliamentary-questions']),
		)
		expect(
			views.find((view) => view.slug === 'policy-notes').filters
				.caseTypeIdentifier,
		).toBe('beleidsnota')
	})

	it('draws the Kamervragen board while the Kamervragen view is active (board rijkshuisstijl/DqKamervragen)', () => {
		const views = built().pages.find((page) => page.id === 'Cases').config
			.defaultSavedViews
		const overrides = views.find(
			(view) => view.slug === 'parliamentary-questions',
		).overrides
		expect(overrides.title).toBe('Kamervragen')
		expect(overrides.headerButtons.map((button) => button.label)).toEqual([
			'Exporteren',
			'Kamervragen registreren',
		])
		expect(overrides.statRow.map((tile) => tile.content.caption)).toEqual([
			'open in de afdeling',
			'termijn binnen 5 dagen',
			'uitstelbericht verstuurd',
			'op tijd beantwoord in 2026',
		])
		for (const tile of overrides.statRow) {
			const filters =
				tile.content.source.kind === 'ratio'
					? [
							tile.content.source.numerator.filter,
							tile.content.source.denominator.filter,
						]
					: [tile.content.source.filter]
			for (const filter of filters) {
				expect(filter.caseTypeIdentifier, tile.id).toBe('kamervragen')
			}
		}
		expect(overrides.quickFilters.map((tab) => tab.label)).toEqual([
			'Open (state)',
			'Termijn deze week',
			'Uitstel gevraagd',
			'Beantwoord',
		])
		expect(overrides.quickFilterStyle).toBe('tabs')
		expect(overrides.lockedFilters.caseTypeIdentifier).toBe('kamervragen')
		expect(overrides.columns.map((column) => column.label)).toEqual([
			'Nummer',
			'Onderwerp, vragensteller en dossier',
			'Ontvangen',
			'Termijn',
			'Stap',
			'Behandelaar',
		])
	})

	it("labels the create button Nieuwe nota and keeps the simple profile's New case form", () => {
		const action = withProfileOverlay(simpleFile, JSON.parse(entry.value)).nav
			.primaryAction
		const profile = simpleFile.nav.primaryAction
		expect(action.label).toBe('Nieuwe nota')
		expect(action.action.label).toBe('Nieuwe nota')
		expect({
			...action,
			label: profile.label,
			action: { ...action.action, label: profile.action.label },
		}).toEqual(profile)
	})
})
