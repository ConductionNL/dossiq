// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqComplaints Oordeel: an overview section that declares `choice: finding`
 * draws the verdicts the case type offers as a radio group with their hints,
 * shows the newest finding as chosen, and records a picked verdict with its
 * motivation through the case's findings route. A fixed row may be written per
 * language and muted; `pendingAction` draws a disabled button.
 *
 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { reactive } from 'vue'

const { default: CaseOverviewSections } = await import('../../src/views/cases/components/CaseOverviewSections.vue')

const FINDINGS_URL = '/index.php/apps/dossiq/api/cases/case-1/findings'

const oordeel = {
	id: 'oordeel',
	title: { nl: 'Oordeel', en: 'Verdict' },
	choice: 'finding',
	intro: 'Na het hoorgesprek kies je een oordeel.',
	rows: [{ label: 'Antwoordbrief', value: { nl: 'Wordt gemaakt uit de sjabloon', en: 'Made from the template' }, muted: true }],
	pendingAction: { nl: 'Antwoordbrief maken', en: 'Write reply letter' },
}

const verdicts = [
	{ key: 'upheld', label: 'Gegrond', hint: 'De klacht klopt.' },
	{ key: 'partly-upheld', label: 'Deels gegrond', hint: 'Een deel van de klacht klopt.' },
	{ key: 'dismissed', label: 'Ongegrond', hint: '' },
	{ key: 'inadmissible', label: 'Niet-ontvankelijk', hint: 'Niet onder hoofdstuk 9.' },
]

/**
 * Mount the cards on a detail page whose caseType row declares the Oordeel section.
 *
 * @param {Array<object>} findings The case's findings, newest first.
 * @return {Promise<object>} The wrapper.
 */
async function mountOordeel(findings = []) {
	axios.get.mockResolvedValue({ data: { verdicts, findings } })
	const page = reactive({ rows: { caseType: { id: 'ct-1', overviewSections: [oordeel] } } })
	const provided = { get value() { return page.rows } }
	const wrapper = mount(CaseOverviewSections, {
		props: { objectData: { id: 'case-1', caseType: 'ct-1' } },
		global: { provide: { cnDetailVisibilityRows: provided } },
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	axios.get.mockReset()
	axios.post.mockReset()
})

describe('CaseOverviewSections verdict choice', () => {
	it('draws the declared verdicts as a radio group with their hints, the muted row and the pending button', async () => {
		const wrapper = await mountOordeel()

		expect(axios.get).toHaveBeenCalledWith(FINDINGS_URL)
		const options = wrapper.findAll('[data-testid="case-overview-section-option"]')
		expect(options.map((option) => option.find('strong').text())).toEqual(['Gegrond', 'Deels gegrond', 'Ongegrond', 'Niet-ontvankelijk'])
		expect(options[0].text()).toContain('De klacht klopt.')
		expect(wrapper.find('[role="radiogroup"]').exists()).toBe(true)
		expect(wrapper.findAll('input[type="radio"]').some((input) => input.element.checked)).toBe(false)
		expect(wrapper.find('dd').classes()).toContain('case-overview-sections__value--muted')
		expect(wrapper.find('dd').text()).toBe('Made from the template')
		const pending = wrapper.find('[data-testid="case-overview-section-pending-action"]')
		expect(pending.text()).toBe('Write reply letter')
		expect(pending.attributes('disabled')).toBeDefined()
		expect(wrapper.find('textarea').exists()).toBe(false)
	})

	it('shows the newest finding as the chosen verdict with when and why', async () => {
		const wrapper = await mountOordeel([
			{ verdict: 'dismissed', motivation: 'Geen gebrek gevonden.', recordedAt: '2026-11-20T10:00:00+00:00' },
			{ verdict: 'upheld', motivation: 'Eerder.', recordedAt: '2026-11-01T10:00:00+00:00' },
		])

		const checked = wrapper.findAll('input[type="radio"]').filter((input) => input.element.checked)
		expect(checked).toHaveLength(1)
		expect(checked[0].element.value).toBe('dismissed')
		expect(wrapper.find('[data-testid="case-overview-section-recorded"]').text()).toContain('Geen gebrek gevonden.')
	})

	it('asks for the motivation once a verdict is picked and records it as a finding', async () => {
		axios.post.mockResolvedValue({ data: { verdict: 'upheld', motivation: 'Klopt.', recordedAt: '2026-12-07T10:00:00+00:00' } })
		const wrapper = await mountOordeel()

		await wrapper.findAll('input[type="radio"]')[0].trigger('change')
		const record = wrapper.find('[data-testid="case-overview-section-record"]')
		expect(record.attributes('disabled')).toBeDefined()

		await wrapper.find('textarea').setValue('Klopt.')
		await wrapper.find('[data-testid="case-overview-section-record"]').trigger('click')
		await flushPromises()

		expect(axios.post).toHaveBeenCalledWith(FINDINGS_URL, { verdict: 'upheld', motivation: 'Klopt.' })
		expect(wrapper.find('textarea').exists()).toBe(false)
		expect(wrapper.find('[data-testid="case-overview-section-recorded"]').text()).toContain('Klopt.')
		const checked = wrapper.findAll('input[type="radio"]').filter((input) => input.element.checked)
		expect(checked[0].element.value).toBe('upheld')
	})

	it('keeps a refusal in the card with the server\'s reason', async () => {
		axios.post.mockRejectedValue({ response: { data: { message: 'You may not change this case.' } } })
		const wrapper = await mountOordeel()

		await wrapper.findAll('input[type="radio"]')[3].trigger('change')
		await wrapper.find('textarea').setValue('Buiten de Awb.')
		await wrapper.find('[data-testid="case-overview-section-record"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('[role="alert"]').text()).toBe('You may not change this case.')
		expect(wrapper.find('textarea').exists()).toBe(true)
	})

	it('says so when the verdicts cannot be read', async () => {
		axios.get.mockRejectedValue(new Error('down'))
		const page = reactive({ rows: { caseType: { id: 'ct-1', overviewSections: [oordeel] } } })
		const provided = { get value() { return page.rows } }
		const wrapper = mount(CaseOverviewSections, {
			props: { objectData: { id: 'case-1', caseType: 'ct-1' } },
			global: { provide: { cnDetailVisibilityRows: provided } },
		})
		await flushPromises()

		expect(wrapper.find('[data-testid="case-overview-section-choice"]').text()).toBe('The verdicts could not be read.')
		expect(wrapper.find('[role="radiogroup"]').exists()).toBe(false)
	})

	it('reads no findings for sections without a choice', async () => {
		axios.get.mockResolvedValue({ data: {} })
		const page = reactive({ rows: { caseType: { id: 'ct-1', overviewSections: [{ id: 'x', title: 'X', rows: [{ label: 'A', value: 'a' }] }] } } })
		const provided = { get value() { return page.rows } }
		mount(CaseOverviewSections, {
			props: { objectData: { id: 'case-1', caseType: 'ct-1' } },
			global: { provide: { cnDetailVisibilityRows: provided } },
		})
		await flushPromises()

		expect(axios.get).not.toHaveBeenCalled()
	})
})
