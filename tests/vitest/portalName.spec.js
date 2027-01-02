// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// @spec openspec/specs/portal-channel-label/spec.md#requirement-the-portal-channel-is-named-after-the-portal

import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/initial-state', () => ({ loadState: vi.fn() }))

import { loadState } from '@nextcloud/initial-state'
import { portalName } from '../../src/utils/portalName.js'

describe('portalName', () => {
	beforeEach(() => {
		loadState.mockReset()
	})

	it('reads the portal name from the page config state', () => {
		loadState.mockReturnValue({ portalName: 'Gemeente Loket' })
		expect(portalName()).toBe('Gemeente Loket')
		expect(loadState).toHaveBeenCalledWith('dossiq', 'config', {})
	})

	it('trims the name', () => {
		loadState.mockReturnValue({ portalName: '  Loket  ' })
		expect(portalName()).toBe('Loket')
	})

	it('answers an empty string when no name is set', () => {
		loadState.mockReturnValue({})
		expect(portalName()).toBe('')
		loadState.mockReturnValue({ portalName: null })
		expect(portalName()).toBe('')
		loadState.mockReturnValue(null)
		expect(portalName()).toBe('')
	})

	it('answers an empty string when the state cannot be read', () => {
		loadState.mockImplementation(() => {
			throw new Error('no initial state')
		})
		expect(portalName()).toBe('')
	})
})
