// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The app router uses nextcloud-vue's lean web history: vue-router's own
 * history reads the window scroll when the page is left, forcing a full
 * restyle of the page before the next one can commit (nextcloud-vue#2453).
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

describe('the app router history', () => {
	const source = readFileSync(resolve(__dirname, '../../src/main.js'), 'utf8')

	it('imports createLeanWebHistory from the library', () => {
		expect(source).toMatch(
			/import\s*\{[^}]*\bcreateLeanWebHistory\b[^}]*\}\s*from\s*'@conduction\/nextcloud-vue'/,
		)
	})

	it("builds the router history with it, around vue-router's createWebHistory", () => {
		expect(source).toMatch(
			/history:\s*createLeanWebHistory\(\s*createWebHistory,/,
		)
		expect(source).not.toMatch(/history:\s*createWebHistory\(/)
	})
})
