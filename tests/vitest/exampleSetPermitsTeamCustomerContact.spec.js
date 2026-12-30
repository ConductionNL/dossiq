/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The permits team of the Zuiddrecht example set is in dossiq's klantcontact
 * group, which lets them look up the resident behind a contact moment.
 *
 * @spec openspec/specs/example-sets/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const SETTINGS = path.join(ROOT, 'lib/Settings')
const read = (file) => JSON.parse(fs.readFileSync(path.join(SETTINGS, file), 'utf8'))

const part = read('example-sets/zuiddrecht.d/78-permits-team-customer-contact.json')
const guard = fs.readFileSync(path.join(ROOT, 'lib/Service/CitizenLookupGuard.php'), 'utf8')

describe('the permits team in klantcontact', () => {
	it('puts pieter, marieke and sanne in the klantcontact group', () => {
		expect(part.groups).toEqual([
			expect.objectContaining({ group: 'klantcontact', members: ['pieter', 'mariekejansen', 'sannecollega'] }),
		])
	})

	it('names the same cast keys as the other permits team groups', () => {
		const staff = read('example-sets/zuiddrecht.json').groups
			.find((group) => group.group === 'dossiq-medewerkers')
		expect(staff.members).toEqual(expect.arrayContaining(['pieter', 'mariekejansen']))
	})

	it('is a group the citizen lookup lets in', () => {
		expect(guard).toMatch(/ALLOWED_GROUPS = \[[^\]]*'klantcontact'/)
	})
})
