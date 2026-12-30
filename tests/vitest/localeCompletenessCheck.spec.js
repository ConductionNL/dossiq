// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-coverage-check-is-automated
// @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-dutch-literal-key-is-rejected
//
// Runs the real tests/l10n/check-l10n.js (what `npm run test:l10n` runs) in a
// throwaway app tree, so what is asserted is its exit code and its report.

import { spawnSync } from 'child_process'
import fs from 'fs'
import os from 'os'
import path from 'path'
import { afterEach, describe, expect, it } from 'vitest'

const SCRIPT = path.resolve(__dirname, '../l10n/check-l10n.js')
const roots = []

/**
 * Builds a one-file app whose source calls t() with the given keys.
 *
 * @param {string[]} used the keys the source file passes to t()
 * @param {object} en the English source catalogue
 * @param {object} nl the Dutch source catalogue
 * @return {string} the app root
 */
function appWith(used, en, nl) {
	const root = fs.mkdtempSync(path.join(os.tmpdir(), 'dossiq-l10n-'))
	roots.push(root)
	fs.mkdirSync(path.join(root, 'src'))
	fs.mkdirSync(path.join(root, 'l10n', 'source'), { recursive: true })
	fs.writeFileSync(
		path.join(root, 'src', 'view.js'),
		used.map((key) => `t('dossiq', '${key}')`).join('\n') + '\n',
	)
	fs.writeFileSync(
		path.join(root, 'l10n', 'source', 'en.json'),
		JSON.stringify({ translations: en }),
	)
	fs.writeFileSync(
		path.join(root, 'l10n', 'source', 'nl.json'),
		JSON.stringify({ translations: nl }),
	)
	return root
}

/**
 * Runs the check inside an app root.
 *
 * @param {string} root the app root
 * @return {{status: number, report: string}} exit code and combined output
 */
function check(root) {
	const run = spawnSync(process.execPath, [SCRIPT], {
		cwd: root,
		env: { ...process.env, L10N_APP_ID: 'dossiq' },
		encoding: 'utf8',
	})
	return { status: run.status, report: run.stdout + run.stderr }
}

afterEach(() => {
	while (roots.length > 0) {
		fs.rmSync(roots.pop(), { recursive: true, force: true })
	}
})

describe('npm run test:l10n', () => {
	it('fails naming a key that en.json has and nl.json lacks', () => {
		const root = appWith(['Closed', 'Open'], { Closed: 'Closed', Open: 'Open' }, { Open: 'Open' })
		const { status, report } = check(root)
		expect(status).toBe(1)
		expect(report).toContain('MISSING a Dutch translation in nl.json')
		expect(report).toContain('"Closed"')
	})

	it('fails on a key whose Dutch value is empty', () => {
		const root = appWith(['Closed'], { Closed: 'Closed' }, { Closed: '' })
		const { status, report } = check(root)
		expect(status).toBe(1)
		expect(report).toContain('EMPTY value')
		expect(report).toContain('"Closed"')
	})

	it('passes when every key has a Dutch translation', () => {
		const root = appWith(['Closed'], { Closed: 'Closed' }, { Closed: 'Afgesloten' })
		const { status, report } = check(root)
		expect(report).toContain('no missing Dutch translations')
		expect(status).toBe(0)
	})

	it('rejects a Dutch word used as the key, with the same text on both sides', () => {
		const root = appWith(['Afgesloten'], { Afgesloten: 'Afgesloten' }, { Afgesloten: 'Afgesloten' })
		fs.mkdirSync(path.join(root, 'tests', 'l10n'), { recursive: true })
		fs.writeFileSync(
			path.join(root, 'tests', 'l10n', 'language-neutral-keys.json'),
			JSON.stringify({ keys: [] }),
		)
		const { status, report } = check(root)
		expect(status).toBe(1)
		expect(report).toContain('"Afgesloten"')
		expect(report).toContain('English VALUE')
	})

	it('accepts the English source key mapped to the Dutch text', () => {
		const root = appWith(['Closed'], { Closed: 'Closed' }, { Closed: 'Afgesloten' })
		fs.mkdirSync(path.join(root, 'tests', 'l10n'), { recursive: true })
		fs.writeFileSync(
			path.join(root, 'tests', 'l10n', 'language-neutral-keys.json'),
			JSON.stringify({ keys: [] }),
		)
		expect(check(root).status).toBe(0)
	})
})
