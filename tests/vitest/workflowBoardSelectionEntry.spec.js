/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The workflow board is the Cases page in its board view, so the selection
 * rules a handler meets there (a selection holds one column) belong to the
 * library's board and are not run here. This asserts the part dossiq owns:
 * the menu entry that opens it and the Cases page it opens.
 *
 * @spec openspec/specs/case-bulk-status-transition/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

describe('the workflow board entry', () => {
	it('opens the Cases page in its board view', () => {
		const entry = manifest.menu.find((item) => item.id === 'WorkflowBoard')

		expect(entry, 'the menu entry is declared').toBeTruthy()
		expect(entry.route).toBe('Cases')
		expect(entry.query).toEqual({ _view: 'board' })
		expect(manifest.pages.some((page) => page.id === 'Cases')).toBe(true)
	})
})
