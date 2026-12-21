// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * REQ-CM-05, quick status change from the Cases list: the Status cell keeps
 * its coloured pill and gets a menu with the statuses the engine offers. The
 * current status is listed first and ticked (CM-05a); a pick posts the
 * transition and the lists read the cases again (CM-05b); a status a guard
 * holds is greyed with the guard's sentence (CM-05c); a closing move asks for
 * the result first (CM-05d).
 *
 * @spec openspec/specs/case-management/spec.md#req-cm-05-quick-status-change-from-list
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => url,
}))
vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
	showWarning: vi.fn(),
}))
vi.mock('../../src/utils/casesChanged.js', () => ({
	announceCasesChanged: vi.fn(),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnCellRenderer: {
		name: 'CnCellRenderer',
		props: ['value', 'row', 'property', 'formatter', 'widget', 'widgetProps'],
		template: '<span class="badge-stub">{{ widget }}</span>',
	},
}))

const axios = (await import('@nextcloud/axios')).default
const { showError, showSuccess } = await import('@nextcloud/dialogs')
const { announceCasesChanged } = await import('../../src/utils/casesChanged.js')
const { quickStatusChoices } = await import('../../src/utils/caseQuickStatus.js')
const CaseStatusQuickChange = (
	await import('../../src/components/case/CaseStatusQuickChange.vue')
).default

const ROOT = path.resolve(__dirname, '../..')

const OFFER = [
	{
		id: 't1',
		toStatus: 's2',
		toStatusName: 'In behandeling',
		guardsPassed: true,
		failedGuards: [],
	},
	{
		id: 't1b',
		toStatus: 's2',
		toStatusName: 'In behandeling',
		guardsPassed: true,
		failedGuards: [],
	},
	{
		id: 't2',
		toStatus: 's3',
		toStatusName: 'Besluitvorming',
		guardsPassed: false,
		failedGuards: [
			{
				passed: false,
				failureMessage: "Required property 'Kadastraal nummer' is missing.",
			},
		],
	},
	{
		id: 't3',
		toStatus: 's4',
		toStatusName: 'Afgehandeld',
		guardsPassed: true,
		failedGuards: [],
		closesCase: true,
		resultTypes: [
			{ id: 'r1', name: 'Verleend' },
			{ id: 'r2', name: 'Geweigerd' },
		],
	},
]

const stubs = {
	NcActions: {
		emits: ['open', 'close'],
		template:
			'<div class="actions-stub"><button class="open" @click="$emit(\'open\')" /><slot /></div>',
	},
	NcActionButton: {
		props: ['disabled', 'description', 'closeAfterClick'],
		emits: ['click'],
		template:
			'<button class="action" :disabled="disabled" :data-description="description" @click="$emit(\'click\')"><slot /></button>',
	},
	NcActionText: { template: '<p class="action-text"><slot /></p>' },
	NcActionCaption: {
		props: ['name'],
		template: '<p class="caption">{{ name }}</p>',
	},
}

const mounted = []

function mountCell() {
	const wrapper = mount(CaseStatusQuickChange, {
		props: {
			value: 's1',
			row: { id: 'c1', status: 's1' },
			formatted: 'Ontvangen',
			resolve: {
				register: 'dossiq',
				schema: 'statusType',
				colorField: 'colour',
			},
		},
		global: { stubs },
	})
	mounted.push(wrapper)
	return wrapper
}

async function openMenu(wrapper) {
	await wrapper.find('.open').trigger('click')
	await flushPromises()
}

describe('quickStatusChoices', () => {
	it('answers each destination once, from the first transition that ends there, and leaves the current status out', () => {
		const choices = quickStatusChoices(
			[...OFFER, { id: 't0', toStatus: 's1' }],
			's1',
		)
		expect(choices.map((c) => [c.transitionId, c.statusId])).toEqual([
			['t1', 's2'],
			['t2', 's3'],
			['t3', 's4'],
		])
	})

	it('keeps a held status on the list with the guard sentence', () => {
		const held = quickStatusChoices(OFFER, 's1').find((c) => c.statusId === 's3')
		expect(held.allowed).toBe(false)
		expect(held.reason).toContain('Kadastraal nummer')
	})
})

describe('the quick status cell', () => {
	beforeEach(() => {
		axios.get.mockReset()
		axios.post.mockReset()
		showError.mockReset()
		showSuccess.mockReset()
		announceCasesChanged.mockReset()
		axios.get.mockResolvedValue({ data: { transitions: OFFER } })
		axios.post.mockResolvedValue({ data: { success: true } })
	})

	afterEach(() => {
		while (mounted.length > 0) {
			mounted.pop().unmount()
		}
	})

	it('keeps the coloured status badge', () => {
		const badge = mountCell().findComponent({ name: 'CnCellRenderer' })
		expect(badge.props('widget')).toBe('badge')
		expect(badge.props('widgetProps')).toEqual({
			resolve: {
				register: 'dossiq',
				schema: 'statusType',
				colorField: 'colour',
			},
		})
	})

	it('CM-05a: lists the current status first, ticked and not pickable, then the offered statuses', async () => {
		const wrapper = mountCell()
		await openMenu(wrapper)
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/dossiq/api/case/c1/available-transitions',
		)
		const current = wrapper.find('[data-testid="case-status-quick-current"]')
		expect(current.text()).toBe('Ontvangen')
		expect(current.attributes('aria-current')).toBe('true')
		expect(current.attributes('disabled')).toBeDefined()
		const names = wrapper
			.findAll('[data-testid="case-status-quick-choice"]')
			.map((b) => b.text())
		expect(names).toEqual(['In behandeling', 'Besluitvorming', 'Afgehandeld'])
	})

	it('CM-05b: a pick posts the transition, never the field, and the lists read the cases again', async () => {
		const wrapper = mountCell()
		await openMenu(wrapper)
		await wrapper
			.findAll('[data-testid="case-status-quick-choice"]')[0]
			.trigger('click')
		await flushPromises()
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/dossiq/api/case/c1/transition',
			{ transitionId: 't1' },
		)
		expect(showSuccess).toHaveBeenCalled()
		expect(announceCasesChanged).toHaveBeenCalledWith('c1')
	})

	it('CM-05c: a status a guard holds is greyed with the guard sentence', async () => {
		const wrapper = mountCell()
		await openMenu(wrapper)
		const held = wrapper.findAll('[data-testid="case-status-quick-choice"]')[1]
		expect(held.attributes('disabled')).toBeDefined()
		expect(held.attributes('data-description')).toContain('Kadastraal nummer')
	})

	it('CM-05c: an engine refusal is said in words and nothing is announced', async () => {
		axios.post.mockRejectedValue({
			response: {
				data: {
					error: 'refused',
					failedGuards: [
						{
							passed: false,
							message: 'Fill in the cadastral number first.',
						},
					],
				},
			},
		})
		const wrapper = mountCell()
		await openMenu(wrapper)
		await wrapper
			.findAll('[data-testid="case-status-quick-choice"]')[0]
			.trigger('click')
		await flushPromises()
		expect(showError).toHaveBeenCalled()
		expect(announceCasesChanged).not.toHaveBeenCalled()
	})

	it("CM-05d: a closing move asks for the case type's result first and posts it", async () => {
		const wrapper = mountCell()
		await openMenu(wrapper)
		await wrapper
			.findAll('[data-testid="case-status-quick-choice"]')[2]
			.trigger('click')
		await flushPromises()
		expect(axios.post).not.toHaveBeenCalled()
		const results = wrapper.findAll('[data-testid="case-status-quick-result"]')
		expect(results.map((r) => r.text())).toEqual(['Verleend', 'Geweigerd'])
		await results[1].trigger('click')
		await flushPromises()
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/dossiq/api/case/c1/transition',
			{ transitionId: 't3', resultTypeId: 'r2' },
		)
	})

	it('says so when the statuses cannot be loaded', async () => {
		axios.get.mockRejectedValue(new Error('down'))
		const wrapper = mountCell()
		await openMenu(wrapper)
		expect(
			wrapper.find('[data-testid="case-status-quick-error"]').exists(),
		).toBe(true)
	})
})

describe('the Cases list declares it', () => {
	it('puts the quick status cell on the Status column and registers it', () => {
		const manifest = JSON.parse(
			fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
		)
		const page = manifest.pages.find(
			(p) => p.id === 'Cases' && p.route === '/cases',
		)
		const status = page.config.columns.find(
			(c) => typeof c === 'object' && c.key === 'status',
		)
		expect(status.widget).toBe('case-status-quick')
		const widgets = fs.readFileSync(
			path.join(ROOT, 'src/cellWidgets.js'),
			'utf8',
		)
		expect(widgets).toContain("'case-status-quick'")
		expect(fs.readFileSync(path.join(ROOT, 'src/main.js'), 'utf8')).toContain(
			'cellWidgets: cellWidgetsProp',
		)
		expect(fs.readFileSync(path.join(ROOT, 'src/App.vue'), 'utf8')).toContain(
			':cellWidgets="cellWidgets"',
		)
	})
})
