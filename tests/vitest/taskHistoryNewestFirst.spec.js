/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqTask: the side Historie card reads the task's trail newest first
 * ("Taak opgepakt" above "Taak aangemaakt"). A flow-task trail reads oldest
 * first unless the widget names its order (nextcloud-vue CnAuditTrailWidget
 * content.order).
 *
 * @spec openspec/specs/task-management/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

describe('the task page history', () => {
	it('reads newest first in the side card', () => {
		const page = manifest.pages.find((p) => p.id === 'TaskDetail')
		const card = page.config.sideColumn.find((w) => w.id === 'side-history')
		expect(card.type).toBe('audit-trail')
		expect(card.content.source).toEqual({ kind: 'flow-task' })
		expect(card.content.order).toBe('newest')
	})
})
