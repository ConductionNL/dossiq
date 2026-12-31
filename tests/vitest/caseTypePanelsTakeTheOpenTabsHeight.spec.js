/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dossiq#6399: on a case type's page in the simple structure the tabs block
 * was always 24 grid rows (1920px), whatever the open tab held. At 1024px,
 * where the side cards go under the tabs, that left blank page above them
 * (Fields: the choice-list card sat 560px lower than its tab's last card,
 * measured live), and a tab taller than 1920px was cut off. The tabs' grid
 * item now takes the open tab's height (`sizeToContent`, nextcloud-vue
 * CnDashboardGrid); its `gridHeight` stays as the first paint's guess.
 *
 * @spec openspec/specs/case-type-side-cards-per-tab/spec.md#requirement-the-case-type-side-column-follows-the-open-tab
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

function read(file) {
	return JSON.parse(
		fs.readFileSync(path.resolve(__dirname, '../..', file), 'utf8'),
	)
}

/**
 * The layout item of the case type page's tabs in the simple structure.
 *
 * @return {object} The layout item.
 */
function panelsItem() {
	return read('src/menu-layout.simple.json')
		.pages.find((page) => page.id === 'CaseTypeDetail')
		.config.layout.find((item) => item.widgetId === 'case-type-panels')
}

describe("the case type page's tabs in the simple structure", () => {
	it("take the open tab's height", () => {
		expect(panelsItem().sizeToContent).toBe(true)
	})

	it('keep the full width and their first guess at the height', () => {
		expect(panelsItem().gridWidth).toBe(12)
		expect(panelsItem().gridHeight).toBe(24)
	})
})
