// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The processing register page draws board DqProcessingRegister: the title
 * with who may see it, the three rows in a card with their state as a pill,
 * and the subject access export as the primary action
 * (admin-processing-register 3.2).
 *
 * @spec openspec/specs/admin-data-access/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ProcessingRegisterView from '../../src/views/settings/ProcessingRegisterView.vue'

const mockGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a) },
}))
vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (url) => url,
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnStatusBadge: {
		name: 'CnStatusBadge',
		props: ['label', 'variant', 'size'],
		template:
			'<span class="badge-stub" :data-variant="variant">{{ label }}</span>',
	},
}))

const ButtonStub = {
	name: 'NcButton',
	props: ['href', 'variant'],
	template:
		'<a class="button-stub" :href="href" :data-variant="variant"><slot /></a>',
}

function mountIt() {
	return mount(ProcessingRegisterView, {
		global: {
			stubs: {
				NcAppContent: { template: '<div><slot /></div>' },
				NcButton: ButtonStub,
				NcLoadingIcon: true,
				NcNoteCard: { template: '<div class="note"><slot /></div>' },
			},
		},
	})
}

describe('ProcessingRegisterView', () => {
	beforeEach(() => {
		mockGet.mockReset()
		mockGet.mockImplementation((url) =>
			Promise.resolve({
				data: {
					results: url.includes('processing-activities')
						? [
								{
									code: 'zaakafhandeling',
									status: 'published',
									updated: '2026-12-07T06:00:00+00:00',
								},
								{ code: 'zaak-archivering', status: 'concept' },
							]
						: [
								{ title: 'Bouwaanvraag' },
								{
									title: 'Woo-verzoek',
									verwerkingsactiviteit: 'behandelen-woo-verzoek',
								},
							],
				},
			}),
		)
	})

	it('draws the title as the page heading with who may see it', async () => {
		const wrapper = mountIt()
		await flushPromises()
		expect(wrapper.find('h1').text()).toBe('Processing register (DPO)')
		expect(wrapper.find('.processing-register__audience').text()).toBe(
			'Only visible to the data protection officer',
		)
	})

	it('puts the three rows in a card with their state as a pill', async () => {
		const wrapper = mountIt()
		await flushPromises()
		expect(wrapper.find('.processing-register__card table').exists()).toBe(true)
		const badges = wrapper.findAll('.badge-stub')
		expect(badges).toHaveLength(3)
		expect(badges[0].text()).toContain('1 of 2 activities confirmed')
		expect(badges[1].text()).toContain('to classify')
		expect(badges[1].attributes('data-variant')).toBe('warning')
	})

	it('reads 2 of 7 activities confirmed and 1 case type to classify', async () => {
		const codes = [
			'zaakafhandeling',
			'behandelen-omgevingsvergunning',
			'behandelen-bezwaarschrift',
			'behandelen-woo-verzoek',
			'behandelen-klacht',
			'klantcontact-registratie',
			'zaak-archivering',
		]
		mockGet.mockImplementation((url) =>
			Promise.resolve({
				data: {
					results: url.includes('processing-activities')
						? codes.map((code, index) => ({
								code,
								status: index < 2 ? 'published' : 'concept',
							}))
						: [
								{
									title: 'Klacht',
									verwerkingsactiviteit: 'behandelen-klacht',
								},
								{ title: 'Melding' },
							],
				},
			}),
		)
		const wrapper = mountIt()
		await flushPromises()
		const badges = wrapper.findAll('.badge-stub')
		expect(badges[0].text()).toContain('2 of 7 activities confirmed')
		expect(wrapper.vm.unclassified).toHaveLength(1)
		expect(badges[1].text()).toContain('to classify')
	})

	it('makes the subject access export the primary action', async () => {
		const wrapper = mountIt()
		await flushPromises()
		const variants = wrapper
			.findAll('.button-stub')
			.map((button) => button.attributes('data-variant'))
		expect(variants).toEqual(['secondary', 'secondary', 'primary'])
	})
})
