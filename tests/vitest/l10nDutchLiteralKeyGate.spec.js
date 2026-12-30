/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `npm run test:l10n` refuses a Dutch literal as a translation key (`t('dossiq', 'Afgesloten')`
 * that reads the same in both catalogues) and accepts the English key that `nl.json` maps to Dutch.
 *
 * @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-dutch-literal-key-is-rejected
 */

import { spawnSync } from 'child_process'
import fs from 'fs'
import os from 'os'
import path from 'path'
import { afterEach, describe, expect, it } from 'vitest'

const gate = path.resolve(__dirname, '../l10n/check-l10n.js')
const trees = []

/**
 * A minimal app tree: one view wrapping one string, and the two catalogues.
 *
 * @param {string} key The string the view wraps
 * @param {string} dutch The Dutch value the Dutch catalogue gives it
 * @return {string} The tree's root
 */
function tree(key, dutch) {
	const root = fs.mkdtempSync(path.join(os.tmpdir(), 'l10n-dutch-key-'))
	trees.push(root)
	fs.mkdirSync(path.join(root, 'src'))
	fs.mkdirSync(path.join(root, 'l10n/source'), { recursive: true })
	fs.mkdirSync(path.join(root, 'tests/l10n'), { recursive: true })
	fs.writeFileSync(path.join(root, 'package.json'), JSON.stringify({ name: 'dossiq' }))
	fs.writeFileSync(path.join(root, 'tests/l10n/language-neutral-keys.json'), JSON.stringify({ keys: [] }))
	fs.writeFileSync(
		path.join(root, 'src/View.vue'),
		`<template><span>{{ t('dossiq', '${key}') }}</span></template>\n`,
	)
	fs.writeFileSync(
		path.join(root, 'l10n/source/en.json'),
		JSON.stringify({ translations: { [key]: key } }),
	)
	fs.writeFileSync(
		path.join(root, 'l10n/source/nl.json'),
		JSON.stringify({ translations: { [key]: dutch } }),
	)
	return root
}

/**
 * Run the gate in a tree.
 *
 * @param {string} root The tree
 * @return {{status: number, output: string}} The exit status and what it printed
 */
function run(root) {
	const result = spawnSync(process.execPath, [gate], { cwd: root, encoding: 'utf8' })
	return { status: result.status, output: `${result.stdout}${result.stderr}` }
}

afterEach(() => {
	while (trees.length > 0) {
		fs.rmSync(trees.pop(), { recursive: true, force: true })
	}
})

describe('the Dutch literal key guard of the l10n gate', () => {
	it('rejects a Dutch literal used as the key and names it', () => {
		const { status, output } = run(tree('Afgesloten', 'Afgesloten'))

		expect(status).toBe(1)
		expect(output).toContain('render Dutch to an English reader')
		expect(output).toContain('Afgesloten')
	})

	it('accepts the English key that the Dutch catalogue maps to the Dutch text', () => {
		const { status, output } = run(tree('Closed', 'Afgesloten'))

		expect(output).toContain('l10n-check: OK')
		expect(status).toBe(0)
	})
})
