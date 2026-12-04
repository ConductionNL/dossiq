// SPDX-FileCopyrightText: 2026 Conduction B.V.
// SPDX-License-Identifier: EUPL-1.2

/**
 * The policy note's header buttons (board rijkshuisstijl/DqNota): the
 * beleidsnota package declares Terug naar opsteller, Paraaf met opmerking and
 * Paraaf zetten as transitionActions written per language, so a Dutch reader
 * gets the board's labels and an English reader English ones.
 *
 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '..', '..')
const read = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
const pkg = read('lib', 'Settings', 'packages', 'beleidsnota', 'case-type.json')
const caseType = pkg.caseType[0]
const statusIds = new Set(pkg.statusTypes.map((status) => status.id))

describe('beleidsnota paraaf buttons', () => {
	it('writes the buttons per language with the same ids and moves', () => {
		const { nl, en } = caseType.transitionActions
		expect(nl.map((action) => action.label)).toEqual(['Terug naar opsteller', 'Paraaf met opmerking', 'Paraaf zetten'])
		expect(en.map((action) => [action.id, action.to])).toEqual(nl.map((action) => [action.id, action.to]))
	})

	it('moves to statuses of its own case type', () => {
		for (const action of caseType.transitionActions.nl) {
			expect(statusIds.has(action.to)).toBe(true)
		}
	})

	it('places paraaf as the primary action and the other two as header actions', () => {
		expect(caseType.primaryAction).toBe('sign')
		expect(caseType.headerActions).toEqual(expect.arrayContaining(['return-to-writer', 'sign-with-remark']))
	})

	it('declares transitionActions translatable so OpenRegister resolves the reader language', () => {
		const property = read('lib', 'Settings', 'register.d', '92-case-type-transition-actions.json').components.schemas.caseType.properties.transitionActions
		expect(property.translatable).toBe(true)
		expect(property.sourceLanguage).toBe('nl')
	})
})
