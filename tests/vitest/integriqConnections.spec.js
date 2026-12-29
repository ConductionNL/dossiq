// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// @spec openspec/specs/admin-settings/spec.md

import { describe, expect, it } from 'vitest'
import {
	INTEGRIQ_CONNECTIONS_PATH,
	OPENREGISTER_CONSUMERS_PATH,
} from '../../src/utils/integriqConnections.js'

describe('Integrations page header links', () => {
	it('sends Add integration to integriq, pre-filtered to dossiq and linking', () => {
		const url = new URL(INTEGRIQ_CONNECTIONS_PATH, 'https://nc.example')
		expect(url.pathname).toBe('/apps/integriq/connections')
		expect(url.searchParams.get('app')).toBe('dossiq')
		expect(url.searchParams.get('link')).toBe('1')
	})

	it('sends Manage API keys to the Consumers screen as a path, not a fragment', () => {
		expect(OPENREGISTER_CONSUMERS_PATH).toBe('/apps/openregister/consumers')
		expect(OPENREGISTER_CONSUMERS_PATH).not.toContain('#')
	})

	it('keeps both links inside the Nextcloud app routes', () => {
		for (const path of [
			INTEGRIQ_CONNECTIONS_PATH,
			OPENREGISTER_CONSUMERS_PATH,
		]) {
			expect(path.startsWith('/apps/')).toBe(true)
		}
	})
})
