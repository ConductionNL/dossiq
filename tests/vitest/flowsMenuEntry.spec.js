/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The settings menu offers Flows once, while the definitions page stays reachable by its route.
 *
 * @spec openspec/specs/workflow-definitions-to-flow/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

// The menu and pages the app actually builds: the manifest plus every
// fragment in src/manifest.d, which src/main.js merges on at boot.
const sources = [
	readJson('src', 'manifest.json'),
	...fs
		.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => readJson('src', 'manifest.d', name)),
]
const menu = sources.flatMap((source) => source.menu ?? [])
const pages = sources.flatMap((source) => source.pages ?? [])
const settings = menu.filter((entry) => entry.section === 'settings')

describe('settings menu', () => {
	it('offers Flows exactly once and no Workflow definitions entry', () => {
		const labels = settings.map((entry) => entry.label)
		expect(labels.filter((label) => label === 'Flows')).toHaveLength(1)
		expect(labels).not.toContain('Workflow definitions')
	})

	it('keeps the definitions page on its route, so a direct visit renders it', () => {
		const found = pages.filter(
			(page) => page.route === '/settings/workflow-definitions',
		)
		expect(found).toHaveLength(1)
		expect(found[0].id).toBe('WorkflowDefinitions')
		expect(found[0].type).toBe('index')
	})
})

describe('tenant runbook', () => {
	it('names no retired signal', () => {
		const runbook = fs.readFileSync(
			path.join(ROOT, 'docs', 'leverancier-zaakportaal', 'deployment.md'),
			'utf8',
		)
		expect(runbook).not.toContain('TENANT_SCHEMA_DELETED')
		expect(runbook).not.toContain('archiveAndDelete')
	})
})
