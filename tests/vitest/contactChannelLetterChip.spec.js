/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case's conversation widget offers the paper letter as a channel: the
 * chip map names `brief` "Letter" (Dutch "Brief") and gives it an icon, and
 * the logging form lists it beside the other channels.
 *
 * @spec openspec/specs/contact-channel-letter/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const layout = fs.readFileSync(
	path.join(ROOT, 'src', 'menu-layout.simple.json'),
	'utf8',
)
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n', 'source', 'nl.json'), 'utf8'),
).translations

/**
 * Every object in the layout that has the given key.
 *
 * @param {*} node A layout node.
 * @param {string} key The key to look for.
 * @param {Array<object>} found The objects found so far.
 * @return {Array<object>} The objects.
 */
function withKey(node, key, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => withKey(child, key, found))
	} else if (node && typeof node === 'object') {
		if (key in node) {
			found.push(node)
		}
		Object.values(node).forEach((child) => withKey(child, key, found))
	}
	return found
}

describe('the paper letter as a conversation channel', () => {
	const conversation = withKey(JSON.parse(layout), 'channelMap').filter(
		(content) => content.channelMap.brief,
	)

	it('is a chip of the resident conversation, labelled Letter', () => {
		expect(conversation).toHaveLength(1)
		expect(conversation[0].channelMap.brief).toBe('Letter')
		expect(conversation[0].channelIcons.brief).toBe('EmailOpenOutline')
	})

	it('reads "Brief" in Dutch', () => {
		expect(nl.Letter).toBe('Brief')
	})
})
