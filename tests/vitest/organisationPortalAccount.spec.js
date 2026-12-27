/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The clerk creates a portal account from the organisation page: the action is
 * drawn only where portaliq answers `available`, and posts the organisation,
 * the typed address and the claim fields, showing portaliq's message.
 *
 * @spec openspec/specs/organisation-header-actions/spec.md#requirement-the-clerk-creates-a-portal-account-from-the-organisation-page-req-org-acc-001
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)

/**
 * @param {*} node A manifest node.
 * @param {string} id The action id to find.
 * @return {object|null} The first object with that id and an open-modal type.
 */
function findAction(node, id) {
	if (Array.isArray(node)) {
		for (const entry of node) {
			const found = findAction(entry, id)
			if (found) return found
		}
		return null
	}
	if (node && typeof node === 'object') {
		if (node.id === id && node.type === 'open-modal') return node
		for (const value of Object.values(node)) {
			const found = findAction(value, id)
			if (found) return found
		}
	}
	return null
}

const action = findAction(manifest, 'create-portal-account')
const request = action.props.config.confirm.request

describe('Create account on the organisation page', () => {
	it('is drawn only where portaliq answers available, so a deployment naming no portal draws nothing', () => {
		expect(action.visibleWhen).toEqual({
			appInstalled: 'portaliq',
			endpoint: '/apps/portaliq/api/accounts/for-object',
			field: 'available',
			op: 'eq',
			value: true,
		})
	})

	it('posts the organisation, the typed address and name, and the kvkNumber claim, naming no audience', () => {
		expect(request.method).toBe('POST')
		expect(request.url).toBe('/apps/portaliq/api/accounts/for-object')
		expect(request.body).toMatchObject({
			register: 'dossiq',
			schema: 'kvkCompany',
			objectId: '{objectId}',
		})
		expect(request.body.claimFields.kvkNumber).toBe('kvkNumber')
		expect(request.body).not.toHaveProperty('audience')
		expect(action.props.config.fields.map((field) => field.field)).toEqual([
			'displayName',
			'email',
		])
	})

	it("shows portaliq's message", () => {
		expect(request.answerPath).toBe('message')
	})
})
