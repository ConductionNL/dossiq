/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The cases list names its add button for the act it starts: "New case",
 * the words the dashboard and queue header action use (REQ-FCF-001), not
 * the library's generic "Add Case" (decision of 30 Nov 2026, option a).
 *
 * @spec openspec/specs/case-management/spec.md
 */

import { describe, expect, it } from 'vitest'
import nl from '../../l10n/source/nl.json'
import manifest from '../../src/manifest.json'

const config = manifest.pages.find(
	(page) => page.id === 'Cases' && page.route === '/cases',
).config

describe('the cases add button', () => {
	it('says New case', () => {
		expect(config.addLabel).toBe('New case')
	})

	it('reads Nieuwe zaak in Dutch', () => {
		expect(nl.translations[config.addLabel]).toBe('Nieuwe zaak')
	})
})
