// @vitest-environment jsdom
/**
 * @nextcloud/l10n 4 reads a t() call's options from the fourth argument.
 *
 * Version 4 removed the `t(app, text, placeholders, number, options)` form, so
 * a call that passes `undefined` fourth and `{ escape: false }` fifth silently
 * escapes its placeholders again (a name with `&` reads `&amp;`). These tests
 * pin the new shape: on the call sites themselves and over all of src/.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

const calls = []

vi.mock('@nextcloud/l10n', async (importOriginal) => {
	const real = await importOriginal()
	const translate = (...args) => {
		calls.push(args)
		return real.translate(...args)
	}
	return { ...real, translate, t: translate }
})

vi.mock('@nextcloud/dialogs', () => ({
	showConfirmation: vi.fn(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

const { deleteRefusalText } = await import('../../src/utils/reusableSteps.js')

/**
 * Every .js and .vue file under a directory.
 *
 * @param {string} dir The directory.
 * @return {Array<string>} The file paths.
 */
function sourceFiles(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return sourceFiles(full)
		}
		return /\.(js|vue)$/.test(entry.name) ? [full] : []
	})
}

describe('translation calls use the @nextcloud/l10n 4 signatures', () => {
	it('passes the no-escape option of a refusal as the fourth argument', () => {
		calls.length = 0
		const text = deleteRefusalText(
			{ reason: 'in_use', usedBy: 'Bouw & Wonen' },
			'Check A & B',
		)

		expect(text).toContain('Check A & B')
		const call = calls.find((args) => String(args[1]).startsWith('Not deleted:'))
		expect(call).toBeDefined()
		expect(call).toHaveLength(4)
		expect(call[3]).toEqual({ escape: false })
	})

	it('has no call left that passes undefined before its options', () => {
		const root = path.resolve(__dirname, '../../src')
		const offenders = sourceFiles(root).filter((file) =>
			/undefined,\s*\{\s*escape\s*:/.test(fs.readFileSync(file, 'utf8')),
		)

		expect(offenders.map((file) => path.relative(root, file))).toEqual([])
	})
})
