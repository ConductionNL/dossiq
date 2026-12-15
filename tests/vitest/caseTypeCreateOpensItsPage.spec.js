/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type created from the list's New case type dialog opens its own
 * page, where the admin adds its statuses and other type definitions.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-create-case-type-mvp
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const pages = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).pages

describe('case type create', () => {
	it("opens the new case type's page", () => {
		const list = pages.find((page) => page.id === 'CaseTypes').config
		expect(list.createSuccessRoute).toBe('CaseTypeDetail')
		const detail = pages.find((page) => page.id === 'CaseTypeDetail')
		expect(detail.route).toBe('/settings/case-types/:id')
	})
})
