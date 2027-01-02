// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The retired /end-of-day page sends the reader to Humaniq's close-day page,
 * and to the dashboard on an instance without Humaniq.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md
 */
import { describe, expect, it, vi } from 'vitest'
import { endOfDayRedirectRoute, HUMANIQ_CLOSE_DAY_PATH } from '../../src/utils/endOfDayRedirect.js'

describe('endOfDayRedirectRoute', () => {
	it('leaves for the Humaniq close-day page when Humaniq is installed', () => {
		const assign = vi.fn()
		const route = endOfDayRedirectRoute({ roots: { humaniq: '/apps/humaniq' }, assign })

		expect(route.path).toBe('/end-of-day')
		expect(route.beforeEnter()).toBe(false)
		expect(assign).toHaveBeenCalledTimes(1)
		expect(assign).toHaveBeenCalledWith(HUMANIQ_CLOSE_DAY_PATH)
		expect(HUMANIQ_CLOSE_DAY_PATH).toBe('/apps/humaniq/mijn/dag-afsluiten')
	})

	it('goes to the dashboard without Humaniq and does not leave the app', () => {
		const assign = vi.fn()
		const route = endOfDayRedirectRoute({ roots: { openregister: '/apps/openregister' }, assign })

		expect(route.beforeEnter()).toEqual({ path: '/', replace: true })
		expect(assign).not.toHaveBeenCalled()
	})

	it('goes to the dashboard when the app roots are unknown', () => {
		const route = endOfDayRedirectRoute({ roots: undefined, assign: vi.fn() })

		expect(route.beforeEnter()).toEqual({ path: '/', replace: true })
	})
})
