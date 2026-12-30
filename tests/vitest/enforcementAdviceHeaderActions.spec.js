/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The header of the enforcement advice page: the deviation action in Dutch,
 * the overflow menu, and no Follow toggle or follower count.
 *
 * @spec openspec/specs/enforcement-advice-page/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const nl = read('l10n/source/nl.json').translations
const config = manifest.pages.find((p) => p.id === 'LhsRecommendationDetail').config

describe('the enforcement advice header', () => {
	it('offers "Afwijken met reden" as the deviation action', () => {
		const action = config.headerActions.find((a) => a.id === 'record-deviation')
		expect(action.label).toBe('Deviate with a reason')
		expect(nl[action.label]).toBe('Afwijken met reden')
		expect(action.props.recommendationId).toBe('@objectId')
	})

	it('keeps the overflow menu and drops the Follow toggle and follower count', () => {
		expect(config.actionsMenu).toBeDefined()
		expect(config.follow).toBe(false)
	})

	it('offers no edit action beside the deviation', () => {
		expect(config.showEditAction).toBe(false)
		expect(config.headerActions.map((a) => a.id)).toEqual(['record-deviation'])
	})
})
