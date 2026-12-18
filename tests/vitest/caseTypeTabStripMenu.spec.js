// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#6339: the case type page hides the help links in its More menu, and
 * the tab strip's own Actions menu follows the same choice: the overflow tabs
 * and the open panel's items, without Refresh, Request a feature,
 * Documentation and Report a bug.
 *
 * @spec openspec/specs/case-type-header-actions/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const layout = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'menu-layout.simple.json'), 'utf8'),
)
const page = layout.pages.find((entry) => entry.id === 'CaseTypeDetail')

/**
 * Find the case type's tab strip wherever the page declares its widgets.
 *
 * @return {object} The tabs widget.
 */
function tabStrip() {
	let found = null
	const walk = (node) => {
		if (found || !node || typeof node !== 'object') {
			return
		}
		if (node.id === 'case-type-panels' && node.type === 'tabs') {
			found = node
			return
		}
		Object.values(node).forEach(walk)
	}
	walk(page)
	return found
}

describe('the case type tab strip menu', () => {
	it('drops Refresh and the help links, like the page does', () => {
		expect(page.config.actionsMenu.showHelpLinks).toBe(false)
		const { content } = tabStrip()
		for (const key of [
			'showRefresh',
			'showRequestFeature',
			'showDocumentation',
			'showReportBug',
		]) {
			expect(content[key], key).toBe(false)
		}
		expect(content.showActions).not.toBe(false)
	})
})
