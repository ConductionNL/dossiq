/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The inspection conflict a field device meets, as data: the conflict record
 * schema, the seeded Zuiddrecht conflict and the mock register's checklist
 * conflict. The in-app card that drew it left with the field inspection page
 * (Ruben's 8 Dec 2026 decision on dossiq#6071: field inspectors work in
 * Portaliq); the records stay, Portaliq's inspector audience reads them.
 *
 * @spec openspec/specs/mobiel-inspectie-offline/spec.md#requirement-conflict-detection-and-resolution-for-concurrent-edits
 * @spec openspec/changes/archive/2026-12-08-field-inspection-only-in-portaliq/tasks.md#task-2
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const conflictSchema = read(
	'lib/Settings/register.d/40-mobiel-inspectie-offline.json',
).components.schemas.conflictRecord
const seed = read(
	'lib/Settings/example-sets/zuiddrecht.d/64-inspection-conflict.json',
).objects[0]

describe('the inspection conflict records', () => {
	it('has the seeded checklist conflict name the fields an inspector chooses between (dossiq#6074)', () => {
		const objects = read('lib/Settings/dossiq_mock_register.json').components
			.objects
		const record = objects.find(
			(entry) =>
				entry['@self']
				&& entry['@self'].slug === 'conflict-zonnehof-ruwbouw',
		)
		expect(record.conflictFields).toEqual(['answer', 'notes'])
		expect(record.conflictFields).not.toContain('answeredBy')
		expect(record.conflictFields).not.toContain('answeredAt')
	})

	it('declares every field the card and the device write on a conflict record', () => {
		for (const key of [
			'syncQueueRef',
			'clientVersion',
			'serverVersion',
			'resolution',
			'targetRegister',
			'targetSchema',
			'targetId',
			'conflictFields',
			'detectedAt',
		]) {
			expect(conflictSchema.properties[key], key).toBeDefined()
		}
		for (const key of Object.keys(seed.data)) {
			expect(conflictSchema.properties[key], key).toBeDefined()
		}
	})

	it('links the seeded conflict to the outbox row that met it', () => {
		expect(seed.data.syncQueueRef).toBe(
			'{{object:outbox-molenweg-bevinding.id}}',
		)
		expect(seed.data.resolution).toBeUndefined()
	})
})
