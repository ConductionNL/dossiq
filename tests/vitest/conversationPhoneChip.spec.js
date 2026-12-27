/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A phone message in the case's resident thread: its chip names the channel
 * "Telefoon" and carries the phone icon.
 *
 * @spec openspec/specs/conversation-channel-icons/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const simple = read('src/menu-layout.simple.json')
const nl = read('l10n/source/nl.json').translations
const icons = fs.readFileSync(path.join(ROOT, 'src/icons.js'), 'utf8')

const find = (node) => {
	if (Array.isArray(node)) {
		for (const entry of node) {
			const hit = find(entry)
			if (hit) return hit
		}
	} else if (node && typeof node === 'object') {
		if (node.id === 'case-resident-thread' && node.content) return node
		for (const value of Object.values(node)) {
			const hit = find(value)
			if (hit) return hit
		}
	}
	return null
}
const thread = find(simple).content

describe('a phone message in the resident thread', () => {
	it('names the channel "Telefoon" in Dutch', () => {
		expect(thread.channelField).toBe('notificationChannel')
		expect(thread.channelMap.phone).toBe('Phone')
		expect(nl.Phone).toBe('Telefoon')
	})

	it('carries the phone icon, which the app registers', () => {
		expect(thread.channelIcons.phone).toBe('Phone')
		expect(icons).toMatch(/^\s+Phone,$/m)
	})

	it('has an icon for every channel it names', () => {
		for (const channel of Object.keys(thread.channelMap)) {
			expect(thread.channelIcons[channel], channel).toBeTruthy()
		}
	})
})
