/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DASH-012a: the SLA compliance tile is green from 80%, yellow from 60% and
 * red below 60%. Each profile's tile declares the thresholds as
 * `variantWhen` rules, and a null figure (No data, DASH-012c) matches none.
 *
 * @spec openspec/specs/dashboard/spec.md#scenario-dash-012a-sla-compliance-percentage
 *
 * @vitest-environment jsdom
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import CnStatWidget from '@conduction/nextcloud-vue/src/components/CnStatWidget/CnStatWidget.vue'

const ROOT = path.resolve(__dirname, '../..')

/**
 * Every stat tile content that reads the SLA compliance figure (the
 * target gauge preset reads it too, but draws no variant).
 *
 * @param {*} node A manifest or layout node.
 * @param {Array<object>} found Collected contents.
 * @return {Array<object>} The contents.
 */
function slaTiles(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => slaTiles(child, found))
	} else if (node && typeof node === 'object') {
		if (node.valueField === 'slaCompliance' && node.endpointSource) {
			found.push(node)
		}
		Object.values(node).forEach((child) => slaTiles(child, found))
	}
	return found
}

/**
 * The variant CnStatWidget picks for a figure, or null for none.
 *
 * @param {object} content The tile content.
 * @param {number|null} value The figure.
 * @return {string|null} The variant.
 */
function variantFor(content, value) {
	const rule = CnStatWidget.computed.activeVariantRule.call({
		content,
		displayValue: value,
		matchesRule: CnStatWidget.methods.matchesRule,
	})
	return rule ? rule.variant : null
}

const files = [
	['src', 'manifest.json'],
	['src', 'menu-layout.simple.json'],
]

describe('SLA compliance tile colours (DASH-012a)', () => {
	for (const parts of files) {
		const tiles = slaTiles(
			JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8')),
		)

		it(`${parts.join('/')} colours the figure by its threshold`, () => {
			expect(tiles.length).toBeGreaterThan(0)
			for (const content of tiles) {
				expect(variantFor(content, 84)).toBe('success')
				expect(variantFor(content, 80)).toBe('success')
				expect(variantFor(content, 79)).toBe('warning')
				expect(variantFor(content, 60)).toBe('warning')
				expect(variantFor(content, 50)).toBe('error')
				expect(variantFor(content, 0)).toBe('error')
			}
		})

		it(`${parts.join('/')} leaves No data untinted`, () => {
			for (const content of tiles) {
				expect(variantFor(content, null)).toBeNull()
				expect(content.emptyText).toBe('No data')
			}
		})
	}
})
