/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The deployment runbook names only signals the app really emits: it must not
 * point an operator at `TENANT_SCHEMA_DELETED` or `archiveAndDelete`.
 *
 * @spec openspec/specs/tenant-isolation/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const runbook = fs.readFileSync(
	path.resolve(__dirname, '../../docs/leverancier-zaakportaal/deployment.md'),
	'utf8',
)

describe('the deployment runbook', () => {
	it('is not empty, so the absence checks below mean something', () => {
		expect(runbook.length).toBeGreaterThan(200)
	})

	it.each(['TENANT_SCHEMA_DELETED', 'archiveAndDelete'])(
		'does not mention %s',
		(retired) => {
			expect(runbook).not.toContain(retired)
		},
	)
})
