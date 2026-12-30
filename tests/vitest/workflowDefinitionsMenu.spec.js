/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The settings menu offers Flows once and no longer names Workflow
 * definitions, while the definitions page itself stays reachable by its URL.
 *
 * The menu is read the way src/main.js builds it: the base manifest plus every
 * fragment in src/manifest.d/, children included.
 *
 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

/**
 * Read a JSON file of the repository.
 *
 * @param {string} relative Repository-relative path.
 * @return {object} The parsed file.
 */
function readJson(relative) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, relative), 'utf8'))
}

/**
 * The base manifest and every fragment, in file order.
 *
 * @return {object[]} The manifests.
 */
function manifests() {
	const dir = path.join(ROOT, 'src', 'manifest.d')
	const fragments = fs
		.readdirSync(dir)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => readJson(`src/manifest.d/${name}`))
	return [readJson('src/manifest.json'), ...fragments]
}

/**
 * Every menu entry of the base manifest and its fragments, children included.
 *
 * @return {object[]} The entries.
 */
function menuEntries() {
	const out = []
	const walk = (entries) => {
		for (const entry of entries || []) {
			out.push(entry)
			walk(entry.children)
		}
	}
	for (const manifest of manifests()) {
		walk(manifest.menu)
	}
	return out
}

describe('workflow definitions give way to Flows in the menu', () => {
	/**
	 * @spec openspec/specs/workflow-definitions-to-flow/spec.md#scenario-the-menu-offers-flows-once
	 */
	it('offers Flows exactly once, in the settings section, and never Workflow definitions', () => {
		const entries = menuEntries()
		const flows = entries.filter((entry) => entry.label === 'Flows')

		expect(flows).toHaveLength(1)
		expect(flows[0].section).toBe('settings')
		expect(flows[0].route).toBe('Flows')
		expect(
			entries.filter((entry) => entry.label === 'Workflow definitions'),
		).toEqual([])
	})

	/**
	 * @spec openspec/specs/workflow-definitions-to-flow/spec.md#scenario-the-definitions-page-survives-its-menu-entry
	 */
	it('keeps a definitions page on /settings/workflow-definitions that is not a dashboard', () => {
		const pages = manifests().flatMap((manifest) => manifest.pages || [])
		const matching = pages.filter(
			(page) => page.route === '/settings/workflow-definitions',
		)

		expect(matching).toHaveLength(1)
		expect(matching[0].id).toBe('WorkflowDefinitions')
		expect(matching[0].type).toBe('index')
		expect(matching[0].config.schema).toBeTruthy()
	})
})
