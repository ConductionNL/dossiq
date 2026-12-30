/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The access-purpose dialog's intro, as the manifest declares it: the reader
 * is told they are not this case's handler, and that their purpose is
 * recorded with their name and the time.
 *
 * @spec openspec/specs/case-access-purpose/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)

/**
 * Every `accessPurpose` dialog the manifest declares, wherever it sits.
 *
 * @param {*} node A part of the manifest.
 * @param {object[]} found The dialogs found so far.
 * @return {object[]} The dialogs.
 */
function accessPurposeDialogs(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => accessPurposeDialogs(child, found))
	} else if (node !== null && typeof node === 'object') {
		Object.entries(node).forEach(([key, value]) => {
			if (key === 'accessPurpose' && value !== null && typeof value === 'object') {
				found.push(value)
			}
			accessPurposeDialogs(value, found)
		})
	}
	return found
}

describe('case-access-purpose: the intro', () => {
	const dialogs = accessPurposeDialogs(manifest)

	it('declares the access-purpose dialog', () => {
		expect(dialogs.length).toBeGreaterThan(0)
	})

	it('says the reader is not the handler and that the purpose is recorded with name and time', () => {
		dialogs.forEach((dialog) => {
			expect(dialog.description).toMatch(/not this case's handler/)
			expect(dialog.description).toMatch(/recorded with your name and the time/)
		})
	})
})
