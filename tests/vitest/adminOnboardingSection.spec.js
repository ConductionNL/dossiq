/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tenant onboarding is a section of the administration surface, not a page
 * or a menu entry of its own.
 *
 * @spec openspec/specs/admin-settings-surface/spec.md#requirement-tenant-onboarding-is-an-administration-section-not-a-page
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '../../src')

/**
 * Every JSON file under a directory, recursively.
 *
 * @param {string} dir Directory to walk.
 * @return {string[]} Absolute file paths.
 */
function jsonFiles(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return entry.name === 'node_modules' ? [] : jsonFiles(full)
		}
		return entry.name.endsWith('.json') ? [full] : []
	})
}

describe('tenant onboarding is an administration section', () => {
	it('the administration view mounts the onboarding tab', () => {
		const admin = fs.readFileSync(
			path.join(SRC, 'views/settings/AdminRoot.vue'),
			'utf8',
		)
		expect(admin).toMatch(/<TenantOnboardingTab\b/)
	})

	it('no manifest page or menu entry routes to /tenant-onboarding', () => {
		const offenders = jsonFiles(SRC).filter((file) =>
			/["']\/?tenant-onboarding["']/.test(fs.readFileSync(file, 'utf8')),
		)
		expect(offenders).toEqual([])
	})
})
