/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Contracts page lists a contract that waits on a renewal or termination
 * decision under the chip "Decision needed" and says that decidiq takes
 * those decisions.
 *
 * @spec openspec/specs/domain-lists/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const fragment = read('src/manifest.d/70-privacy-and-procurement.json')
const contracts = fragment.pages.find((page) => page.id === 'Contracts').config
const nl = read('l10n/source/nl.json')
const nlCatalogue = nl.translations ?? nl

describe('the Contracts page', () => {
	const chip = contracts.quickFilters.find(
		(entry) => entry.label === 'Decision needed',
	)

	it('has a Decision needed chip that selects both pending decision statuses', () => {
		expect(contracts.schema).toBe('supplierContract')
		expect(chip.filter).toEqual({
			status: ['renewal-decision', 'termination-decision'],
		})
	})

	it('selects a contract with status renewal-decision, and no active one', () => {
		const contractsList = [
			{ id: 1, status: 'renewal-decision' },
			{ id: 2, status: 'active' },
			{ id: 3, status: 'ending' },
		]
		const picked = contractsList.filter((contract) =>
			chip.filter.status.includes(contract.status),
		)
		expect(picked.map((contract) => contract.id)).toEqual([1])
	})

	it('names the chip "Besluit nodig" in Dutch', () => {
		expect(nlCatalogue['Decision needed']).toBe('Besluit nodig')
	})

	it('says that renewing and ending are decisions dossiq asks decidiq for', () => {
		expect(contracts.notice.text).toMatch(/Renewing and terminating are decisions/)
		expect(contracts.notice.text).toMatch(/dossiq asks decidiq/)
	})

	it('marks a contract as waiting only through the decision request', () => {
		const request = contracts.actions.find(
			(action) => action.id === 'contract-request-renewal',
		)
		expect(request.url).toContain('/decision-request')
		expect(request.visibleWhen.appInstalled).toBe('decidiq')
		expect(request.visibleWhen.value).toEqual(['active', 'ending'])
	})
})
