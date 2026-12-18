// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Ruben's decision on dossiq#5390: "Next step" stays the lifecycle menu, and
 * the menu links to the decision dialog. On a Woo request the menu offers
 * "Record the decision", which closes the menu and opens the Woo decision
 * dialog (header action assessment-decide); on any other case it is absent.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-next-step-links-to-the-decision-dialog
 */

import axios from '@nextcloud/axios'
import { flushPromises, shallowMount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({
	showWarning: vi.fn(),
	showSuccess: vi.fn(),
	showError: vi.fn(),
}))
vi.mock('@nextcloud/event-bus', () => ({ emit: vi.fn() }))

const CaseLifecycleMenuDialog = (
	await import('../../src/dialogs/CaseLifecycleMenuDialog.vue')
).default

const ROOT = path.resolve(__dirname, '../..')
const LINKS = [{ action: 'assessment-decide', label: 'Record the decision' }]

/**
 * The menu over a case, with a page dispatcher.
 *
 * @param {object} kase The case the summary read returns.
 * @param {Function|null} dispatch The page's action dispatcher.
 * @return {Promise<object>} The wrapper.
 */
async function menuOver(kase, dispatch) {
	axios.get.mockImplementation((url) =>
		Promise.resolve({
			data:
				url.includes('/objects/dossiq/case/') && !url.includes('/actions')
					? kase
					: url.endsWith('/lifecycle')
						? {}
						: url.endsWith('/acts')
							? { acts: [] }
							: { transitions: [] },
		}),
	)
	const wrapper = shallowMount(CaseLifecycleMenuDialog, {
		props: { caseId: 'case-1', dialogLinks: LINKS },
		global: {
			provide: dispatch ? { cnDispatchAction: dispatch } : {},
			stubs: {
				CnDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				CnChoiceCards: true,
				NcButton: { template: '<button v-bind="$attrs"><slot /></button>' },
			},
		},
	})
	await flushPromises()
	return wrapper
}

describe('the lifecycle menu links to the decision dialog (dossiq#5390)', () => {
	beforeEach(() => vi.clearAllMocks())

	it('offers Record the decision on a Woo request and opens the decision dialog in its place', async () => {
		const dispatch = vi.fn()
		const wrapper = await menuOver(
			{ identifier: '2026-4856', caseTypeIdentifier: 'woo-verzoek' },
			dispatch,
		)
		const link = wrapper.find('[data-testid="case-acts-link-assessment-decide"]')
		expect(link.text()).toBe('Record the decision')

		await link.trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(1)
		const [action, context] = dispatch.mock.calls[0]
		expect(action).toMatchObject({
			id: 'assessment-decide',
			target: 'AssessmentDecisionDialog',
		})
		expect(context).toEqual({ tokenCtx: { objectId: 'case-1' } })
	})

	it('leaves the link out where the decision dialog is not offered', async () => {
		const other = await menuOver(
			{ identifier: '2026-0001', caseTypeIdentifier: 'kapvergunning' },
			vi.fn(),
		)
		expect(other.find('[data-testid="case-acts-links"]').exists()).toBe(false)

		const archived = await menuOver(
			{
				caseTypeIdentifier: 'woo-verzoek',
				'@self': { archived: '2026-12-01' },
			},
			vi.fn(),
		)
		expect(archived.find('[data-testid="case-acts-links"]').exists()).toBe(false)
	})

	it('leaves the link out without a page that can open it', async () => {
		const wrapper = await menuOver({ caseTypeIdentifier: 'woo-verzoek' }, null)
		expect(wrapper.find('[data-testid="case-acts-links"]').exists()).toBe(false)
	})

	it("is configured on the decide stage's Next step and on the lifecycle menu", () => {
		const simple = JSON.parse(
			fs.readFileSync(
				path.join(ROOT, 'src', 'menu-layout.simple.json'),
				'utf8',
			),
		)
		const text = JSON.stringify(simple)
		expect(text).toContain(
			'"dialogLinks":[{"action":"assessment-decide","label":"Record the decision"}]',
		)
		const manifest = JSON.parse(
			fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
		)
		const menu = JSON.stringify(manifest).match(
			/"id":"case-lifecycle-menu".*?"dialogLinks":(\[.*?\])/,
		)
		expect(JSON.parse(menu[1])).toEqual(LINKS)
	})
})
