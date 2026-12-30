/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The clerk creates a portal account from the organisation page, and only where a portal offers one.
 *
 * @spec openspec/specs/organisation-header-actions/spec.md#requirement-the-clerk-creates-a-portal-account-from-the-organisation-page-req-org-acc-001
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

/** Collect every object in the manifest whose id is `create-portal-account`. */
function findActions(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((entry) => findActions(entry, found))
	} else if (node && typeof node === 'object') {
		if (node.id === 'create-portal-account') {
			found.push(node)
		}
		Object.values(node).forEach((value) => findActions(value, found))
	}
	return found
}

const actions = findActions(manifest)

describe('create-portal-account', () => {
	it('is drawn once, on the organisation page', () => {
		expect(actions).toHaveLength(1)
	})

	it('is drawn only where portaliq is installed and answers available', () => {
		expect(actions[0].visibleWhen).toEqual({
			appInstalled: 'portaliq',
			endpoint: '/apps/portaliq/api/accounts/for-object',
			field: 'available',
			op: 'eq',
			value: true,
		})
	})

	it("posts the organisation and the typed contact to portaliq's for-object endpoint and shows its message", () => {
		const { config } = actions[0].props
		const request = config.confirm.request
		expect(request.method).toBe('POST')
		expect(request.url).toBe('/apps/portaliq/api/accounts/for-object')
		expect(request.answerPath).toBe('message')
		expect(request.body.register).toBe('dossiq')
		expect(request.body.schema).toBe('kvkCompany')
		expect(request.body.objectId).toBe('{objectId}')
		expect(request.body.claimFields.kvkNumber).toBe('kvkNumber')
		expect(config.fields.map((field) => field.field)).toEqual([
			'displayName',
			'email',
		])
		expect(config.requireOneOf).toEqual(['email'])
	})

	it('names no audience, so the portal decides', () => {
		const body = actions[0].props.config.confirm.request.body
		expect(body).not.toHaveProperty('audience')
	})
})
