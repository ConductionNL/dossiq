/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard header as board DqDashboard draws it (REQ-DASH-007, amended
 * 11 Dec 2026): one primary New case button, no New task button.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-req-dash-007-quick-actions-mvp
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const dashboard = manifest.pages.find((entry) => entry.id === 'Dashboard').config

describe('the Dashboard quick actions', () => {
	it('DASH-007a/c: New case is the one primary header action', () => {
		const primary = dashboard.headerActions.filter(
			(action) => action.variant === 'primary',
		)
		expect(primary.map((action) => action.id)).toEqual(['new-case'])
	})

	it('DASH-007b: the header offers no task creation', () => {
		const text = JSON.stringify(dashboard.headerActions).toLowerCase()
		expect(text).not.toMatch(/new task|nieuwe taak|"schema":"task"/)
	})
})
