/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The l10n gate (`npm run test:l10n`) fails on an English key that has no Dutch entry,
 * names the key, and passes when the Dutch entry is there.
 *
 * @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-coverage-check-is-automated
 */

import { spawnSync } from 'child_process'
import fs from 'fs'
import os from 'os'
import path from 'path'
import { afterEach, describe, expect, it } from 'vitest'

const gate = path.resolve(__dirname, '../l10n/check-l10n.js')
const trees = []

/**
 * A minimal app tree: one view that wraps one string, and the two catalogues.
 *
 * @param {object} nl The Dutch translations
 * @return {string} The tree's root
 */
function tree(nl) {
	const root = fs.mkdtempSync(path.join(os.tmpdir(), 'l10n-gate-'))
	trees.push(root)
	fs.mkdirSync(path.join(root, 'src'))
	fs.mkdirSync(path.join(root, 'l10n/source'), { recursive: true })
	fs.writeFileSync(path.join(root, 'package.json'), JSON.stringify({ name: 'dossiq' }))
	fs.writeFileSync(
		path.join(root, 'src/View.vue'),
		"<template><span>{{ t('dossiq', 'Closed') }}</span></template>\n",
	)
	fs.writeFileSync(
		path.join(root, 'l10n/source/en.json'),
		JSON.stringify({ translations: { Closed: 'Closed' } }),
	)
	fs.writeFileSync(path.join(root, 'l10n/source/nl.json'), JSON.stringify({ translations: nl }))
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

describe('the l10n coverage gate', () => {
	it('fails and names an English key that has no Dutch entry', () => {
		const { status, output } = run(tree({}))

		expect(status).toBe(1)
		expect(output).toContain('MISSING a Dutch translation in nl.json')
		expect(output).toContain('Closed')
	})

	it('passes when the Dutch entry is there', () => {
		const { status, output } = run(tree({ Closed: 'Afgesloten' }))

		expect(output).toContain('l10n-check: OK')
		expect(status).toBe(0)
	})
})
