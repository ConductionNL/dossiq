/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqSettingsGeneral "Werkdagen en feestdagen" draws Dag toevoegen in the
 * card head, beside the title. The section's actions open the calendar's own
 * Add day, and the calendar leaves its button out.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { fold } from './support/foldSource.js'

const root = path.resolve(__dirname, '../..')
const admin = fs.readFileSync(
	path.join(root, 'src/views/settings/AdminRoot.vue'),
	'utf8',
)
const nl = JSON.parse(
	fs.readFileSync(path.join(root, 'l10n/source/nl.json'), 'utf8'),
).translations

describe('the working days card head', () => {
	it("opens the calendar's Add day from the section actions", () => {
		expect(admin).toMatch(
			/<template #actions>\s*<NcButton[^>]*@click="\$refs\.workingCalendar\.openAdd\(\)">[\s\S]*?'Add day'/,
		)
		expect(fold(admin)).toContain(
			'<CnWorkingCalendarWidget ref="workingCalendar" :content="workingCalendarContent" />',
		)
		expect(nl['Add day']).toBe('Dag toevoegen')
	})

	it("leaves the calendar's own Add day out", () => {
		expect(admin).toMatch(
			/workingCalendarContent\(\) \{[\s\S]*?addButton: false,/,
		)
	})

	it('says what the red days mean under the calendar, not under the title', () => {
		const card = admin.slice(
			admin.indexOf('id="section-working-days"'),
			admin.indexOf('<CnWorkingCalendarWidget'),
		)
		expect(card).not.toContain(':description=')
		const key =
			'Red: a holiday or closing day. A term in working days does not count these days, a term in calendar days does; you choose which per term at the case type. One calendar for the whole organisation.'
		expect(admin).toContain(
			`footnote: this.t(\n\t\t\t\t\t'dossiq',\n\t\t\t\t\t'${key}',`,
		)
		expect(nl[key]).toBe(
			'Rood: feestdag of sluitingsdag. Een termijn in werkdagen telt deze dagen niet mee, een termijn in kalenderdagen wel; welke van de twee stel je per termijn in bij het zaaktype. Een kalender voor de hele organisatie.',
		)
	})
})
