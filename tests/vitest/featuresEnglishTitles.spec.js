// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Every feature on Features and roadmap has an English name in `title`;
 * the Dutch name lives in `title_nl` (dossiq#6033). Only product names that
 * read the same in both languages may repeat the Dutch name.
 *
 * @spec openspec/specs/features-roadmap/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const SAME_IN_BOTH = ['Multi-tenant SaaS', 'DSO / Omgevingsloket']
const DUTCH_WORDS =
	/\b(en|met|naar|koppeling|bewaking|maken|zaken)\b|-koppeling|ingebrekestelling/i

for (const file of ['openspec/features.overlay.json', 'docs/features.json']) {
	const features = JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))

	describe(`English feature names in ${file}`, () => {
		it('does not copy the Dutch name into title', () => {
			const copied = features
				.filter(
					(entry) =>
						entry.title === entry.title_nl
						&& !SAME_IN_BOTH.includes(entry.title),
				)
				.map((entry) => entry.slug)
			expect(copied).toEqual([])
		})

		it('has no Dutch words in an English title', () => {
			const dutch = features
				.filter(
					(entry) =>
						!SAME_IN_BOTH.includes(entry.title)
						&& DUTCH_WORDS.test(entry.title),
				)
				.map((entry) => entry.title)
			expect(dutch).toEqual([])
		})
	})
}
