// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * caseTypeRows / caseTypeParts: the collection reads that list a case type's
 * status, role and document types.
 *
 * @spec openspec/specs/workflow-definition-model/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import { caseTypeParts, caseTypeRows } from '../../src/utils/caseTypeRows.js'

describe('caseTypeRows', () => {
	it('reads the first hundred rows of one schema for the case type', async () => {
		const objectStore = { fetchCollection: vi.fn(async () => [{ id: 'r1' }]) }
		expect(
			await caseTypeRows(objectStore, {
				schema: 'roleType',
				caseTypeId: 'ct1',
			}),
		).toEqual([{ id: 'r1' }])
		expect(objectStore.fetchCollection).toHaveBeenCalledWith('roleType', {
			caseType: 'ct1',
			_limit: 100,
		})
	})

	it('answers an empty list when the store returns nothing', async () => {
		const objectStore = { fetchCollection: vi.fn(async () => null) }
		expect(
			await caseTypeRows(objectStore, {
				schema: 'roleType',
				caseTypeId: 'ct1',
			}),
		).toEqual([])
	})

	it('lists status, role and document types in that order', async () => {
		const objectStore = {
			fetchCollection: vi.fn(async (schema) => [{ schema }]),
		}
		expect(await caseTypeParts(objectStore, 'ct1')).toEqual([
			[{ schema: 'statusType' }],
			[{ schema: 'roleType' }],
			[{ schema: 'documentType' }],
		])
		expect(
			objectStore.fetchCollection.mock.calls.map(
				([, query]) => query.caseType,
			),
		).toEqual(['ct1', 'ct1', 'ct1'])
	})
})
