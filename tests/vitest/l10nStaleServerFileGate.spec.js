/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `npm run check:l10n-js` exits 1 and names `l10n/nl.json` when `l10n/source/nl.json` changed
 * and the server catalogue was not regenerated, and passes once it is.
 *
 * @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-a-stale-server-file-fails-the-gate
 */

import { spawnSync } from 'child_process'
import fs from 'fs'
import os from 'os'
import path from 'path'
import { afterAll, describe, expect, it } from 'vitest'

const repo = path.resolve(__dirname, '../..')
const root = fs.mkdtempSync(path.join(os.tmpdir(), 'l10n-stale-'))

/**
 * Run the build script in the temp tree.
 *
 * @param {string[]} args The script's arguments
 * @return {{status: number, output: string}} The exit status and what it printed
 */
function build(args = []) {
	const result = spawnSync(process.execPath, ['scripts/build-l10n-js.js', ...args], {
		cwd: root,
		encoding: 'utf8',
	})
	return { status: result.status, output: `${result.stdout}${result.stderr}` }
}

/**
 * Write the Dutch source catalogue.
 *
 * @param {string} dutch The Dutch text of the one key
 * @return {void}
 */
function writeSource(dutch) {
	fs.writeFileSync(
		path.join(root, 'l10n/source/nl.json'),
		JSON.stringify({ translations: { Closed: dutch } }),
	)
}

afterAll(() => {
	fs.rmSync(root, { recursive: true, force: true })
})

describe('the stale server catalogue gate', () => {
	it('passes when generated and fails, naming l10n/nl.json, once the source changes', () => {
		// The app's own build script, its manifest and info.xml, over a tree with one PHP-translated key.
		fs.mkdirSync(path.join(root, 'scripts'))
		for (const file of fs.readdirSync(path.join(repo, 'scripts'))) {
			if (/\.(js|json)$/.test(file)) {
				fs.copyFileSync(path.join(repo, 'scripts', file), path.join(root, 'scripts', file))
			}
		}
		fs.mkdirSync(path.join(root, 'appinfo'))
		fs.copyFileSync(path.join(repo, 'appinfo/info.xml'), path.join(root, 'appinfo/info.xml'))
		fs.mkdirSync(path.join(root, 'l10n/source'), { recursive: true })
		fs.mkdirSync(path.join(root, 'lib'))
		fs.writeFileSync(path.join(root, 'lib/Greeting.php'), '<?php\n$l->t("Closed");\n')
		fs.symlinkSync(path.join(repo, 'node_modules'), path.join(root, 'node_modules'))
		fs.writeFileSync(
			path.join(root, 'l10n/source/en.json'),
			JSON.stringify({ translations: { Closed: 'Closed' } }),
		)
		writeSource('Afgesloten')

		expect(build().status).toBe(0)
		expect(build(['--check']).status).toBe(0)

		writeSource('Gesloten')
		const stale = build(['--check'])

		expect(stale.status).toBe(1)
		expect(stale.output).toContain('Stale generated catalogue: l10n/nl.json')
	})
})
