// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqCaseType, Fasen en taken: the Handling, Reachable in the portal and
 * Reusable steps cards read the case type's handling block, its portal ways in
 * and its reusable steps, each from where dossiq keeps them.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import { fieldPill } from '@conduction/nextcloud-vue/src/utils/fieldPill.js'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import nl from '../../l10n/source/nl.json'
import layout from '../../src/menu-layout.simple.json'

const page = layout.pages.find((p) => p.id === 'CaseTypeDetail')
const widget = (id) => page.configAppend.widgets.find((w) => w.id === id)
const dutch = nl.translations

describe('the cards under the messages on Phases and tasks', () => {
	it('reads the handling block from the handling endpoint, with a sentence for an empty handler', () => {
		const card = widget('case-type-handling')
		expect(card.type).toBe('facts')
		expect(card.content.endpointSource.url).toBe(
			'/apps/dossiq/api/case-types/@objectId/handling',
		)
		const byLabel = Object.fromEntries(
			card.content.fields.map((f) => [f.label, f]),
		)
		expect(byLabel['Handling group']).toMatchObject({
			path: 'defaultGroup',
			format: 'group',
		})
		expect(byLabel['Falls to']).toMatchObject({
			path: 'defaultHandler',
			format: 'user',
		})
		expect(dutch[byLabel['Falls to'].emptyValue]).toBe(
			'Niemand: de groep pakt op uit de wachtrij',
		)
		expect(dutch[card.title]).toBe('Afhandeling')
	})

	it('labels every automatic message the handling block may name', () => {
		const messages = widget('case-type-handling').content.fields.find(
			(f) => f.path === 'automaticMessages',
		)
		// CaseTypeHandling::MESSAGES, read from the class so a message added there cannot show as its raw code here.
		const php = readFileSync(
			resolve(__dirname, '../../lib/Service/CaseType/CaseTypeHandling.php'),
			'utf8',
		)
		const block = php.match(/const MESSAGES = \[([^\]]*)\]/)[1]
		const vocabulary = [...block.matchAll(/'([^']+)'/g)].map((m) => m[1]).sort()
		expect(vocabulary.length).toBeGreaterThan(0)
		expect(Object.keys(messages.map).sort()).toEqual(vocabulary)
		Object.values(messages.map).forEach((label) =>
			expect(dutch[label]).toBeTruthy(),
		)
	})

	it('offers the case number way in only when the case type allows reference', () => {
		const rows = widget('case-type-portal-reach').content.fields.filter(
			(f) => f.label === 'With a case number and an e-mail address',
		)
		expect(rows.map((row) => row.when)).toEqual([
			{ field: 'portalIdentityKind', op: 'contains', value: 'reference' },
			{ field: 'portalIdentityKind', op: 'empty' },
			{ field: 'portalIdentityKind', op: 'eq', value: 'account' },
		])
		expect(dutch[rows[1].parts[0].text]).toMatch(
			/^Beschikbaar zodra het portaal/,
		)
	})

	it('lists the reusable steps from their endpoint, the users as a line and a pill', () => {
		const card = widget('case-type-reusable-steps')
		expect(card.type).toBe('record-list')
		expect(card.content.endpointSource).toEqual({
			url: '/apps/dossiq/api/case-types/@objectId/reusable-steps',
			responsePath: 'items',
		})
		expect(card.content.title).toBe('{name}')
		expect(card.content.meta).toBe('{summary}')
		// The pill reads the row's `usage`. A `label` template without `field`
		// or `cases` is not a pill nextcloud-vue draws: it answered null.
		expect(fieldPill({ usage: '2 case types' }, card.content.pill)).toEqual({
			label: '2 case types',
			variant: 'default',
		})
	})
})
