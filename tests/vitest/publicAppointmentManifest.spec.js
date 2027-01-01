// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The public appointment page is manifest config: a public detail page that
 * reads the token endpoint and offers Cancel only while the appointment is
 * scheduled.
 *
 * @spec openspec/changes/declarative-pages-mixed-public-appointment/specs/appointment-booking/spec.md
 */
import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '..', '..', 'src', 'manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'PublicAppointment')

describe('PublicAppointment manifest page', () => {
	it('is a public detail page, not a custom one', () => {
		expect(page.type).toBe('detail')
		expect(page.public).toBe(true)
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/public/appointments/:id')
	})

	it('reads the appointment for the route token', () => {
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig).toEqual({
			url: '/apps/dossiq/api/public/appointment/{id}',
			recordPath: 'appointment',
		})
	})

	it('shows the date with its time and the status', () => {
		const fields = page.config.widgets[0].content.fields
		expect(fields.find((field) => field.path === 'dateTime').format).toBe('longdatetime')
		expect(Object.keys(fields.find((field) => field.path === 'status').map))
			.toEqual(['scheduled', 'cancelled', 'completed', 'no_show'])
	})

	it('cancels through the token endpoint, only while scheduled', () => {
		const [cancel] = page.config.headerActions
		expect(cancel.method).toBe('POST')
		expect(cancel.url).toBe('/apps/dossiq/api/public/appointment/@objectId/cancel')
		expect(cancel.confirm).toBe(true)
		expect(cancel.visibleWhen).toEqual({ field: 'status', op: 'eq', value: 'scheduled' })
	})
})
