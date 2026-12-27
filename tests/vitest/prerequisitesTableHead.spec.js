// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every Prerequisites table opens with the same three column headings: what
 * the rows are, what each does, and whether it is here.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))

const { default: PrerequisitesTableHead } =
	await import('../../src/views/settings/tabs/PrerequisitesTableHead.vue')

describe('PrerequisitesTableHead', () => {
	it('heads the table with the label and the two shared columns, each a column header', () => {
		const table = document.createElement('table')
		document.body.appendChild(table)
		const wrapper = mount(PrerequisitesTableHead, {
			props: { label: 'App' },
			attachTo: table,
		})

		const headings = wrapper.findAll('th')
		expect(headings.map((th) => th.text())).toEqual([
			'App',
			'What it does',
			'Here',
		])
		expect(headings.every((th) => th.attributes('scope') === 'col')).toBe(true)
		wrapper.unmount()
	})
})
