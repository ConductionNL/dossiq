// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Pick list card beside the case type's Fields tab (board DqCaseTypeFields,
 * "Bron van de opties: Eigen lijst | Begrippenlijst"), drawn by nextcloud-vue's
 * field list with this app's own card configuration.
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
const mockPatch = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...a) => mockGet(...a),
		patch: (...a) => mockPatch(...a),
		post: vi.fn(),
	},
}))
vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (url) => `/index.php${url}`,
}))

const { default: CnFieldListWidget } =
	await import('@conduction/nextcloud-vue/src/components/CnFieldListWidget/CnFieldListWidget.vue')

const layout = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../src/menu-layout.simple.json'),
		'utf8',
	),
)

/**
 * Find the card by id anywhere in the layout.
 *
 * @param {unknown} node A layout node.
 * @return {object|null} The card.
 */
function findCard(node) {
	if (Array.isArray(node)) {
		for (const item of node) {
			const found = findCard(item)
			if (found) {
				return found
			}
		}
		return null
	}
	if (node && typeof node === 'object') {
		if (node.id === 'side-case-type-choice-list') {
			return node
		}
		return findCard(Object.values(node))
	}
	return null
}

const card = findCard(layout)
const SCHEME = 'https://example.org/schemes/bouwwerken'

function mountCard(objectData) {
	return mount(CnFieldListWidget, {
		props: {
			content: card.content,
			objectData,
			objectId: objectData.id,
			register: 'dossiq',
			schema: 'propertyDefinition',
		},
		global: {
			provide: { cnTranslate: (key) => key },
			stubs: {
				NcSelect: {
					props: ['modelValue'],
					template:
						'<div class="scheme">{{ modelValue && modelValue.label }}</div>',
				},
			},
		},
	})
}

beforeEach(() => {
	mockGet.mockReset()
	mockPatch.mockReset()
	mockGet.mockImplementation((url) =>
		Promise.resolve({
			data: url.includes('/vocabulary/options')
				? {
						results: [
							{
								value: `${SCHEME}/won`,
								label: 'Woning',
								notation: 'WON',
							},
							{
								value: `${SCHEME}/bij`,
								label: 'Bijgebouw',
								notation: 'BIJ',
							},
						],
					}
				: { results: [{ uri: SCHEME, title: 'Bouwwerken' }] },
		}),
	)
	mockPatch.mockImplementation((url, body) =>
		Promise.resolve({ data: { id: 'f-1', ...body } }),
	)
})

describe('the Pick list card takes its options from a concept scheme (DqCaseTypeFields)', () => {
	it('lists the scheme\'s concepts for a field bound to a scheme, not "no options yet"', async () => {
		const w = mountCard({
			id: 'f-1',
			name: 'soortBouwwerk',
			enumValues: [],
			conceptScheme: SCHEME,
		})
		await flushPromises()
		expect(w.text()).not.toContain('This field has no options yet')
		expect(
			w.findAll('.cn-field-list-source__label').map((n) => n.text()),
		).toEqual(['Woning', 'Bijgebouw'])
		expect(w.find('.scheme').text()).toBe('Bouwwerken')
		expect(mockGet).toHaveBeenCalledWith(
			expect.stringContaining(
				'/apps/openregister/api/vocabulary/options?scheme=',
			),
		)
	})

	it('saves the scheme a field gets with one PATCH of conceptScheme', async () => {
		const w = mountCard({
			id: 'f-1',
			name: 'soortBouwwerk',
			enumValues: ['Woning'],
		})
		const toggle = w.findAll('.cn-segmented-control__option')
		expect(toggle.map((b) => b.text())).toEqual(['Own list', 'Concept list'])
		await toggle[1].trigger('click')
		await flushPromises()
		w.findComponent({ name: 'CnFieldListOptionSource' }).vm.choose({
			value: SCHEME,
		})
		await flushPromises()
		expect(mockPatch).toHaveBeenCalledTimes(1)
		expect(mockPatch).toHaveBeenCalledWith(
			expect.stringContaining('/objects/dossiq/propertyDefinition/f-1'),
			{ conceptScheme: SCHEME },
		)
	})
})
