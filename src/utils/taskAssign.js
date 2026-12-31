// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The engine route and body that assign a task to the chosen performer.
 *
 * @param {string} taskId The task uuid.
 * @param {{kind: string, target: string}} performer `user` or `group`, and the uid or the group id.
 * @return {{url: string, body: object}}
 * @spec openspec/changes/archive/2026-12-07-capability-rows-say-the-whole-capability/tasks.md
 */
export function assignRequest(taskId, { kind, target }) {
	const base = `/apps/openregister/api/flow-tasks/${encodeURIComponent(taskId)}`
	if (kind === 'group') {
		return { url: `${base}/offer`, body: { candidateGroups: [target] } }
	}
	return { url: `${base}/assign`, body: { assignee: target } }
}
