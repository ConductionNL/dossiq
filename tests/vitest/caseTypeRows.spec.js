/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's rows are read per schema, at most a hundred, and an empty
 * answer is an empty list.
 *
 * @spec openspec/specs/workflow-definition-model/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import { caseTypeParts, caseTypeRows } from '../../src/utils/caseTypeRows.js'

describe('caseTypeRows', () => {
	it('asks the store for the schema, scoped to the case type, at most a hundred', async () => {
		const objectStore = {
			fetchCollection: vi.fn().mockResolvedValue([{ id: 's1' }]),
		}

		expect(await caseTypeRows(objectStore, 'statusType', 'ct-1')).toEqual([
			{ id: 's1' },
		])
		expect(objectStore.fetchCollection).toHaveBeenCalledWith('statusType', {
			caseType: 'ct-1',
			_limit: 100,
		})
	})

	it('answers an empty list when the store answers nothing', async () => {
		const objectStore = { fetchCollection: vi.fn().mockResolvedValue(null) }

		expect(await caseTypeRows(objectStore, 'roleType', 'ct-1')).toEqual([])
	})

	it('reads the status, role and document types, in that order', async () => {
		const objectStore = {
			fetchCollection: vi.fn(async (schema) => [{ schema }]),
		}

		expect(await caseTypeParts(objectStore, 'ct-2')).toEqual([
			[{ schema: 'statusType' }],
			[{ schema: 'roleType' }],
			[{ schema: 'documentType' }],
		])
		expect(
			objectStore.fetchCollection.mock.calls.map((call) => call[0]),
		).toEqual(['statusType', 'roleType', 'documentType'])
	})
})
