/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Copies the app's OpenAPI description (the repository root `openapi.json`)
 * to `static/oas/dossiq.json`, the file the Redocusaurus `/api` route reads
 * (docusaurus.config.js). Runs before `start` and `build`, so the published
 * API reference is the app's own description and never a stale or empty stub.
 *
 * When the root file is absent (a docs-only checkout) the committed copy is
 * left as it is and the build carries on.
 *
 * @spec dossiq#442
 */

import { copyFileSync, existsSync, mkdirSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))

/**
 * Copy the source description to the target, when the source exists.
 *
 * @param {string} source The app's openapi.json.
 * @param {string} target The docs' static/oas file.
 * @return {boolean} True when the file was copied.
 */
export function syncOas(source, target) {
	if (existsSync(source) === false) {
		return false
	}
	mkdirSync(dirname(target), { recursive: true })
	copyFileSync(source, target)
	return true
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	const source = resolve(here, '..', '..', 'openapi.json')
	const target = resolve(here, '..', 'static', 'oas', 'dossiq.json')
	const copied = syncOas(source, target)
	process.stdout.write(copied
		? 'sync-oas: static/oas/dossiq.json refreshed from openapi.json\n'
		: 'sync-oas: no openapi.json next to docs/, keeping the committed copy\n')
}
