/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Deadline column of Your team's queue shows the deadline as a date the
 * library formats in the reader's locale, and not as the stored ISO string
 * (REQ-MW-CARD-02).
 *
 * @spec openspec/specs/my-work/spec.md#requirement-your-teams-queue-shows-its-deadlines-as-dates-req-mw-card-02
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const cases = manifest.pages.find((page) => page.id === 'Cases').config
const queue = cases.defaultSavedViews.find((view) => view.slug === 'team-queue')

describe("the Deadline column of Your team's queue", () => {
	const column = queue.overrides.columns.find(
		(entry) => typeof entry === 'object' && entry.key === 'deadline',
	)

	it('is declared, with its own label', () => {
		expect(column).toBeDefined()
		expect(column.label).toBe('Deadline')
	})

	it('draws the date widget, so the reader sees a date and not the ISO string', () => {
		expect(column.widget).toBe('date')
	})

	it('words the days left and overdue, so a date stands next to what it means', () => {
		expect(column.widgetProps.due.todayLabel).toBe('Today')
		expect(column.widgetProps.due.overdueLabel.other).toBe(
			'{count} days overdue',
		)
	})
})
