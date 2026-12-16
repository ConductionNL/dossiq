/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqNextStep titles the lifecycle menu "Wat je met deze zaak kunt doen"
 * (coordinator 24 Oct: the board's words; only this string).
 *
 * @spec exclude board wording of one dialog title (DqNextStep), translation only
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const nl = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
).translations

describe('the lifecycle menu title', () => {
	it('reads as the board draws it', () => {
		expect(nl['What you can do with this case']).toBe(
			'Wat je met deze zaak kunt doen',
		)
	})
})
