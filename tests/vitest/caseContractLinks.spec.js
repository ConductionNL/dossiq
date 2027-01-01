// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case page shows where the case lives outside ("Open in Jira (CON-1845)")
 * from integriq's contracts, through the `dossiq-contract-links` leaf in the
 * Linked card. A case without a contract adds nothing to the card, and
 * without integriq the leaf is not registered, so nothing is requested.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-without-a-contract-shows-no-link
 */

import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const mockGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a) },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (u, params = {}) =>
		u.replace(/\{(\w+)\}/g, (m, k) => (k in params ? String(params[k]) : m)),
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))

const {
	CONTRACT_LINKS_LEAF,
	contractLinkRows,
	contractLinksLeaf,
	mountContractLinks,
	registerContractLinksLeaf,
	unmountContractLinks,
} = await import('../../src/integrations/contractLinks.js')

const ROOT = path.resolve(__dirname, '../..')
function readJson(file) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, 'src', file), 'utf8'))
}

const JIRA = {
	direction: 'inbound',
	externalId: '10042',
	synchronization: { id: 's1', name: 'Jira issues' },
	source: { id: 'src1', name: 'Jira Cloud' },
	originId: '10042',
	originKey: 'CON-1845',
	originUrl: 'https://conduction.atlassian.net/browse/CON-1845',
}

const GITHUB = {
	direction: 'outbound',
	externalId: '412',
	synchronization: { id: 's2', name: 'Publish cases to GitHub' },
	source: { id: null, name: null },
	originId: 'case-uuid',
	originKey: null,
	originUrl: 'https://github.com/ConductionNL/dossiq/issues/412',
}

/**
 * Collect every Linked card's leaves in a page tree.
 *
 * @param {object} node A manifest or layout node.
 * @param {Array} out The leaves found.
 * @return {Array} The leaves.
 */
function linkedLeaves(node, out = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => linkedLeaves(child, out))
	} else if (node && typeof node === 'object') {
		if (node.type === 'linked' && Array.isArray(node.content?.leaves)) {
			out.push(node.content.leaves)
		}
		Object.values(node).forEach((child) => linkedLeaves(child, out))
	}
	return out
}

describe('contract link rows', () => {
	it('labels a link with its system and key and links to its address', () => {
		expect(contractLinkRows([JIRA])).toEqual([
			{
				label: 'Open in Jira Cloud (CON-1845)',
				href: JIRA.originUrl,
				icon: 'OpenInNew',
			},
		])
	})

	it('falls back to the synchronization name and the external id', () => {
		expect(contractLinkRows([GITHUB])[0].label).toBe(
			'Open in Publish cases to GitHub (412)',
		)
	})

	it('falls back to the address host without a name, and drops the key part without a key', () => {
		const rows = contractLinkRows([
			{ originUrl: 'https://github.com/x/y/issues/1' },
		])
		expect(rows[0].label).toBe('Open in github.com')
	})

	it('leaves out a link without an http(s) address', () => {
		expect(
			contractLinkRows([
				{ ...JIRA, originUrl: null },
				{ ...JIRA, originUrl: 'javascript:alert(1)' },
			]),
		).toEqual([])
		expect(contractLinkRows(null)).toEqual([])
	})
})

describe('the contract links leaf', () => {
	beforeEach(() => {
		mockGet.mockReset()
	})

	it('reads the case links from integriq and reports one row per link', async () => {
		mockGet.mockResolvedValue({ data: { results: [JIRA, GITHUB] } })
		const onSummary = vi.fn()
		await mountContractLinks({}, { objectId: 'case-uuid', onSummary })
		expect(mockGet).toHaveBeenCalledWith(
			'/apps/integriq/api/contracts/links/case-uuid',
		)
		expect(onSummary).toHaveBeenCalledWith({
			count: 2,
			noun: '',
			rows: [
				{
					label: 'Open in Jira Cloud (CON-1845)',
					href: JIRA.originUrl,
					icon: 'OpenInNew',
				},
				{
					label: 'Open in Publish cases to GitHub (412)',
					href: GITHUB.originUrl,
					icon: 'OpenInNew',
				},
			],
		})
	})

	it('reports an empty summary without a noun for a case no contract links, or a failed read', async () => {
		mockGet.mockResolvedValueOnce({ data: { results: [] } })
		const onSummary = vi.fn()
		await mountContractLinks({}, { objectId: 'case-uuid', onSummary })
		mockGet.mockRejectedValueOnce(new Error('404'))
		await mountContractLinks({}, { objectId: 'case-uuid', onSummary })
		expect(onSummary).toHaveBeenNthCalledWith(1, {
			count: 0,
			noun: '',
			rows: [],
		})
		expect(onSummary).toHaveBeenNthCalledWith(2, {
			count: 0,
			noun: '',
			rows: [],
		})
	})

	it('does not report after an unmount', async () => {
		let resolve
		mockGet.mockReturnValue(
			new Promise((r) => {
				resolve = r
			}),
		)
		const el = {}
		const onSummary = vi.fn()
		const mounted = mountContractLinks(el, { objectId: 'case-uuid', onSummary })
		unmountContractLinks(el)
		resolve({ data: { results: [JIRA] } })
		await mounted
		expect(onSummary).not.toHaveBeenCalled()
	})

	it('reads nothing without a case id', async () => {
		await mountContractLinks({}, { objectId: '', onSummary: vi.fn() })
		expect(mockGet).not.toHaveBeenCalled()
	})

	it('is a mount-mode leaf without a card of its own', () => {
		expect(contractLinksLeaf()).toMatchObject({
			id: CONTRACT_LINKS_LEAF,
			renderMode: 'mount',
			chrome: 'card',
		})
	})

	it('declares the id and mount pair the parity check reads, and the server half names', () => {
		const leaf = contractLinksLeaf()
		expect(leaf.id).toBe('dossiq-contract-links')
		expect(leaf.requiredApp).toBe('integriq')
		expect(leaf.mount).toBe(mountContractLinks)
		expect(leaf.unmount).toBe(unmountContractLinks)
	})

	it('is registered only when integriq is installed', () => {
		const register = vi.fn()
		expect(registerContractLinksLeaf(register, { dossiq: '/apps/dossiq' })).toBe(
			false,
		)
		expect(register).not.toHaveBeenCalled()
		expect(
			registerContractLinksLeaf(register, { integriq: '/apps/integriq' }),
		).toBe(true)
		expect(register).toHaveBeenCalledWith(
			expect.objectContaining({ id: CONTRACT_LINKS_LEAF }),
		)
	})
})

describe('the case page places the leaf', () => {
	it('in the Linked card of both structure profiles', () => {
		for (const file of ['manifest.json', 'menu-layout.simple.json']) {
			const leaves = linkedLeaves(readJson(file))
			expect(
				leaves.some((list) => list.includes(CONTRACT_LINKS_LEAF)),
				file,
			).toBe(true)
		}
	})
})

describe('the Linked card with the leaf', () => {
	/**
	 * Mount nextcloud-vue's Linked card over the leaf alone.
	 *
	 * @return {Promise<object>} The mounted card.
	 */
	async function mountCard() {
		const { mount, flushPromises } = await import('@vue/test-utils')
		const { default: CnLinkedWidget } =
			await import('@conduction/nextcloud-vue/src/components/CnLinkedWidget/CnLinkedWidget.vue')
		const { integrations } =
			await import('@conduction/nextcloud-vue/src/integrations/registry.js')
		if (integrations.has(CONTRACT_LINKS_LEAF) === false) {
			integrations.register(contractLinksLeaf())
		}
		const card = mount(CnLinkedWidget, {
			props: {
				content: { leaves: [CONTRACT_LINKS_LEAF] },
				objectId: 'case-uuid',
				register: 'dossiq',
				schema: 'case',
			},
		})
		for (let i = 0; i < 5; i++) {
			await flushPromises()
		}
		return card
	}

	beforeEach(() => {
		mockGet.mockReset()
	})

	it('shows "Open in <system>" linking to the contract address', async () => {
		mockGet.mockResolvedValue({ data: { results: [JIRA] } })
		const card = await mountCard()
		const link = card.find('[data-testid="cn-linked-row"] a')
		expect(link.attributes('href')).toBe(JIRA.originUrl)
		expect(link.text()).toBe('Open in Jira Cloud (CON-1845)')
	})

	it('shows no row and no empty line for a case without a contract', async () => {
		mockGet.mockResolvedValue({ data: { results: [] } })
		const card = await mountCard()
		expect(card.findAll('[data-testid="cn-linked-row"]')).toHaveLength(0)
		expect(card.find('[data-testid="cn-linked-empty"]').exists()).toBe(false)
	})
})
