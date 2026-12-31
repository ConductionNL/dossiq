/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DASH-001f/g: with nothing closed this month the server answers
 * `avgProcessingDays: null`, and the "Completed this month" tile omits its
 * "{avgProcessingDays} days on average" caption instead of reading
 * "days on average" without its number. Every such tile declares
 * `captionEmptyText: ""`, which CnStatWidget honours for a missing token.
 *
 * @spec openspec/specs/dashboard/spec.md#scenario-dash-001g-no-average-when-nothing-closed-this-month
 *
 * @vitest-environment jsdom
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import CnStatWidget from '@conduction/nextcloud-vue/src/components/CnStatWidget/CnStatWidget.vue'

const ROOT = path.resolve(__dirname, '../..')
const CAPTION = '{avgProcessingDays} days on average'

/**
 * Every stat tile content whose caption is the average processing time.
 *
 * @param {*} node A manifest or layout node.
 * @param {Array<object>} found Collected contents.
 * @return {Array<object>} The contents.
 */
function averageTiles(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => averageTiles(child, found))
	} else if (node && typeof node === 'object') {
		if (node.caption === CAPTION) {
			found.push(node)
		}
		Object.values(node).forEach((child) => averageTiles(child, found))
	}
	return found
}

/**
 * The tile's caption as CnStatWidget resolves it for an endpoint payload.
 *
 * @param {object} content The tile content.
 * @param {object} payload The endpoint answer.
 * @return {string} The caption shown.
 */
function caption(content, payload) {
	return CnStatWidget.computed.resolvedCaption.call({
		captionSourceText: content.caption,
		hasCaptionSource: false,
		captionCount: null,
		endpointMode: true,
		epData: payload,
		content,
		effectiveTranslate: (text) => text,
	})
}

const files = [
	['src', 'manifest.json'],
	['src', 'menu-layout.simple.json'],
]

describe('Completed this month without an average (DASH-001g)', () => {
	for (const parts of files) {
		const tiles = averageTiles(
			JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8')),
		)

		it(`${parts.join('/')} declares an empty caption for a missing average`, () => {
			expect(tiles.length).toBeGreaterThan(0)
			for (const content of tiles) {
				expect(content.captionEmptyText).toBe('')
			}
		})

		it(`${parts.join('/')} omits the caption when avgProcessingDays is null, and shows it otherwise`, () => {
			for (const content of tiles) {
				expect(
					caption(content, { completedCount: 0, avgProcessingDays: null }),
				).toBe('')
				expect(
					caption(content, { completedCount: 12, avgProcessingDays: 18 }),
				).toBe('18 days on average')
			}
		})
	}
})
