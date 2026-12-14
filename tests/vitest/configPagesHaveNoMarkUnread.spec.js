/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A configuration record has no unread state, so its detail page's More menu
 * offers no "Mark as unread" (dossiq #6338): every detail page under
 * /settings turns it off, in the full manifest and in the simple profile.
 *
 * @spec openspec/specs/case-type-header-actions/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const simple = fs.readFileSync(
	path.join(ROOT, 'src/menu-layout.simple.json'),
	'utf8',
)

const settingsDetailPages = manifest.pages.filter(
	(page) => page.type === 'detail' && String(page.route).startsWith('/settings'),
)

describe('configuration detail pages', () => {
	it('exist', () => {
		expect(settingsDetailPages.map((page) => page.id)).toContain(
			'CaseTypeDetail',
		)
	})

	it.each(settingsDetailPages.map((page) => [page.id, page]))(
		'%s offers no Mark as unread',
		(_id, page) => {
			expect(page.config.actionsMenu?.showMarkUnread).toBe(false)
		},
	)

	it("keeps it off in the simple profile's case type More menu", () => {
		const at = simple.indexOf('"tabsLabel": "Case type parts"')
		const menu = simple.slice(simple.lastIndexOf('"actionsMenu"', at), at)
		expect(menu).toContain('"showMarkUnread": false')
	})
})
