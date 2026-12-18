/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqOrganisations: the building tile sits 12px before the name at every
 * width (dossiq#5826). Every data column but Name declares its width, so the
 * library (nextcloud-vue 2.312.0-dev.79, `titleTakesRest`) gives the spare
 * width to Name instead of spreading it over the checkbox and icon columns.
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-icon-tile/specs/party-pages/spec.md#requirement-the-organisations-list-draws-its-icon-on-a-teal-tile
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const config = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).pages.find((page) => page.id === 'Organisations').config
const pkg = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'))

describe('DqOrganisations column widths', () => {
	it('leaves only the Name column without a width, so it takes the spare width', () => {
		const [name, ...rest] = config.columns
		expect(name.key).toBe('tradeName')
		expect(name.width).toBeUndefined()
		expect(rest.length).toBeGreaterThan(0)
		rest.forEach((column) => expect(column.width, column.key).toMatch(/^\d+px$/))
	})

	it('runs on a nextcloud-vue that hands the spare width to the title column', () => {
		const match =
			pkg.dependencies['@conduction/nextcloud-vue'].match(
				/2\.312\.0-dev\.(\d+)/,
			)
		expect(match).not.toBeNull()
		expect(Number(match[1])).toBeGreaterThanOrEqual(79)
	})
})
