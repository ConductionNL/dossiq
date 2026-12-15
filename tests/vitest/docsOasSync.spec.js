/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The docs site's API reference (Redocusaurus, `/api`) reads
 * docs/static/oas/dossiq.json. It used to be an empty stub with no paths;
 * docs/scripts/sync-oas.mjs now copies the app's openapi.json there before
 * every docs start and build (dossiq#442).
 */

import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { syncOas } from '../../docs/scripts/sync-oas.mjs'

const ROOT = path.resolve(__dirname, '..', '..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))

describe('the docs API reference', () => {
	it("is the app's own OpenAPI description, not an empty stub", () => {
		const shipped = read('docs/static/oas/dossiq.json')
		expect(Object.keys(shipped.paths ?? {}).length).toBeGreaterThan(0)
		// The release bump stamps openapi.json's info.version without touching this copy, and
		// sync-oas.mjs refreshes it before every docs build, so the version alone may lag.
		const withoutVersion = (oas) => ({
			...oas,
			info: { ...oas.info, version: undefined },
		})
		expect(withoutVersion(shipped)).toEqual(withoutVersion(read('openapi.json')))
	})

	it('is refreshed before every docs start and build', () => {
		const scripts = read('docs/package.json').scripts
		expect(scripts.prebuild).toBe('node scripts/sync-oas.mjs')
		expect(scripts.prestart).toBe('node scripts/sync-oas.mjs')
	})
})

describe('syncOas', () => {
	it('copies the description into a static/oas folder it creates', () => {
		const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'oas-'))
		const source = path.join(dir, 'openapi.json')
		const target = path.join(dir, 'static', 'oas', 'dossiq.json')
		fs.writeFileSync(source, '{"openapi":"3.0.3","paths":{"/a":{}}}')

		expect(syncOas(source, target)).toBe(true)
		expect(fs.readFileSync(target, 'utf8')).toBe(fs.readFileSync(source, 'utf8'))
	})

	it('keeps the committed copy when there is no openapi.json', () => {
		const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'oas-'))
		const target = path.join(dir, 'dossiq.json')
		fs.writeFileSync(target, '{"kept":true}')

		expect(syncOas(path.join(dir, 'missing.json'), target)).toBe(false)
		expect(fs.readFileSync(target, 'utf8')).toBe('{"kept":true}')
	})
})
