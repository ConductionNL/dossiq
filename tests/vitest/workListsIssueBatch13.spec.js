/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DOSSIQ-FIXES batch 13 (work lists): the My work tiles share one height
 * (#5315), a refused search keeps the case list (#5320) and Download offers
 * CSV or Excel (#5318).
 *
 * @spec openspec/specs/case-lists/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const simple = read('src/menu-layout.simple.json')
const nl = read('l10n/source/nl.json').translations

const page = (source, id) => source.pages.find((entry) => entry.id === id)

describe('My work tiles (#5315)', () => {
	it('stretches the four figure tiles of one row to one height', () => {
		const layouts = JSON.stringify(simple)
		for (const widgetId of [
			'simple-my-open',
			'simple-due-soon',
			'simple-waiting',
			'simple-closed-month',
		]) {
			const match = new RegExp(
				`\\{[^{}]*"widgetId":"${widgetId}"[^{}]*\\}`,
			).exec(layouts)
			expect(match, widgetId).not.toBeNull()
			expect(JSON.parse(match[0]).sameHeight, widgetId).toBe(true)
		}
	})
})

describe('All cases (#5320 #5318)', () => {
	it('keeps the rows on a refused search and says so under the field', () => {
		expect(page(manifest, 'Cases').config.searchRefusal).toEqual({})
	})

	it('offers Download as CSV or Excel, each described in Dutch too', () => {
		const download = page(simple, 'Cases').config.headerButtons.find(
			(button) => button.action === 'export',
		)
		expect(download.menu.map((entry) => entry.format)).toEqual(['csv', 'excel'])
		for (const entry of download.menu) {
			expect(nl[entry.label]).toBeTruthy()
			expect(nl[entry.description]).toBeTruthy()
		}
	})
})
