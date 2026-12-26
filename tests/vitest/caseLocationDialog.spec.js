// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Adding a location to a case (board DqCaseLocation): the address comes from
 * the PDOK search, the registers are asked about it, and saving writes one
 * case-location on the case.
 *
 * @spec openspec/specs/case-dashboard-view/spec.md
 */

import { mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'
import CaseLocationDialog from '../../src/dialogs/CaseLocationDialog.vue'
import {
	caseLocationRecord,
	designationOf,
	parcelOf,
	yearBuiltOf,
} from '../../src/services/caseLocationApi.js'

const ROOT = path.resolve(__dirname, '../..')

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn() },
}))
vi.mock('@nextcloud/event-bus', () => ({
	emit: vi.fn(),
	subscribe: vi.fn(),
	unsubscribe: vi.fn(),
}))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('../../src/services/wozApi.js', () => ({
	lookupWozValueByNummeraanduiding: vi.fn(() =>
		Promise.resolve({
			wozObject: {
				value: 412000,
				waardepeildatum: '2026-01-01',
				gebruiksdoel: ['woonfunctie'],
			},
		}),
	),
}))
vi.mock('../../src/services/brkApi.js', () => ({
	lookupParcel: vi.fn(() =>
		Promise.resolve({
			parcel: {
				kadastraleAanduiding: 'Zuiddrecht K 1234',
				zakelijkGerechtigden: [{}, {}],
			},
		}),
	),
}))

const CHOSEN = {
	result: {
		weergavenaam: 'Molenweg 4, 3312KL Zuiddrecht',
		nummeraanduiding_id: '0642200000012345',
		gekoppeld_perceel: ['ZDR00-K-1234'],
	},
	coordinates: { lat: 51.8, lng: 4.67 },
	address: 'Molenweg 4, 3312KL Zuiddrecht',
}

/**
 * Mount the dialog with the library dialog and map stubbed.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountDialog(bagCheck = { state: 'off', reason: '' }) {
	const axios = (await import('@nextcloud/axios')).default
	axios.get.mockImplementation((url) =>
		Promise.resolve({
			data: String(url).includes('/api/locations/bag-check')
				? bagCheck
				: String(url).includes('/case/')
					? { title: 'Kapvergunning Molenweg 4', identifier: '2026-0090' }
					: {
							results: [
								{
									id: 'l1',
									title: 'Luchtfoto (PDOK)',
									url: 'https://x',
									layerName: 'a',
									isDefault: true,
								},
							],
						},
		}),
	)
	axios.post.mockResolvedValue({ data: { id: 'loc-1' } })
	return mount(CaseLocationDialog, {
		props: { caseId: 'case-1' },
		global: {
			stubs: {
				CnDialog: { template: '<div><slot /><slot name="actions" /></div>' },
				CnMapWidget: { template: '<div class="map" />' },
				CnAddressSearch: {
					props: {
						modelValue: { type: String, default: null },
						manualFallback: Boolean,
						unavailableTitle: String,
					},
					emits: ['update:modelValue', 'select', 'unavailable'],
					template:
						'<div class="search" :data-value="modelValue" :data-fallback="String(manualFallback)" :data-title="unavailableTitle" />',
				},
				NcButton: {
					template:
						'<button v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>',
				},
				NcCheckboxRadioSwitch: { template: '<label><slot /></label>' },
				NcNoteCard: {
					props: ['type', 'heading'],
					template: '<div class="note">{{ heading }} <slot /></div>',
				},
				NcTextField: {
					props: ['modelValue', 'id'],
					emits: ['update:modelValue'],
					template:
						'<input :id="id" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
				},
			},
			mocks: { $route: { params: {} } },
		},
	})
}

describe('the parcel reference of a PDOK result', () => {
	it('splits gemeente code, section and number', () => {
		expect(parcelOf(CHOSEN.result)).toEqual({
			kadastraleGemeenteCode: 'ZDR00',
			sectie: 'K',
			perceelnummer: '1234',
			label: 'ZDR00-K-1234',
		})
	})

	it('names none for a result without a parcel', () => {
		expect(parcelOf({})).toBeNull()
		expect(parcelOf({ gekoppeld_perceel: 'nonsense' })).toBeNull()
		expect(parcelOf({ parcel: 42 })).toBeNull()
	})
})

/** An address as integriq's PDOK proxy looks it up: its normalised shape. */
const INTEGRIQ_CHOSEN = {
	result: {
		pdokId: 'adr-2a8dc1af055da20b8bcdc8e4dbda1eaa',
		weergavenaam: 'Dam 1, 1012JS Amsterdam',
		bagAddressId: '0363200000218908',
		location: { type: 'Point', coordinates: [4.8932, 52.3731] },
	},
	coordinates: { lat: 52.3731, lng: 4.8932 },
	address: 'Dam 1, 1012JS Amsterdam',
}

describe('the address designation of a PDOK result', () => {
	it("reads integriq's bagAddressId and PDOK's own nummeraanduiding_id", () => {
		expect(designationOf(INTEGRIQ_CHOSEN.result)).toBe('0363200000218908')
		expect(designationOf(CHOSEN.result)).toBe('0642200000012345')
	})

	it('names none for a result without one', () => {
		expect(designationOf(null)).toBeNull()
		expect(designationOf({ bagAddressId: '' })).toBeNull()
	})

	it("reads integriq's parcel as well as PDOK's gekoppeld_perceel", () => {
		expect(parcelOf({ parcel: 'ASD02-F-5678' })?.perceelnummer).toBe('5678')
	})
})

describe('the case-location record', () => {
	it('saves an address integriq looked up as a BAG address with its point (dossiq#6052)', () => {
		expect(caseLocationRecord('case-1', INTEGRIQ_CHOSEN)).toEqual({
			case: 'case-1',
			label: 'Dam 1, 1012JS Amsterdam',
			formattedAddress: 'Dam 1, 1012JS Amsterdam',
			latitude: 52.3731,
			longitude: 4.8932,
			addressDesignationId: '0363200000218908',
			parcelId: null,
			source: 'bag',
		})
	})

	it('carries the case, the address, the point and both register references', () => {
		expect(caseLocationRecord('case-1', CHOSEN)).toEqual({
			case: 'case-1',
			label: 'Molenweg 4, 3312KL Zuiddrecht',
			formattedAddress: 'Molenweg 4, 3312KL Zuiddrecht',
			latitude: 51.8,
			longitude: 4.67,
			addressDesignationId: '0642200000012345',
			parcelId: 'ZDR00-K-1234',
			source: 'bag',
		})
	})

	it('saves an address typed in while the search is down as a manual one, without a BAG reference', () => {
		const typed = {
			result: null,
			coordinates: null,
			address: 'Molenweg 4, 3312KL',
			manual: { street: 'Molenweg 4', postcode: '3312KL', city: '' },
		}
		expect(caseLocationRecord('case-1', typed)).toEqual({
			case: 'case-1',
			label: 'Molenweg 4, 3312KL',
			formattedAddress: 'Molenweg 4, 3312KL',
			latitude: null,
			longitude: null,
			addressDesignationId: null,
			parcelId: null,
			source: 'free',
		})
	})
})

describe('CaseLocationDialog', () => {
	it('heads the dialog with the case it adds the location to', async () => {
		const wrapper = await mountDialog()
		await new Promise((resolve) => setTimeout(resolve, 0))
		expect(wrapper.vm.eyebrow).toBe('Kapvergunning Molenweg 4, location')
	})

	it('lets the address be typed in when the PDOK search does not answer', async () => {
		const wrapper = await mountDialog()
		const search = wrapper.find('.search')
		expect(search.attributes('data-fallback')).toBe('true')
		expect(search.attributes('data-title')).toBe(
			'Address search is not available right now',
		)
	})

	it('saves a typed address without asking the registers', async () => {
		const wrapper = await mountDialog()
		await wrapper.vm.onSelect({
			result: null,
			coordinates: null,
			address: 'Molenweg 4, 3312KL',
			manual: { street: 'Molenweg 4', postcode: '3312KL', city: '' },
		})
		const axios = (await import('@nextcloud/axios')).default
		await wrapper.vm.save()
		const [, body] = axios.post.mock.calls.at(-1)
		expect(body.source).toBe('free')
		expect(body.label).toBe('Molenweg 4, 3312KL')
	})

	it('keeps the chosen address in the search field, and clearing it disables saving again (dossiq#6053)', async () => {
		const wrapper = await mountDialog()
		const search = wrapper.findComponent('.search')
		search.vm.$emit('update:modelValue', 'Dam 1, 1012JS Amsterdam')
		await wrapper.vm.onSelect(INTEGRIQ_CHOSEN)
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.search').attributes('data-value')).toBe(
			'Dam 1, 1012JS Amsterdam',
		)
		expect(
			wrapper
				.find('[data-testid="case-location-save"]')
				.attributes('disabled'),
		).toBeUndefined()
		expect(wrapper.find('[data-testid="case-location-bag"]').text()).toContain(
			'0363200000218908',
		)

		search.vm.$emit('update:modelValue', null)
		await wrapper.vm.onSelect(null)
		await wrapper.vm.$nextTick()
		expect(wrapper.find('.search').attributes('data-value')).toBeUndefined()
		expect(
			wrapper
				.find('[data-testid="case-location-save"]')
				.attributes('disabled'),
		).toBeDefined()
	})

	it('will not save before an address is chosen', async () => {
		const wrapper = await mountDialog()
		expect(
			wrapper
				.find('[data-testid="case-location-save"]')
				.attributes('disabled'),
		).toBeDefined()
	})

	it('shows what the registers say and saves one location on the case', async () => {
		const wrapper = await mountDialog()
		await wrapper.vm.onSelect(CHOSEN)
		await wrapper.vm.$nextTick()
		const cadastre = wrapper
			.find('[data-testid="case-location-cadastre"]')
			.text()
		expect(cadastre).toContain('Zuiddrecht K 1234')
		expect(cadastre).toContain('2')
		expect(wrapper.find('[data-testid="case-location-bag"]').text()).toContain(
			'woonfunctie',
		)

		const axios = (await import('@nextcloud/axios')).default
		await wrapper.vm.save()
		const [url, body] = axios.post.mock.calls.at(-1)
		expect(url).toContain('/apps/openregister/api/objects/dossiq/case-location')
		expect(body.case).toBe('case-1')
		expect(body.addressDesignationId).toBe('0642200000012345')
		expect(wrapper.emitted('saved')).toHaveLength(1)
	})

	it('draws a WFS layer as WFS, whatever the case of its stored type', async () => {
		const wrapper = await mountDialog()
		await new Promise((resolve) => setTimeout(resolve))
		wrapper.vm.layers = [
			{
				id: 'w1',
				title: 'Bomen',
				type: 'WFS',
				url: 'https://x',
				layerName: 'b',
			},
		]
		wrapper.vm.shown = ['w1']
		expect(wrapper.vm.activeLayers[0].type).toBe('wfs')
	})

	it('is a registered modal the simple case page opens from Meer', () => {
		const registry = fs.readFileSync(
			path.join(ROOT, 'src', 'registry.js'),
			'utf8',
		)
		expect(registry).toContain('CaseLocationDialog: {')
		const simple = JSON.parse(
			fs.readFileSync(
				path.join(ROOT, 'src', 'menu-layout.simple.json'),
				'utf8',
			),
		)
		const overlay = simple.pages.find((page) => page.id === 'CaseDetail')
		const action = overlay.configAppend.headerActions.find(
			(entry) => entry.id === 'add-location',
		)
		expect(action).toMatchObject({
			type: 'open-modal',
			target: 'CaseLocationDialog',
			group: 'Case',
		})
		expect(action.visibleWhen).toEqual({ field: '@self.archived', op: 'empty' })
	})

	it('swaps the BAG hint and the register cards for a note on the BAG check when the search is down (dossiq#6054)', async () => {
		const wrapper = await mountDialog()
		expect(wrapper.find('[data-testid="case-location-hint"]').exists()).toBe(
			true,
		)
		wrapper.findComponent('.search').vm.$emit('unavailable', true)
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="case-location-hint"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="case-location-bag"]').exists()).toBe(
			false,
		)
		expect(
			wrapper.find('[data-testid="case-location-check-note"]').text(),
		).toContain('BAG check: not run')
		const label = wrapper.find('label.case-location-dialog__description-label')
		expect(label.text()).toContain('Description')
		expect(wrapper.find(`input#${label.attributes('for')}`).exists()).toBe(true)
	})

	it('saves the description typed with a manual address (dossiq#6054)', async () => {
		const wrapper = await mountDialog()
		wrapper.findComponent('.search').vm.$emit('unavailable', true)
		await wrapper.vm.onSelect({
			result: null,
			coordinates: null,
			address: 'Molenweg 4, 4321 AB',
			manual: { street: 'Molenweg 4', postcode: '4321 AB', city: '' },
		})
		await wrapper.vm.$nextTick()
		await wrapper
			.find('[data-testid="case-location-description"]')
			.setValue(' Boom in de achtertuin ')
		const axios = (await import('@nextcloud/axios')).default
		await wrapper.vm.save()
		const [, body] = axios.post.mock.calls.at(-1)
		expect(body.source).toBe('free')
		expect(body.description).toBe('Boom in de achtertuin')
	})

	it('says the address is checked through integriq when the check is on (dossiq#6055)', async () => {
		const wrapper = await mountDialog({ state: 'on', reason: '' })
		await new Promise((resolve) => setTimeout(resolve, 0))
		expect(
			wrapper.find('[data-testid="case-location-check-on"]').text(),
		).toContain('BAG check: on')
		expect(wrapper.find('[data-testid="case-location-checked"]').exists()).toBe(
			false,
		)
		await wrapper.vm.onSelect(CHOSEN)
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="case-location-checked"]').text()).toBe(
			'Checked through integriq',
		)
	})

	it('shows no check badge or pill while the check is off (dossiq#6055)', async () => {
		const wrapper = await mountDialog()
		await new Promise((resolve) => setTimeout(resolve, 0))
		await wrapper.vm.onSelect(CHOSEN)
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="case-location-checked"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="case-location-check-on"]').exists()).toBe(
			false,
		)
	})

	it('says before saving that the check cannot run, and holds a BAG address back (dossiq#6055)', async () => {
		const wrapper = await mountDialog({
			state: 'unavailable',
			reason: 'integriq-not-installed',
		})
		await new Promise((resolve) => setTimeout(resolve, 0))
		await wrapper.vm.onSelect(CHOSEN)
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="case-location-error"]').text()).toContain(
			'integriq has to be updated or installed',
		)
		expect(
			wrapper
				.find('[data-testid="case-location-save"]')
				.attributes('disabled'),
		).toBeDefined()
	})

	it('shows the year built in the BAG card (dossiq#6055)', async () => {
		const wrapper = await mountDialog()
		await wrapper.vm.onSelect({
			...CHOSEN,
			result: { ...CHOSEN.result, bouwjaar: 1964 },
		})
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="case-location-year-built"]').text()).toBe(
			'1964',
		)
	})
})

describe('the year built of an address', () => {
	it('reads the WOZ object first, then the PDOK result', () => {
		expect(yearBuiltOf({ bouwjaar: 1931 }, { bouwjaar: 1964 })).toBe(1931)
		expect(yearBuiltOf(null, { oorspronkelijkBouwjaar: '1964' })).toBe(1964)
		expect(yearBuiltOf({}, {})).toBeNull()
	})
})
