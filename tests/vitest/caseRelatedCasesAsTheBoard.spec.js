/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqCaseRelated's Gerelateerde zaken as the board draws them: the other
 * case's type initials on the primary tint, ruled rows, and a closed case as
 * "Afgehandeld". Read from the layout.
 *
 * @spec openspec/specs/related-case-linking/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const root = path.resolve(__dirname, '../..')
const layout = JSON.parse(
	fs.readFileSync(path.join(root, 'src/menu-layout.simple.json'), 'utf8'),
)
const nl = JSON.parse(
	fs.readFileSync(path.join(root, 'l10n/source/nl.json'), 'utf8'),
).translations

describe('the related cases card', () => {
	// The Related tab carries the same id (d3ccb7438), so read the widget itself.
	const content = layout.pages
		.find((page) => page.id === 'CaseDetail')
		.configAppend.widgets.find(
			(widget) => widget.id === 'case-related-cases-card',
		).content

	it('leads each row with the type initials on the primary tint, ruled', () => {
		expect(content.avatar).toEqual({
			text: ['{caseTypeTitle}', '{plannedKind}'],
			size: 32,
			tone: 'primary',
			letters: 2,
		})
		expect(content.ruleAbove).toBe(true)
	})

	it('reads a closed case as Afgehandeld', () => {
		expect(nl[content.pill.labels.closed]).toBe('Afgehandeld')
	})
})
