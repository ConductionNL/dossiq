/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Cases page's `reassign` bulk action is declared, not hand-mounted: the
 * manifest names `handler: "open-modal"` with a registry target, and that
 * target is a `kind: "modal"` registry entry, which is the only kind
 * CnAppRoot's cnOpenModal will mount. A target of any other kind, or a
 * missing one, would ship a bulk action that does nothing when clicked.
 *
 * @spec openspec/changes/reassignment-is-a-bulk-action/specs/reassignment-bulk-action/spec.md#requirement-req-rba-004-reassignment-is-reachable-from-the-cases
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

// Read as text: importing registry.js / customComponents.js pulls in every
// page component and @nextcloud/vue, which needs a browser to load.
const MANIFEST_PATH = path.resolve(__dirname, '../../src/manifest.json')
const REGISTRY_PATH = path.resolve(__dirname, '../../src/registry.js')
const CUSTOM_COMPONENTS_PATH = path.resolve(__dirname, '../../src/customComponents.js')
const source = (filePath) => fs.readFileSync(filePath, 'utf8')

const reassignEntry = () => {
	const manifest = JSON.parse(fs.readFileSync(MANIFEST_PATH, 'utf8'))
	const pages = manifest.pages.filter((page) => Array.isArray(page.config?.bulkActions))
	for (const page of pages) {
		const entry = page.config.bulkActions.find((action) => action.id === 'reassign')
		if (entry) {
			return { page, entry }
		}
	}
	return null
}

describe('reassign bulk action', () => {
	it('is declared on the Cases page as an open-modal action', () => {
		const found = reassignEntry()
		expect(found).not.toBeNull()
		expect(found.page.config.schema).toBe('case')
		expect(found.entry.handler).toBe('open-modal')
		expect(found.entry.target).toBe('ReassignSelectionDialog')
	})

	it('does not pin selectedIds itself, so the live selection reaches the dialog', () => {
		const { entry } = reassignEntry()
		expect(Object.hasOwn(entry.props ?? {}, 'selectedIds')).toBe(false)
	})

	it('targets a registry entry of kind modal', () => {
		const { entry } = reassignEntry()
		const block = source(REGISTRY_PATH).match(
			new RegExp(`\\n\\t${entry.target}: \\{([^}]*)\\}`),
		)
		expect(block).not.toBeNull()
		expect(block[1]).toMatch(/kind: 'modal'/)
		expect(block[1]).toMatch(new RegExp(`component: ${entry.target},`))
		expect(source(REGISTRY_PATH)).toMatch(
			new RegExp(`import ${entry.target} from './dialogs/${entry.target}.vue'`),
		)
	})

	it('is no longer a hand-mounted function handler in customComponents', () => {
		const text = source(CUSTOM_COMPONENTS_PATH)
		expect(text).not.toMatch(/reassignSelection/)
		expect(text).not.toMatch(/createApp\(/)
	})
})
