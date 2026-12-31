// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * No Talk, no affordance (case-management REQ-LIVE-01) for the Contact tab's
 * Live conversation card. Its two buttons are the widget's `headerActions`,
 * drawn by nextcloud-vue in the card's title row, not by CaseConversationsPanel,
 * so the panel's own "Talk is not available" state cannot hide them. Each
 * button carries `visibleWhen.appInstalled: "spreed"` (Talk's app id), which the
 * library decides on the page from `OC.appswebroots`.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
const manifest = buildProfiledManifest(
	buildManifest,
	readJson('src', 'manifest.json'),
	fragments,
	readJson('src', 'menu-layout.simple.json'),
)

/**
 * The first object under a value whose `id` matches.
 *
 * @param {unknown} node Where to look.
 * @param {string} id The id.
 * @return {object|null} The node, or null.
 */
function findById(node, id) {
	if (Array.isArray(node)) {
		for (const item of node) {
			const hit = findById(item, id)
			if (hit) {
				return hit
			}
		}
		return null
	}
	if (node && typeof node === 'object') {
		if (node.id === id) {
			return node
		}
		for (const value of Object.values(node)) {
			const hit = findById(value, id)
			if (hit) {
				return hit
			}
		}
	}
	return null
}

const card = findById(manifest, 'case-conversations-card')

/**
 * The card's header button labels with the given apps enabled.
 *
 * @param {Array<string>} apps App ids in OC.appswebroots.
 * @param {object} object The case.
 * @return {Promise<Array<string>>} The labels drawn.
 */
async function labelsWith(apps, object = {}) {
	vi.resetModules()
	globalThis.OC = {
		appswebroots: Object.fromEntries(apps.map((app) => [app, `/apps/${app}`])),
	}
	const { resolveWidgetHeaderActions } =
		await import('@conduction/nextcloud-vue/src/utils/widgetHeaderActions.js')
	return resolveWidgetHeaderActions(card, { object, objectId: 'c1' }).map(
		(action) => action.label,
	)
}

describe('The Live conversation card offers Talk buttons only with Talk', () => {
	afterEach(() => {
		delete globalThis.OC
	})

	it('is on the simple profile case page', () => {
		expect(card?.type).toBe('case-conversations-pane')
		expect(card.headerActions).toHaveLength(2)
	})

	it('draws no button on an instance without Talk', async () => {
		expect(await labelsWith(['dossiq', 'openregister'])).toEqual([])
	})

	it('draws both buttons where Talk is installed', async () => {
		expect(await labelsWith(['dossiq', 'openregister', 'spreed'])).toEqual([
			'Report a major incident',
			'Start conversation',
		])
	})

	it('still leaves Report a major incident out on a major case', async () => {
		expect(await labelsWith(['dossiq', 'spreed'], { isMajor: true })).toEqual([
			'Start conversation',
		])
	})
})
