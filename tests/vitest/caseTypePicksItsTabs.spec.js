// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type picks the tabs of its case page. The case page reads the case
 * type's `tabs` through nextcloud-vue `tabsFrom`, which matches a tab by its
 * `id`, else its `widgetId`, so every tab of the case panels must carry one of
 * the two; a stack of cards (`widgetIds`) without an `id` could not be named.
 * The case type editor offers the field in its Case page card.
 *
 * @spec openspec/changes/archive/2026-11-30-case-type-picks-its-tabs/specs/case-page/spec.md#requirement-a-case-type-picks-the-tabs-of-its-cases
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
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
function assembled(profile) {
	return buildProfiledManifest(
		buildManifest,
		readJson('src', 'manifest.json'),
		fragments,
		profile,
	)
}
const simple = assembled(readJson('src', 'menu-layout.simple.json'))
const full = readJson('src', 'manifest.json')
const page = (manifest, id) => manifest.pages.find((entry) => entry.id === id).config
function tabIdOf(tab) {
	return typeof tab === 'string' ? tab : (tab.id ?? tab.widgetId ?? '')
}
const caseType = readJson('lib', 'Settings', 'register.d', '91-case-type-tabs.json')
	.components.schemas.caseType.properties

describe('a case type picks the tabs of its cases', () => {
	it('reads the tabs from the case type, in both structures', () => {
		expect(page(simple, 'CaseDetail').tabsFrom).toBe('@context.caseType.tabs')
		expect(page(full, 'CaseDetail').tabsFrom).toBe('@context.caseType.tabs')
		expect(page(simple, 'CaseDetail').visibilityContext.caseType).toMatchObject({
			field: 'caseType',
			schema: 'caseType',
		})
	})

	it('gives every case panel tab an id a case type can name, each once', () => {
		const tabs = page(simple, 'CaseDetail').widgets.find(
			(widget) => widget.id === 'case-panels',
		).content.tabs
		const ids = tabs.map(tabIdOf)
		expect(ids.every((id) => typeof id === 'string' && id !== '')).toBe(true)
		expect(new Set(ids).size).toBe(ids.length)
		expect(ids).toEqual(
			expect.arrayContaining([
				'overview',
				'case-files',
				'case-tasks-card',
				'case-timeline-panel',
				'case-decisions-panel',
			]),
		)
	})

	it('declares tabs as an optional list of distinct entries on the case type: an id, or { id, label } naming the tab', () => {
		expect(caseType.tabs).toMatchObject({
			type: 'array',
			uniqueItems: true,
			default: [],
		})
		expect(caseType.tabs.items.type).toBeUndefined()
	})

	it("edits the case page keys in the case type's Case page card, in both structures", () => {
		for (const manifest of [simple, full]) {
			const card = page(manifest, 'CaseTypeDetail').widgets.find(
				(widget) => widget.id === 'case-type-case-page',
			)
			expect(card.type).toBe('data')
			expect(card.content.include).toEqual([
				'tabs',
				'sideCards',
				'headerActions',
				'primaryAction',
				'transitionActions',
			])
		}
		const tabs = page(simple, 'CaseTypeDetail').widgets.find(
			(widget) => widget.type === 'tabs',
		).content.tabs
		expect(
			tabs.find((tab) => tab.widgetId === 'case-type-case-page'),
		).toMatchObject({ id: 'case-page', overflow: true })
		expect(
			page(full, 'CaseTypeDetail').layout.some(
				(item) => item.widgetId === 'case-type-case-page',
			),
		).toBe(true)
	})
})
