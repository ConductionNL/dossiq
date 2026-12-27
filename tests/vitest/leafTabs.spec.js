/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A leaf tab is the tab component the library's built-in integration of that
 * id ships, and nothing when the library ships none (ADR-022).
 */

import { describe, expect, it, vi } from 'vitest'

const CalendarTab = { name: 'CnCalendarTab' }
vi.mock('@conduction/nextcloud-vue', () => ({
	builtinIntegrations: [
		null,
		{ id: 'calendar', tab: CalendarTab },
		{ id: 'maps' },
	],
}))

const { leafTab } = await import('../../src/integrations/leafTabs.js')

describe('leafTab', () => {
	it("answers the built-in integration's tab component", () => {
		expect(leafTab('calendar')).toBe(CalendarTab)
	})

	it('answers nothing for an integration without a tab or one the library does not ship', () => {
		expect(leafTab('maps')).toBeUndefined()
		expect(leafTab('photos')).toBeUndefined()
	})
})
