// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#5868: the Integrations page's Settings column links to a path inside
 * Nextcloud, so it asks the library for the web root and front controller.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-a-card-tells-the-truth-about-its-connection-req-admin-019
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const connections = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../lib/Settings/connections.json'),
		'utf8',
	),
)

describe('Integrations settings links', () => {
	it('resolve their Nextcloud path against the web root', () => {
		const page = manifest.pages.find((p) => p.id === 'Integrations')
		const column = page.config.columns.find((c) => c.key === 'settingsUrl')
		expect(column.widget).toBe('link')
		expect(column.widgetProps.href).toBe('{settingsUrl}')
		expect(column.widgetProps.base).toBe('nextcloud')
	})

	it('are paths inside Nextcloud, which is what base nextcloud resolves', () => {
		const urls = connections.connections
			.map((c) => c.settingsUrl)
			.filter(Boolean)
		expect(urls.length).toBeGreaterThan(0)
		for (const url of urls) {
			expect(
				url.startsWith('/')
					&& !url.startsWith('//')
					&& !url.startsWith('/index.php'),
			).toBe(true)
		}
	})
})
