/**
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

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const settings = manifest.menu.filter((entry) => entry.section === 'settings')

describe('settings menu', () => {
	it('offers Flows exactly once and no Workflow definitions entry', () => {
		const labels = settings.map((entry) => entry.label)
		expect(labels.filter((label) => label === 'Flows')).toHaveLength(1)
		expect(labels).not.toContain('Workflow definitions')
	})

	it('keeps the definitions page on its route, so a direct visit renders it', () => {
		const pages = manifest.pages.filter(
			(page) => page.route === '/settings/workflow-definitions',
		)
		expect(pages).toHaveLength(1)
		expect(pages[0].id).toBe('WorkflowDefinitions')
		expect(pages[0].type).toBe('index')
		expect(settings.map((entry) => entry.route)).not.toContain(
			'WorkflowDefinitions',
		)
	})
})

describe('tenant runbook', () => {
	it('names no retired signal', () => {
		const runbook = fs.readFileSync(
			path.resolve(
				__dirname,
				'../../docs/leverancier-zaakportaal/deployment.md',
			),
			'utf8',
		)
		expect(runbook).not.toContain('TENANT_SCHEMA_DELETED')
		expect(runbook).not.toContain('archiveAndDelete')
	})
})
