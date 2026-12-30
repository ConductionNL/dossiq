/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqCase: the case page names its status once. The simple profile draws it as
 * the status pill above the title; the base page's `status` header chip would
 * repeat it after the case number, so the simple profile takes that chip out
 * and keeps the step chip a type with stepProgress shows. The full profile has
 * no pills and keeps the chip (REQ-CT-19).
 *
 * @spec openspec/specs/case-types/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
function caseDetail(file) {
	return buildProfiledManifest(
		buildManifest,
		readJson('src', 'manifest.json'),
		fragments,
		file,
	).pages.find((page) => page.id === 'CaseDetail')
}

describe('the case page names its status once', () => {
	it('shows the status as the pill in the simple profile, not again as a chip', () => {
		const page = caseDetail(readJson('src', 'menu-layout.simple.json'))
		expect(page.config.statusPill.field).toBe('status')
		const keys = page.config.headerFields.map((field) => field.key)
		expect(keys).not.toContain('status')
		expect(keys).toContain('step')
	})

	it('keeps the status chip in the full profile, which draws no pills', () => {
		const page = caseDetail(null)
		expect(page.config.statusPill ?? null).toBeNull()
		expect(page.config.headerFields.map((field) => field.key)).toContain(
			'status',
		)
	})
})
