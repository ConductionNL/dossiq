/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqAanbesteding draws, under Wie, the notice that the bids stay
 * confidential until the award: only the evaluation team sees the prices and
 * the scores. The tender case type lists it in its side column.
 *
 * @spec openspec/changes/tenders-run-on-the-tender-case-type/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
const caseDetail = readJson('src', 'menu-layout.simple.json').pages.find((page) => page.id === 'CaseDetail').config
const notice = caseDetail.sideColumn.find((entry) => typeof entry === 'object' && entry.id === 'side-tender-confidential')
const tenderType = readJson('lib', 'Settings', 'packages', 'aanbesteding', 'case-type.json').caseType
const nl = readJson('l10n', 'nl.json').translations

describe('DqAanbesteding side column', () => {
	it('lists Termijn, Wie and the confidentiality notice before Status', () => {
		expect(tenderType.sideCards).toEqual(['case-tile-deadline', 'side-social-people', 'side-tender-confidential', 'case-banner-stack'])
	})

	it('says the bids stay confidential until the award, on a tender only', () => {
		expect(notice.type).toBe('banner')
		expect(notice.visibleWhen).toEqual({ field: '@context.caseType.tenderChain', op: 'eq', value: true })
		expect(notice.content.icon).toBe('LockOutline')
		expect(nl[notice.content.lead]).toBe('Inschrijvingen zijn vertrouwelijk tot de gunning.')
		expect(nl[notice.content.text]).toBe('Alleen het beoordelingsteam ziet de prijzen en de scores.')
	})
})
