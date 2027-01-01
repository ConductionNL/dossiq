/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The KCC-werkplek Integration section of the admin settings draws the controls
 * that set how callers are identified, how many cases the voorblad lists, which
 * words flag sentiment and when the belplan overflows, and each one saves under
 * a key the backend keeps.
 *
 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { contactCentreFields } from '../../src/views/settings/adminFields.js'

const configKeys = fs.readFileSync(
	path.resolve(__dirname, '../../lib/Service/Settings/ConfigKeys.php'),
	'utf8',
)

/**
 * The translate the fields call.
 *
 * @param {string} app The app id.
 * @param {string} text The text.
 * @return {string} The text.
 */
function t(app, text) {
	return text
}

const CONTROLS = {
	'the identification threshold': 'identification_score_threshold',
	'the voorblad limit': 'max_zaken_voorblad',
	'the sentiment trigger words': 'sentiment_trigger_words',
	'the belplan overflow waiting time': 'belplan_overflow_threshold_wachttijd',
	'the belplan overflow queue length':
		'belplan_overflow_threshold_wachtrij_lengte',
}

describe('the KCC integration settings', () => {
	const fields = contactCentreFields(t)

	it.each(Object.entries(CONTROLS))(
		'draws %s as a control with a label',
		(_name, key) => {
			const field = fields.find((candidate) => candidate.key === key)
			expect(field, `no control for ${key}`).toBeDefined()
			expect(field.label).toBeTruthy()
		},
	)

	it.each(Object.entries(CONTROLS))(
		'saves %s under a key the backend keeps',
		(_name, key) => {
			expect(configKeys).toContain(`'${key}'`)
		},
	)
})
