// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The custom pages left are recorded Tier-4 exceptions (ADR 0003, #514).
 *
 * A page is manifest config over typed primitives (ADR-024). The six pages
 * below cannot be, and each says why in the manifest. A new custom page, or
 * one of these without its reason, fails here until docs/adr/0003 records it.
 *
 * @spec exclude No capability spec covers which pages are custom; ADR 0003
 *  records the decision and this test holds it.
 */
import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '..', '..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const RECORDED = [
	'CaseTypeFlow',
	'MailIntakeLog',
	'ProcessingRegister',
	'PublicAppointment',
	'PublicFederatedTransfer',
	'PublicStatus',
]

/**
 * Every custom page in the base manifest and its fragments, with its reason.
 *
 * @return {Array<{id: string, reason: string}>} The pages.
 */
function customPages() {
	const sources = [readJson('src', 'manifest.json')]
	const dir = path.join(ROOT, 'src', 'manifest.d')
	for (const file of fs
		.readdirSync(dir)
		.filter((f) => f.endsWith('.json'))
		.sort()) {
		sources.push(readJson('src', 'manifest.d', file))
	}

	const pages = []
	for (const source of sources) {
		const fragmentReason = source?._meta?.['why-custom'] ?? ''
		for (const page of source.pages ?? []) {
			if (page.type === 'custom') {
				pages.push({
					id: page.id,
					reason: `${page._note ?? ''} ${fragmentReason}`.trim(),
				})
			}
		}
	}

	return pages
}

describe('custom pages', () => {
	it('are exactly the recorded Tier-4 exceptions', () => {
		expect(
			customPages()
				.map((p) => p.id)
				.sort(),
		).toEqual(RECORDED)
	})

	it('each say in the manifest why no typed page carries them', () => {
		for (const page of customPages()) {
			expect(page.reason.length, `${page.id} has no reason`).toBeGreaterThan(
				40,
			)
		}
	})

	it('are each named in ADR 0003', () => {
		const adr = fs.readFileSync(
			path.join(ROOT, 'docs', 'adr', '0003-custom-pages-tier-4-exceptions.md'),
			'utf8',
		)
		for (const id of RECORDED) {
			expect(adr).toContain(`\`${id}\``)
		}
	})
})
