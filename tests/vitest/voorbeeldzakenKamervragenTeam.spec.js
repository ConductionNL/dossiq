/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board rijkshuisstijl/DqKamervragen lists every open Kamervraag of the
 * department to the parliamentary adviser, Wouter Dijkstra's answers on
 * toegankelijke overheidswebsites first. A case reads by its assignedGroup,
 * so every Kamervraag of the set belongs to the parliamentary team; who
 * writes the answer is its assignee.
 *
 * @spec openspec/changes/archive/2026-12-05-voorbeeldzaken-kamervragen-board/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const set = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'lib', 'Settings', 'example-sets', 'voorbeeldzaken.json'),
		'utf8',
	),
)
const questions = set.objects.filter(
	(object) =>
		object.schema === 'case'
		&& object.lookups?.caseType?.where?.identifier === 'kamervragen',
)

describe('Voorbeeldzaken Kamervragen belong to the parliamentary team', () => {
	it('puts every Kamervraag in the parliamentary group, whoever handles it', () => {
		expect(questions.length).toBeGreaterThanOrEqual(5)
		questions.forEach((question) =>
			expect(question.data.assignedGroup, question.key).toBe(
				'{{cast:parlement.gid}}',
			),
		)
	})

	it('keeps Wouter Dijkstra as the handler of the websites questions', () => {
		const websites = questions.find(
			(question) => question.key === 'mvz-kv-wdto-websites',
		)
		expect(websites.data.assignee).toBe('{{cast:wouter.uid}}')
	})
})
