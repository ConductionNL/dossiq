// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#5836: the processing deadline and the service target are entered as
 * a number with a unit (CnDurationField), not as an ISO 8601 code, on New case
 * type and on the case type's own Edit form. The stored value stays ISO 8601.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const config = (id) => manifest.pages.find((p) => p.id === id).config

describe('case type durations', () => {
	it.each(['CaseTypes', 'CaseTypeDetail'])(
		'%s edits both durations with the duration widget',
		(id) => {
			const { includeFields, fieldOverrides } = config(id)
			for (const key of ['processingDeadline', 'serviceTarget']) {
				expect(includeFields).toContain(key)
				expect(fieldOverrides[key].widget).toBe('duration')
			}
		},
	)

	it('keeps the New case type order of the two fields', () => {
		const { fieldOverrides } = config('CaseTypes')
		expect(fieldOverrides.processingDeadline.order).toBe(6)
		expect(fieldOverrides.serviceTarget.order).toBe(6.5)
	})
})
