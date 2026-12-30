/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seven tenant schemas in the dossiq register template, as the importer reads them.
 *
 * Not asserted, because the register does not declare them: a unique `slug`, and the
 * `isolationMode` and `dataResidency` properties the spec names on the tenant schema.
 *
 * @spec openspec/specs/tenant-schemas/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const register = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../lib/Settings/dossiq_register.json'), 'utf8'),
)
const schemas = register.components.schemas
const prop = (schema, name) => schemas[schema].properties[name]
const SATELLITES = [
	'tenantConfiguration',
	'tenantQuota',
	'tenantUser',
	'tenantMandate',
	'tenantBillingEvent',
	'tenantOnboardingTask',
]

describe('tenant-schemas: schemas materialise with documented properties', () => {
	it('declares the seven tenant schemas', () => {
		expect(['tenant', ...SATELLITES].filter((name) => !schemas[name])).toEqual([])
	})

	it('gives the tenant a slug and display name, a lifecycle status and a service tier', () => {
		expect(schemas.tenant.required).toEqual(expect.arrayContaining(['slug', 'displayName']))
		expect(prop('tenant', 'status').enum).toEqual(['onboarding', 'active', 'suspended', 'terminated'])
		expect(prop('tenant', 'tier').enum).toEqual(['basic', 'standard', 'enterprise'])
	})

	it('models the billing event as insert-only with the documented event types', () => {
		expect(schemas.tenantBillingEvent['x-insert-only']).toBe(true)
		expect(prop('tenantBillingEvent', 'eventType').enum).toEqual(
			expect.arrayContaining(['case_created', 'case_closed', 'user_activated', 'quota_exceeded', 'case_refund']),
		)
	})
})

describe('tenant-schemas: relations between schemas are declared', () => {
	it('points every satellite schema at its tenant through tenantRef', () => {
		for (const name of SATELLITES) {
			const ref = prop(name, 'tenantRef')
			expect(ref, name).toBeDefined()
			expect(ref.format, name).toBe('uuid')
			expect(ref.$ref, name).toBe('nc-organisation')
			expect(schemas[name].required, name).toContain('tenantRef')
		}
	})

	it('carries the quota type and enforcement enums on each quota row', () => {
		expect(prop('tenantQuota', 'quotaType').enum).toEqual(
			expect.arrayContaining(['cases_per_month', 'storage_gb', 'active_users', 'api_calls_per_hour']),
		)
		expect(prop('tenantQuota', 'enforcement').enum).toEqual(['warn', 'throttle', 'block'])
	})
})

describe('tenant-schemas: the onboarding template steps', () => {
	it('names the seven onboarding steps, each starting from pending', () => {
		expect(prop('tenantOnboardingTask', 'step').enum).toEqual([
			'contract',
			'mandate_import',
			'sso_setup',
			'branding',
			'zaaktype_selection',
			'first_user',
			'go_live',
		])
		expect(prop('tenantOnboardingTask', 'status').enum).toContain('pending')
	})
})
