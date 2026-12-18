/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqTasks draws the task list's columns at fixed widths (Taak 150,
 * Onderwerp 168, Status 185, Prioriteit 133, Deadline 133, Behandelaar 191 at
 * 1440), so the headings stand where the board puts them. Deadline is 153:
 * a Dutch weekday deadline ("Donderdag 10 dec") is 20px wider than the board's
 * longest ("Vrijdag 9 okt"). Taak carries no width: it is the one column that
 * takes the rest (150px at 1440), so on a wider screen the titles get the room
 * and stop breaking inside a word, not the handler (dossiq#5395).
 *
 * @spec openspec/specs/task-list/spec.md#requirement-the-task-list-columns-take-the-boards-widths
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const layout = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/menu-layout.simple.json'), 'utf8'),
)

/**
 * The column lists in the layout that hold the task list's subject column.
 *
 * @param {unknown} node The tree.
 * @param {Array<Array<object>>} out The lists found.
 * @return {Array<Array<object>>} The lists.
 */
function taskColumnLists(node, out = []) {
	if (Array.isArray(node)) {
		if (
			node.some((col) => col && col.key === 'subjectLabel')
			&& node.some((col) => col && col.key === 'priorityLabel')
		) {
			out.push(node)
		}
		node.forEach((child) => taskColumnLists(child, out))
	} else if (node && typeof node === 'object') {
		Object.values(node).forEach((child) => taskColumnLists(child, out))
	}
	return out
}

describe('task list board widths', () => {
	it("gives each column the board's width", () => {
		const [columns] = taskColumnLists(layout)
		const width = (key) => columns.find((col) => col.key === key).width
		expect([
			width('subjectLabel'),
			width('state'),
			width('priorityLabel'),
			width('dueAt'),
			width('assignee'),
		]).toEqual(['168px', '185px', '133px', '153px', '191px'])
	})

	it('leaves the task title as the one column that takes the rest', () => {
		const [columns] = taskColumnLists(layout)
		const unsized = columns.filter((col) => !col.width).map((col) => col.key)
		expect(unsized).toEqual(['title'])
	})
})
