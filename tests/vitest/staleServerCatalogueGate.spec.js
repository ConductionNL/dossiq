// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// @spec openspec/specs/frontend-locale-completeness/spec.md#scenario-a-stale-server-file-fails-the-gate
//
// `npm run check:l10n-js` runs `node scripts/build-l10n-js.js --check`. The
// check runs here against a throwaway copy of the build script with one
// locale, so the real catalogues are never touched.

import { spawnSync } from 'child_process'
import fs from 'fs'
import os from 'os'
import path from 'path'
import { afterAll, beforeAll, describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const KEY = 'Probe key for the stale server file gate'

let work

/**
 * Run the build script in the throwaway app.
 *
 * @param {string[]} args Arguments for the script.
 * @return {object} The finished process.
 */
function build(args) {
	return spawnSync(
		process.execPath,
		[path.join(work, 'scripts', 'build-l10n-js.js'), ...args],
		{ cwd: work, encoding: 'utf8' },
	)
}

/**
 * Change one translation in the throwaway nl source catalogue.
 *
 * @param {string} value The Dutch text of the probe key.
 */
function setProbeTranslation(value) {
	const file = path.join(work, 'l10n', 'source', 'nl.json')
	const doc = JSON.parse(fs.readFileSync(file, 'utf8'))
	doc.translations[KEY] = value
	fs.writeFileSync(file, JSON.stringify(doc, null, 4))
}

describe('check:l10n-js on a stale server catalogue', () => {
	beforeAll(() => {
		work = fs.mkdtempSync(path.join(os.tmpdir(), 'dossiq-l10n-gate-'))
		fs.cpSync(path.join(ROOT, 'scripts'), path.join(work, 'scripts'), {
			recursive: true,
		})
		fs.mkdirSync(path.join(work, 'appinfo'))
		fs.copyFileSync(
			path.join(ROOT, 'appinfo', 'info.xml'),
			path.join(work, 'appinfo', 'info.xml'),
		)
		fs.mkdirSync(path.join(work, 'l10n', 'source'), { recursive: true })
		for (const locale of ['en', 'nl']) {
			fs.copyFileSync(
				path.join(ROOT, 'l10n', 'source', `${locale}.json`),
				path.join(work, 'l10n', 'source', `${locale}.json`),
			)
		}
		fs.symlinkSync(
			path.join(ROOT, 'node_modules'),
			path.join(work, 'node_modules'),
			'dir',
		)
		fs.mkdirSync(path.join(work, 'lib'))
		fs.writeFileSync(
			path.join(work, 'lib', 'Probe.php'),
			`<?php\n$l->t('${KEY}');\n`,
		)
		// A key is a server key only when the English catalogue lists it.
		const enFile = path.join(work, 'l10n', 'source', 'en.json')
		const en = JSON.parse(fs.readFileSync(enFile, 'utf8'))
		en.translations[KEY] = KEY
		fs.writeFileSync(enFile, JSON.stringify(en, null, 4))
		setProbeTranslation('Proefsleutel')
		expect(build([]).status).toBe(0)
	})

	afterAll(() => {
		fs.rmSync(work, { recursive: true, force: true })
	})

	it('passes while the generated files are current', () => {
		expect(build(['--check']).status).toBe(0)
	})

	it('exits 1 naming l10n/nl.json when the source changed and the file was not regenerated', () => {
		setProbeTranslation('Andere proefsleutel')

		const result = build(['--check'])

		expect(result.status).toBe(1)
		expect(result.stderr).toContain('l10n/nl.json')
	})

	it('passes again once the catalogue is regenerated', () => {
		expect(build([]).status).toBe(0)
		expect(build(['--check']).status).toBe(0)
	})
})
