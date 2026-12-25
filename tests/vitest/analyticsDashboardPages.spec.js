/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The three analytics pages run on the library's dashboard page type: each is
 * `type: "dashboard"` with two or more widgets and no custom component.
 *
 * @spec openspec/specs/analytics-dashboard-surface/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)

describe('the three analytics pages share one render path', () => {
	for (const id of [
		'TermijnDashboard',
		'Doorlooptijd',
		'ProcessMiningDashboard',
	]) {
		it(`${id} is a dashboard of several widgets and no custom component`, () => {
			const page = manifest.pages.find((entry) => entry.id === id)
			expect(page).toBeTruthy()
			expect(page.type).toBe('dashboard')
			expect(page.config.widgets.length).toBeGreaterThanOrEqual(2)
			expect(page.type).not.toBe('custom')
			expect(page.component).toBeUndefined()
		})
	}
})
