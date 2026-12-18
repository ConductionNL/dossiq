/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CRS-20 (capability row 8.12): an administrator maintains the working
 * days and closure days in one place. That place is the General tab's
 * "Working days and holidays" card, and it is only one place when the
 * calendar it edits is the calendar every dossiq term counts on.
 *
 * A term that names no calendar is rolled by OpenRegister's
 * WorkingCalendarService, which resolves `WorkingCalendar::DEFAULT_SLUG`
 * (`nl-national`) from the `flow-timers` register's `working-calendar`
 * schema. The card must edit exactly that object: pointed at any other slug
 * it would show a calendar nobody's term reads, and look correct while
 * doing it. The other half, that a closure day saved there is skipped by
 * the next term, is pinned server-side in
 * tests/Unit/Service/WorkingDaysAreAdministeredTest.php.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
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
const content = admin.slice(
	admin.indexOf('workingCalendarContent() {'),
	admin.indexOf('addButton: false'),
)

describe('the working calendar is administered in one place', () => {
	it('edits the calendar the engine counts every unnamed term on', () => {
		expect(content).toMatch(/register: 'flow-timers',/)
		expect(content).toMatch(/schema: 'working-calendar',/)
		expect(content).toMatch(/filter: \{ slug: 'nl-national' \},/)
	})

	it('sits on the General tab, not behind a tab an administrator opens later', () => {
		const general = admin.slice(0, admin.indexOf('<template #tab-'))
		expect(general).toContain('id="section-working-days"')
		expect(fold(general)).toContain(
			'<CnWorkingCalendarWidget ref="workingCalendar" :content="workingCalendarContent" />',
		)
	})

	it('is the only calendar editor dossiq draws', () => {
		expect(admin.match(/<CnWorkingCalendarWidget\b/g)).toHaveLength(1)
	})
})
