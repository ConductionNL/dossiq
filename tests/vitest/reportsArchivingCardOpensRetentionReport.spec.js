/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Reports page's Archiving card opens the retention report, which is a
 * report page with no menu entry of its own (ADR-112: a card or a menu entry,
 * not both).
 *
 * @spec openspec/specs/retention-report/spec.md#requirement-the-archiving-card-opens-the-retention-report
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const reports = manifest.pages.find((page) => page.id === 'Reports')
const card = reports.config.cards.find((entry) => entry.id === 'Archiving')
const fragment = read('src/manifest.d/99-retention-report.json')

function menuRoutes(entries) {
	return entries.flatMap((entry) => [
		entry.route,
		...menuRoutes(entry.children || []),
	])
}

describe('the Archiving report card', () => {
	it('opens the retention report page', () => {
		expect(card.route).toBe('RetentionReport')
		expect(card.requiresApp).toBeUndefined()
		expect(card.missingText).toBeUndefined()
		expect(fragment.pages.map((page) => page.id)).toContain('RetentionReport')
	})

	it('is the only way in: the page has no menu entry', () => {
		expect(menuRoutes(manifest.menu)).not.toContain('RetentionReport')
	})

	it('reads every figure from the retention report endpoint', () => {
		const widgets = fragment.pages[0].config.widgets
		for (const widget of widgets) {
			expect(widget.content.endpointSource.url).toBe(
				'/apps/dossiq/api/reports/retention',
			)
		}
	})
})
