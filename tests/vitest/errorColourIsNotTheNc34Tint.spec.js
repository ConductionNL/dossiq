/**
 * Nextcloud 34 made `--color-error` the pale error background (#FFE7E7 light),
 * so error text drawn in it reads at about 1.2:1 and an error edge vanishes.
 * Text takes `--color-error-text`, edges `--color-element-error`, each with a
 * `--color-error` fallback for older Nextcloud. A bare `--color-error` stays
 * allowed only as a pale fill under `--color-error-text` ink.
 */
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const SRC = path.resolve(__dirname, '../../src')

function files(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
		const full = path.join(dir, e.name)
		if (e.isDirectory()) {
			return files(full)
		}
		return /\.(vue|css|scss)$/.test(e.name) ? [full] : []
	})
}

const sources = files(SRC).map((f) => [
	path.relative(SRC, f),
	fs.readFileSync(f, 'utf8'),
])

describe('dossiq error colours on Nextcloud 34', () => {
	it('no style draws text in the bare --color-error', () => {
		const offenders = sources
			.filter(([, css]) =>
				/(^|[\s;{])color:\s*var\(--color-error[,)]/m.test(css),
			)
			.map(([f]) => f)
		expect(offenders).toEqual([])
	})

	it('no border or outline is drawn in the bare --color-error', () => {
		const offenders = sources
			.filter(([, css]) =>
				/(border|outline)[\w-]*:[^;]*(?<!element-error, )var\(--color-error[,)]/.test(
					css,
				),
			)
			.map(([f]) => f)
		expect(offenders).toEqual([])
	})
})
