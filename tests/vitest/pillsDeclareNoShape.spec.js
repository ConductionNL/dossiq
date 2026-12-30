/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A status, priority or label pill is the library tag. A pill class that sits
 * on `cn-status-badge` declares no shape of its own (padding, corner, size,
 * weight, line height); a rule that colours it sets `--cn-status-badge-ink`.
 * Whether the board look then draws the tag at 13px/600/12px/21px is the
 * library's CSS and is not run here.
 *
 * @spec openspec/specs/dossiq-pills-library-tag/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '../../src')

/** Every .vue file under src. */
function vueFiles(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return vueFiles(full)
		}
		return entry.name.endsWith('.vue') ? [full] : []
	})
}

const SHAPE = /(^|[;{\s])(padding[a-z-]*|border-radius|font-size|font-weight|line-height|height|min-height)\s*:/

/** The pill classes a file puts on a library tag, with the style block's text. */
function pills(source) {
	const found = new Set()
	for (const match of source.matchAll(/class="([a-z0-9_-]+)\s[^"]*\bcn-status-badge\b/gi)) {
		found.add(match[1])
	}
	return [...found]
}

/**
 * The declaration bodies of rules whose selector names the class, as `.name`
 * or, nested in SCSS, as `&__suffix`.
 */
function ruleBodies(style, name) {
	const nested = name.includes('__') ? `&__${name.split('__').slice(1).join('__')}` : null
	const bodies = []
	for (const match of style.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
		const selector = match[1]
		const named = new RegExp(`\\.${name}(?![\\w-])`).test(selector)
		const isNested = nested !== null && new RegExp(`${nested.replace('&', '&')}(?![\\w-])`).test(selector)
		if (named || isNested) {
			bodies.push(match[2])
		}
	}
	return bodies
}

describe('a pill is the library tag and declares no shape', () => {
	const files = vueFiles(SRC).filter((file) => /cn-status-badge/.test(fs.readFileSync(file, 'utf8')))

	it('finds the pills to check', () => {
		expect(files.length).toBeGreaterThan(0)
	})

	for (const file of files) {
		const source = fs.readFileSync(file, 'utf8')
		const style = (source.match(/<style[^>]*>([\s\S]*?)<\/style>/g) || []).join('\n')
		for (const name of pills(source)) {
			it(`${path.relative(SRC, file)}: .${name} sets no padding, corner, size, weight or line height`, () => {
				const offending = ruleBodies(style, name).filter((body) => SHAPE.test(body))
				expect(offending).toEqual([])
			})
		}
	}
})
