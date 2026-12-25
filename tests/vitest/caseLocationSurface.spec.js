/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case index plots case locations on its map: the Cases page offers the
 * map view mode and still declares the geo field and the popup field.
 *
 * @spec openspec/specs/case-location-surface/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const cases = manifest.pages.find((entry) => entry.id === 'Cases')

describe('the case index plots locations', () => {
	it('offers the map view mode on the Cases page', () => {
		expect(cases.config.viewModes).toContain('map')
	})

	it('still declares the geo field and the popup field', () => {
		expect(cases.config.mapConfig.geoField).toBe('geometry')
		expect(cases.config.mapConfig.popupField).toBe('title')
	})
})
