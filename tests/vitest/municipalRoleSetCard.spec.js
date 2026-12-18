// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { flushPromises, mount } from '@vue/test-utils'
/**
 * The 'Rolset van de gemeente' card on the Advanced tab (board
 * DqAdminAdvanced): six roles with their grant counts and state, who took the
 * set into use, one act to adopt or undo, and an undo refusal that names the
 * role still in use with its grants.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const api = {
	readRoleSet: vi.fn(),
	adoptRoleSet: vi.fn(),
	undoRoleSet: vi.fn(),
}

vi.mock('../../src/services/starterApi.js', () => ({
	readRoleSet: (...a) => api.readRoleSet(...a),
	adoptRoleSet: (...a) => api.adoptRoleSet(...a),
	undoRoleSet: (...a) => api.undoRoleSet(...a),
}))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'nl-NL',
	translate: (_app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (_, k) => String(vars[k] ?? `{${k}}`)),
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		template: '<div class="note"><slot /></div>',
	},
}))

const { default: MunicipalRoleSetCard, adoptionDate } =
	await import('../../src/views/settings/components/MunicipalRoleSetCard.vue')

const NAMES = [
	'Behandelaar',
	'Coordinator',
	'Teamleider',
	'Intake',
	'Archief',
	'Lezer',
]

/**
 * An offer as GET /api/starter/roles answers it.
 *
 * @param {object} over Fields to override.
 * @return {object} The offer.
 */
function offer(over = {}) {
	const adopted = over.adopted ?? false
	return {
		set: 'gemeentelijke-rollen',
		adopted,
		adoptedBy: adopted ? 'anouk' : '',
		adoptedByName: adopted ? 'Anouk Bakker' : '',
		adoptedAt: adopted ? '2026-10-03T09:00:00+00:00' : '',
		rolesInUse: [],
		roles: NAMES.map((name, i) => ({
			id: 'rt-' + i,
			name,
			description: '',
			dormant: !adopted,
			grants: i < (over.grants ?? []).length ? over.grants[i] : 0,
		})),
		...over,
	}
}

describe('the municipal role set card', () => {
	beforeEach(() => {
		Object.values(api).forEach((fn) => fn.mockReset())
	})

	it('lists the six roles with their grants and the dormant state, offering adoption', async () => {
		api.readRoleSet.mockResolvedValue(offer())
		const wrapper = mount(MunicipalRoleSetCard)
		await flushPromises()

		const rows = wrapper.findAll('tbody tr')
		expect(rows.map((r) => r.find('th').text())).toEqual(NAMES)
		expect(rows[0].text()).toContain('0')
		expect(rows[0].text()).toContain('Dormant')
		expect(wrapper.find('[data-testid="dossiq-role-set-adopt"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="dossiq-role-set-undo"]').exists()).toBe(
			false,
		)
	})

	it('says who took the set into use and when, with the grant counts', async () => {
		api.readRoleSet.mockResolvedValue(offer({ adopted: true, grants: [12, 2] }))
		const wrapper = mount(MunicipalRoleSetCard)
		await flushPromises()

		expect(
			wrapper
				.find('[data-testid="dossiq-role-set-grants-Behandelaar"]')
				.text(),
		).toBe('12')
		expect(
			wrapper
				.find('[data-testid="dossiq-role-set-grants-Coordinator"]')
				.text(),
		).toBe('2')
		expect(wrapper.findAll('tbody tr')[0].text()).toContain('In use')
		const note = wrapper.find('[data-testid="dossiq-role-set-note"]').text()
		expect(note).toContain('Anouk Bakker')
		expect(note).toContain(adoptionDate('2026-10-03T09:00:00+00:00'))
		expect(wrapper.find('[data-testid="dossiq-role-set-undo"]').exists()).toBe(
			true,
		)
	})

	it('shows an unreadable grant count as a dash, not as zero', async () => {
		api.readRoleSet.mockResolvedValue(offer({ grants: [null] }))
		const wrapper = mount(MunicipalRoleSetCard)
		await flushPromises()

		expect(
			wrapper
				.find('[data-testid="dossiq-role-set-grants-Behandelaar"]')
				.text(),
		).toBe('—')
	})

	it('adopts in one act and reads the set again', async () => {
		api.readRoleSet
			.mockResolvedValueOnce(offer())
			.mockResolvedValueOnce(offer({ adopted: true }))
		api.adoptRoleSet.mockResolvedValue({ ok: true, reason: '', adopted: 6 })
		const wrapper = mount(MunicipalRoleSetCard)
		await flushPromises()

		await wrapper.find('[data-testid="dossiq-role-set-adopt"]').trigger('click')
		await flushPromises()

		expect(api.adoptRoleSet).toHaveBeenCalledTimes(1)
		expect(wrapper.find('[data-testid="dossiq-role-set-undo"]').exists()).toBe(
			true,
		)
	})

	it('names the role in use and its grants when the undo is refused', async () => {
		const adopted = offer({ adopted: true, grants: [12] })
		api.readRoleSet.mockResolvedValue(adopted)
		api.undoRoleSet.mockRejectedValue({
			response: {
				status: 409,
				data: { ok: false, reason: 'role_in_use', roleInUse: 'Behandelaar' },
			},
		})
		const wrapper = mount(MunicipalRoleSetCard)
		await flushPromises()

		await wrapper.find('[data-testid="dossiq-role-set-undo"]').trigger('click')
		await flushPromises()

		const refusal = wrapper
			.find('[data-testid="dossiq-role-set-refusal"]')
			.text()
		expect(refusal).toContain('Behandelaar')
		expect(refusal).toContain('12 grants')
	})

	it('says the register did not answer instead of drawing an empty set', async () => {
		api.readRoleSet.mockRejectedValue(new Error('503'))
		const wrapper = mount(MunicipalRoleSetCard)
		await flushPromises()

		expect(
			wrapper.find('[data-testid="dossiq-role-set-load-error"]').exists(),
		).toBe(true)
		expect(wrapper.find('[data-testid="dossiq-role-set-table"]').exists()).toBe(
			false,
		)
	})

	it('writes the adoption date as the board does, and nothing for a missing one', () => {
		expect(adoptionDate('2026-10-03T09:00:00+00:00')).toMatch(/3 okt 2026/)
		expect(adoptionDate('')).toBe('')
		expect(adoptionDate('not a date')).toBe('')
	})

	it('is the last card of the Advanced tab, as on the board', () => {
		const root = fs.readFileSync(
			path.resolve(__dirname, '../../src/views/settings/AdminRoot.vue'),
			'utf8',
		)
		const advanced = root.slice(root.indexOf('<template #tab-advanced>'))
		const sections = [...advanced.matchAll(/id="(section-[\w-]+)"/g)].map(
			(m) => m[1],
		)
		expect(sections.at(-1)).toBe('section-role-set')
	})
})
