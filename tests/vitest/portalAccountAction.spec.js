/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Create account" on an organisation's page: drawn only where portaliq
 * answers `available`, and it posts the organisation, the typed address and
 * the claim fields to portaliq's for-object endpoint.
 *
 * @spec openspec/specs/organisation-header-actions/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)

const find = (node) => {
	if (Array.isArray(node)) {
		for (const entry of node) {
			const hit = find(entry)
			if (hit) return hit
		}
	} else if (node && typeof node === 'object') {
		if (node.id === 'create-portal-account') return node
		for (const value of Object.values(node)) {
			const hit = find(value)
			if (hit) return hit
		}
	}
	return null
}
const action = find(manifest)
const confirm = action.props.config.confirm
const body = confirm.request.body

describe('the Create account action on an organisation', () => {
	it('is drawn only when portaliq is installed and answers available', () => {
		expect(action.visibleWhen).toEqual({
			appInstalled: 'portaliq',
			endpoint: '/apps/portaliq/api/accounts/for-object',
			field: 'available',
			op: 'eq',
			value: true,
		})
	})

	it('posts the organisation to portaliq and names no audience', () => {
		expect(confirm.request.method).toBe('POST')
		expect(confirm.request.url).toBe('/apps/portaliq/api/accounts/for-object')
		expect(body).toMatchObject({
			register: 'dossiq',
			schema: 'kvkCompany',
			objectId: '{objectId}',
		})
		expect(body).not.toHaveProperty('audience')
	})

	it('hands over the KvK number as a claim field', () => {
		expect(body.claimFields.kvkNumber).toBe('kvkNumber')
	})

	it('asks for the contact name and the e-mail address, which becomes the login name', () => {
		const fields = action.props.config.fields.map((field) => field.field)
		expect(fields).toEqual(['displayName', 'email'])
		expect(action.props.config.requireOneOf).toEqual(['email'])
	})

	it("shows portaliq's message", () => {
		expect(confirm.request.answerPath).toBe('message')
	})
})
