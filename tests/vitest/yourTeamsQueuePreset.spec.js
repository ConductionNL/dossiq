// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * The Dashboard's "Your team's queue" preset narrows the unclaimed open cases
 * to the reader's own groups, and carries a prompt for a reader in none.
 *
 * @spec openspec/specs/dashboard/spec.md
 */
import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

function findPreset(node) {
	if (Array.isArray(node)) {
		for (const item of node) {
			const hit = findPreset(item)
			if (hit) return hit
		}
		return null
	}
	if (node && typeof node === 'object') {
		if (node.id === 'your-teams-queue' && node.kind === 'object-list')
			return node.widget
		for (const value of Object.values(node)) {
			const hit = findPreset(value)
			if (hit) return hit
		}
	}
	return null
}

describe('the your-teams-queue user widget preset', () => {
	const preset = findPreset(manifest)

	it('filters the unclaimed open cases on the groups the reader is in', () => {
		expect(preset).not.toBeNull()
		expect(preset.content.filter).toEqual({
			assignedGroup: '@myGroups',
			assignee: 'IS NULL',
			isFinalStatus: false,
			statusHiddenInLists: false,
			isDraft: false,
			isTemplate: false,
		})
	})

	it('has a prompt to show while the groups are unknown, not a list of every team', () => {
		expect(preset.content.prompt).toBe('Cases waiting for your teams show here')
		expect(preset.content.filter.assignedGroup).not.toBe('')
	})
})
