/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every tour step has a title, in English and Dutch.
 *
 * Step 2 of 7 of the getting-started tour had no title, so the popover opened
 * on a bare "2 / 7" and a screen reader announced "Step 2 of 7:" with nothing
 * after the colon (cloud check, 8 October 2026). Steps 3 and 6 had the same
 * gap.
 *
 * @spec openspec/specs/notification-labels/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const manifest = readJson('src', 'manifest.json')
const en = readJson('l10n', 'source', 'en.json').translations
const nl = readJson('l10n', 'source', 'nl.json').translations

// Titles that are the same word in Dutch, so an identical entry is a translation.
// "Flows" is the Dutch menu label as well (the Flows page under Advanced).
const SAME_IN_DUTCH = ['Dashboard', 'Flows']

const steps = (manifest.walkthrough?.tours ?? []).flatMap((tour) =>
	tour.steps.map((step, index) => ({ tour: tour.id, number: index + 1, ...step })),
)

describe('tour step titles', () => {
	it('names step 3 of the getting-started tour "All cases", and reads "Alle zaken" in Dutch', () => {
		const tour = (manifest.walkthrough?.tours ?? []).find(
			(entry) => entry.id === 'dossiq:getting-started',
		)
		expect(tour.steps[2].title).toBe('All cases')
		expect(en['All cases']).toBe('All cases')
		expect(nl['All cases']).toBe('Alle zaken')
	})

	it('finds the steps to check, which is the control', () => {
		expect(steps.length).toBeGreaterThan(5)
	})

	it.each(
		steps.map((step) => [`${step.tour} step ${step.number} (${step.id})`, step]),
	)('%s has a title', (_, step) => {
		expect(typeof step.title === 'string' && step.title.trim() !== '').toBe(true)
	})

	it.each(steps.filter((step) => step.title).map((step) => [step.title]))(
		'"%s" has an English and a Dutch entry',
		(title) => {
			expect(en[title]).toBe(title)
			expect(nl[title]).toBeTruthy()
			if (!SAME_IN_DUTCH.includes(title)) {
				expect(nl[title]).not.toBe(title)
			}
		},
	)
})

describe('the getting-started tour', () => {
	// @e2e openspec/specs/notification-labels/spec.md#step-3-of-the-getting-started-tour
	it('titles step 3 "All cases", in Dutch "Alle zaken"', () => {
		const step = steps.filter((entry) => entry.tour === 'dossiq:getting-started')[2]
		expect(step.title).toBe('All cases')
		expect(en[step.title]).toBe('All cases')
		expect(nl[step.title]).toBe('Alle zaken')
	})
})
