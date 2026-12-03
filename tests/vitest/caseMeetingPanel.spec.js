/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * social-domain-consent-and-safeguards 5.2: the Case meeting tab opens with
 * board DqSocialDomain's Multidisciplinair overleg panel (when, who, consent
 * per external party, the report), read from GET /api/cases/{id}/case-meeting,
 * with every meeting of the case listed under it.
 *
 * @spec openspec/changes/social-domain-consent-and-safeguards/tasks.md#5.2
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
const page = readJson('src', 'menu-layout.simple.json').pages.find((entry) => entry.id === 'CaseDetail')
const tab = page.configPatch.widgets['case-panels'].content.tabs.find((entry) => entry.id === 'case-social-meetings')
const panel = page.configAppend.widgets.find((widget) => widget.id === 'case-social-meeting-panel')
const routes = fs.readFileSync(path.join(ROOT, 'appinfo', 'routes.php'), 'utf8')
const en = readJson('l10n', 'en.json').translations
const nl = readJson('l10n', 'nl.json').translations

describe('the Case meeting tab draws the meeting panel', () => {
	it('stacks the panel over the list of meetings, behind the sociaal-domein permission', () => {
		expect(tab.widgetIds).toEqual(['case-social-meeting-panel', 'case-social-meetings'])
		expect(tab.permission).toBe('sociaal-domein')
	})

	it('reads every section from the case-meeting endpoint the app routes', () => {
		expect(routes).toContain("'url' => '/api/cases/{caseId}/case-meeting'")
		const paths = panel.content.sections.map((section) => section.endpointSource.responsePath)
		expect(paths).toEqual(['meeting', 'meeting', 'withoutConsent', 'withConsent', 'anonymisedReport', 'report'])
		for (const section of panel.content.sections) {
			expect(section.endpointSource.url).toBe('/apps/dossiq/api/cases/@objectId/case-meeting')
		}
	})

	it('warns where a party has no consent, in the board\'s words', () => {
		const warning = panel.content.sections[2]
		expect(warning.presentation).toBe('notice')
		expect(warning.variant).toBe('warning')
		expect(nl[warning.title]).toBe('Geen toestemming voor gegevensdeling met {organisation}.')
		expect(nl[warning.lead]).toBe('Het overleg gaat door en wordt gelogd als zonder vastgelegde toestemming. Het verslag wordt geanonimiseerd voordat het wordt gedeeld.')
		expect(nl[panel.content.sections[4].title]).toBe('Verslag, geanonimiseerd')
		expect(nl[panel.title]).toBe('Multidisciplinair overleg')
	})

	it('has every string in English and Dutch', () => {
		const strings = [panel.title, ...panel.content.sections.flatMap((s) => [s.label, s.title, s.lead, s.text, s.emptyText, s.errorText])]
			.filter((text) => typeof text === 'string' && text !== '' && !text.startsWith('{'))
		for (const text of strings) {
			expect(en[text], text).toBe(text)
			expect(nl[text], text).toBeTruthy()
		}
	})
})
