/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every widget a page declares is placed on that page.
 *
 * A widget in `config.widgets` renders only where the page's layout, a tab or
 * a sidebar names its id. A declared but unplaced widget fails quietly: the
 * build passes, the page renders, the widget is simply never there. The live
 * pass of DqInspection (vth-cases-run-end-to-end 4.3) found exactly that: the
 * CaseDetail widget `case-inspection-checklist` (task 3.2) was declared with
 * its `visibleWhen`, but no layout entry named it, so a Toezichtzaak Bouw
 * case showed no inspection panel at all.
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const MANIFEST_PATH = path.resolve(__dirname, '../../src/manifest.json')
const manifest = JSON.parse(fs.readFileSync(MANIFEST_PATH, 'utf8'))

/**
 * Ids of the widgets a page declares that nothing else on the page names.
 *
 * @param {object} page One manifest page.
 * @return {string[]} The unplaced widget ids.
 */
function unplaced(page) {
	const widgets = (page.config && page.config.widgets) || []
	if (!Array.isArray(widgets)) {
		return []
	}
	const text = JSON.stringify(page)
	return widgets
		.map((widget) => widget.id)
		.filter((id) => text.split(`"${id}"`).length - 1 < 2)
}

describe('every declared widget is placed on its page', () => {
	it.each(manifest.pages.map((page) => [page.id, page]))(
		'%s places every widget it declares',
		(_id, page) => {
			expect(unplaced(page)).toEqual([])
		},
	)

	it('CaseDetail places the inspection checklist', () => {
		const page = manifest.pages.find((p) => p.id === 'CaseDetail')
		const placed =
			JSON.stringify(page.config).includes(
				'"widgetId": "case-inspection-checklist"',
			)
			|| JSON.stringify(page.config).includes(
				'"widgetId":"case-inspection-checklist"',
			)
		expect(placed).toBe(true)
	})
})
