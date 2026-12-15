// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DOSSIQ-FIXES batch 14: the General tab's time zone is a select of the zones
 * the save accepts (#6600), Notification texts shows its title once (#6599),
 * the Configuration card's status schema is the one a case's statuses live in
 * (#6609), the calendar note tells working-day from calendar-day terms
 * (#6601), and "Earlier versions" is drawn as a link (#5881).
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

const state = {}
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => (key in state ? state[key] : fallback),
}))

const {
	allowedTimezones,
	notificationTextFields,
	registerMappingGroups,
	textsAndAccessFields,
} = await import('../../src/views/settings/adminFields.js')

const ROOT = path.resolve(__dirname, '../..')
const admin = fs.readFileSync(
	path.join(ROOT, 'src/views/settings/AdminRoot.vue'),
	'utf8',
)
const php = fs.readFileSync(
	path.join(ROOT, 'lib/Service/TenantConfigurationService.php'),
	'utf8',
)
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/nl.json'), 'utf8'),
).translations
const t = (app, text) => text

describe('the time zone (#6600)', () => {
	it('offers the zones the server hands the page, as a select', () => {
		state.allowedTimezones = ['Europe/Amsterdam', 'UTC']
		const field = textsAndAccessFields(t).find((f) => f.key === 'timezone')
		expect(field.type).toBe('select')
		expect(field.options).toEqual([
			{ value: 'Europe/Amsterdam', label: 'Europe/Amsterdam' },
			{ value: 'UTC', label: 'UTC' },
		])
		delete state.allowedTimezones
	})

	it("falls back to exactly the server rule's list", () => {
		const constant = php.match(/ALLOWED_TIMEZONES = \[([^\]]*)\]/)[1]
		const zones = [...constant.matchAll(/'([^']+)'/g)].map((m) => m[1])
		expect(allowedTimezones()).toEqual(zones)
	})
})

describe('the remaining General and System fixes', () => {
	it('gives the notification texts note no second title (#6599)', () => {
		const note = notificationTextFields(t).find(
			(f) => f.key === 'notificationTextsNote',
		)
		expect(note.type).toBe('note')
		expect(note.label).toBeUndefined()
	})

	it('maps the status schema to statusRecord, which the register has (#6609)', () => {
		const slugs = registerMappingGroups(t)[0].types.map((type) => type.slug)
		expect(slugs).toContain('status_record')
		expect(slugs).not.toContain('status')
	})

	it('says which terms count the red days (#6601)', () => {
		const key =
			'Red: a holiday or closing day. A term in working days does not count these days, a term in calendar days does; you choose which per term at the case type. One calendar for the whole organisation.'
		expect(admin).toContain(key)
		expect(nl[key]).toContain('een termijn in kalenderdagen wel')
	})

	it('draws Earlier versions as a link with a focus ring (#5881)', () => {
		const anchor = admin.slice(
			admin.indexOf('href="#section-enforcement-strategy"'),
			admin.indexOf('data-testid="enforcement-earlier-versions"'),
		)
		expect(anchor).toContain('class="dq-text-link"')
		expect(admin).toMatch(
			/\.dq-text-link \{[^}]*color: var\(--color-primary-element\);[^}]*text-decoration: underline;/,
		)
		expect(admin).toMatch(
			/\.dq-text-link:focus-visible \{[^}]*outline: 2px solid/,
		)
	})
})
