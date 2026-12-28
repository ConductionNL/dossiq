/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The AI oversight list of audit entries lives in hermiq; dossiq's Settings
 * menu carries the way to it, and only where hermiq is installed.
 *
 * @spec openspec/specs/ai-oversight-log/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/nl.json'), 'utf8'),
).translations

const find = (node) => {
	if (Array.isArray(node)) {
		for (const entry of node) {
			const hit = find(entry)
			if (hit) return hit
		}
	} else if (node && typeof node === 'object') {
		if (node.id === 'AiOversightLink') return node
		for (const value of Object.values(node)) {
			const hit = find(value)
			if (hit) return hit
		}
	}
	return null
}
const link = find(manifest)

describe('the AI oversight entry in Settings', () => {
	it("opens hermiq's AI oversight page", () => {
		expect(link.label).toBe('AI oversight')
		expect(link.href).toBe('/apps/hermiq/ai-oversight')
		expect(typeof nl[link.label]).toBe('string')
	})

	it('is offered only while hermiq is installed', () => {
		expect(link.visibleIf).toEqual({ appInstalled: 'hermiq' })
	})

	it('declares no AI oversight page of dossiq itself', () => {
		const pages = manifest.pages.map((page) => page.route)
		expect(pages).not.toContain('/settings/ai-oversight')
	})

	it('declares neither the list nor the detail page of AI oversight', () => {
		const routes = manifest.pages.map((page) => page.route)
		expect(routes).not.toContain('/settings/ai-oversight/:id')
		expect(routes.filter((route) => /oversight/i.test(route))).toEqual([])
	})

	it('has exactly one entry that leaves for hermiq, gated on hermiq', () => {
		const toHermiq = manifest.menu.filter((entry) =>
			String(entry.href || '').includes('/apps/hermiq/ai-oversight'),
		)
		expect(toHermiq).toHaveLength(1)
		expect(toHermiq[0].visibleIf).toEqual({ appInstalled: 'hermiq' })
		const oversightRoutes = manifest.menu.filter((entry) =>
			/oversight/i.test(String(entry.route || '')),
		)
		expect(oversightRoutes).toEqual([])
	})
})
