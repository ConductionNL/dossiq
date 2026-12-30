/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Wherever a contact moment's channel is named, the webformulier channel reads
 * the portal's name from the app config, and "Web form" when none is set.
 *
 * @spec openspec/specs/portal-channel-label/spec.md#requirement-the-portal-channel-is-named-after-the-portal
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const layout = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/menu-layout.simple.json'), 'utf8'),
)
const widgets = layout.pages.find((page) => page.id === 'CaseDetail')
	.configAppend.widgets
const contactCard = widgets.find(
	(widget) => widget.id === 'case-contact-moments-card',
)
const conversation = widgets.find(
	(widget) => widget.content?.channelField === 'notificationChannel',
)

describe('the portal channel is named after the portal', () => {
	it('reads the portal name, else "Web form", in the contact-moments table', () => {
		const channel = contactCard.content.columns.find(
			(column) => column.key === 'notificationChannel',
		)
		expect(channel.enumLabels.webformulier).toBe('config:portalName|Web form')
	})

	it('reads the portal name, else "Web form", on the conversation chips', () => {
		expect(conversation.content.channelMap.webformulier).toBe(
			'config:portalName|Web form',
		)
	})
})
