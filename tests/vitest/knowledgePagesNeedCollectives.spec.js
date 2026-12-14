/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ case-knowledge-base "No Collectives, no page list": without Collectives
 * the linked-pages section is not drawn at all. nextcloud-vue draws a set-up
 * card ("... needs the Collectives app") for an integration whose app is
 * absent, so the section itself declares the app it needs.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

/**
 * Every widget definition in the manifest, however deeply nested.
 *
 * @param {*} node A manifest node.
 * @param {Array<object>} found The definitions found so far.
 * @return {Array<object>} The definitions.
 */
function widgets(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => widgets(child, found))
	} else if (node && typeof node === 'object') {
		if (typeof node.id === 'string' && typeof node.type === 'string') {
			found.push(node)
		}
		Object.values(node).forEach((child) => widgets(child, found))
	}
	return found
}

describe('the pages linked to a case', () => {
	it('are drawn only where Collectives is installed', () => {
		const pages = widgets(manifest).filter(
			(widget) => widget.id === 'case-knowledge-pages',
		)
		expect(pages.length).toBeGreaterThan(0)
		for (const widget of pages) {
			expect(widget.visibleWhen).toEqual({ appInstalled: 'collectives' })
		}
	})
})
