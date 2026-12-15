// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The Required apps section on the Integrations page (REQ-ADMIN-021,
 * dossiq#2452): the manifest mounts it in the page footer with the declared
 * apps, and the section hands those apps and dossiq's translated title to the
 * library's CnLeafDependencySettings, which lists the missing ones.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-page-shows-which-apps-the-connections-need-req-admin-021
 */

import { mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnLeafDependencySettings: {
		name: 'CnLeafDependencySettings',
		props: ['dependencies', 'sectionName', 'sectionDescription'],
		template:
			'<section><h3>{{ sectionName }}</h3><p>{{ sectionDescription }}</p></section>',
	},
}))

const { default: RequiredAppsSection } =
	await import('../../src/views/settings/components/RequiredAppsSection.vue')

const manifest = JSON.parse(
	fs.readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const integrations = manifest.pages.find((page) => page.id === 'Integrations')
const footer = (integrations.widgets || []).filter(
	(widget) => widget.slot === 'footer',
)

describe('Required apps on the Integrations page', () => {
	it('is one footer widget under the connections, naming the registry section', () => {
		expect(integrations.type).toBe('index')
		expect(footer).toHaveLength(1)
		expect(footer[0].widgetKey).toBe('RequiredAppsSection')
	})

	it('declares Openregister and Integriq as required, the siblings as optional', () => {
		const declared = footer[0].props.dependencies
		expect(declared.filter((d) => d.required).map((d) => d.id)).toEqual([
			'openregister',
			'integriq',
		])
		expect(declared.filter((d) => !d.required).map((d) => d.id)).toEqual([
			'filinq',
			'pipelinq',
			'portaliq',
			'humaniq',
		])
	})

	it('hands the declared apps and its translated title to the shared section', () => {
		const dependencies = footer[0].props.dependencies
		const wrapper = mount(RequiredAppsSection, { props: { dependencies } })
		const section = wrapper.findComponent({ name: 'CnLeafDependencySettings' })

		expect(section.props('dependencies')).toEqual(dependencies)
		expect(section.props('sectionName')).toBe('Required apps')
		expect(wrapper.text()).toContain(
			'Only the ones this instance is missing are listed.',
		)
		expect(wrapper.attributes('data-testid')).toBe('required-apps-section')
	})
})
