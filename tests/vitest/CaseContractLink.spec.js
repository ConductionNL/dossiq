// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/case-contract-link/specs/case-management/spec.md
 */

import axios from '@nextcloud/axios'
import { flushPromises, shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'

const mockGet = axios.get

const { default: CaseContractLink } =
	await import('../../src/components/case/CaseContractLink.vue')

describe('CaseContractLink', () => {
	beforeEach(() => mockGet.mockReset())

	it('shows Open in <source> for a contract with an originUrl', async () => {
		mockGet.mockResolvedValue({
			data: {
				results: [
					{
						originUrl: 'https://jira.example/browse/A-1',
						source: { name: 'Jira' },
					},
				],
			},
		})
		const wrapper = shallowMount(CaseContractLink, {
			propsData: { objectId: 'case-1' },
		})
		await flushPromises()
		const anchor = wrapper.find('[data-testid="case-contract-link-anchor"]')
		expect(mockGet).toHaveBeenCalledWith(
			'/index.php/apps/integriq/api/contracts/links/case-1',
		)
		expect(anchor.attributes('href')).toBe('https://jira.example/browse/A-1')
		expect(anchor.text()).toBe('Open in Jira')
	})

	it('renders nothing for a case without a link', async () => {
		mockGet.mockResolvedValue({ data: { results: [{ originUrl: '' }] } })
		const wrapper = shallowMount(CaseContractLink, {
			propsData: { objectId: 'case-2' },
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="case-contract-link"]').exists()).toBe(
			false,
		)
	})

	it('ignores a non-web address', async () => {
		mockGet.mockResolvedValue({
			data: { results: [{ originUrl: 'javascript:alert(1)' }] },
		})
		const wrapper = shallowMount(CaseContractLink, {
			propsData: { objectId: 'case-4' },
		})
		await flushPromises()
		expect(wrapper.find('a').exists()).toBe(false)
	})
})

describe('readCaseLinks', () => {
	beforeEach(() => mockGet.mockReset())

	it('reads no link from an answer without a results list', async () => {
		mockGet.mockResolvedValue({ data: { error: 'There is no such record.' } })
		const { readCaseLinks } =
			await import('../../src/services/contractLinksApi.js')
		expect(await readCaseLinks('case-3')).toEqual([])
	})
})
