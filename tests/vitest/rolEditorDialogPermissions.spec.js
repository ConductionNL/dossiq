// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The role editor offers OpenRegister's permission catalogue (dossiq#2792,
 * gap register Q13.25): the verbs come from the catalogue, the picked ones
 * are saved on the role, a staged deny is named, and an unreadable catalogue
 * neither invents verbs nor drops the role's stored ones.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-organisatierol-and-toewijzing-management
 */
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const mockGet = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

/**
 * A stub for one form control that keeps its v-model.
 *
 * @param {string} name The component name.
 * @return {object} The stub component.
 */
function control(name) {
	return defineComponent({
		name,
		props: [
			'modelValue',
			'options',
			'multiple',
			'disabled',
			'inputLabel',
			'error',
			'helperText',
			'type',
			'open',
			'name',
			'width',
			'size',
		],
		emits: ['update:modelValue', 'click', 'update:open'],
		render() {
			return h('div', { class: name }, [
				...(this.$slots.default ? this.$slots.default() : []),
				...(this.$slots.actions ? this.$slots.actions() : []),
			])
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
	NcSelect: control('NcSelect'),
	NcTextField: control('NcTextField'),
}))
vi.mock('@conduction/nextcloud-vue', () => ({ CnDialog: control('CnDialog') }))

const { default: RolEditorDialog } =
	await import('../../src/dialogs/RolEditorDialog.vue')

const CATALOGUE = {
	permissions: [
		{ verb: 'read', app: 'openregister', canonical: true },
		{ verb: 'update', app: 'openregister', canonical: true },
		{ verb: 'approve', app: 'decidiq', canonical: false },
	],
	denyEnforcement: 'staging',
	rejectedDeclarations: {},
}

/**
 * @param {object|null} role The role being edited.
 * @return {object} The mounted dialog.
 */
function mountDialog(role = null) {
	return mount(RolEditorDialog, { props: { role } })
}

/**
 * @param {object} wrapper The dialog.
 * @return {object} The permissions select.
 */
function permissionsSelect(wrapper) {
	return wrapper
		.findAllComponents({ name: 'NcSelect' })
		.find((c) => c.props('inputLabel') === 'Permissions')
}

beforeEach(() => {
	mockGet.mockReset()
})

describe('RolEditorDialog permissions', () => {
	it('offers the catalogue verbs with their owning app', async () => {
		mockGet.mockResolvedValue({ status: 200, data: CATALOGUE })
		const wrapper = mountDialog()
		await flushPromises()

		expect(mockGet.mock.calls[0][0]).toBe('/apps/openregister/api/permissions')
		const select = permissionsSelect(wrapper)
		expect(select.props('disabled')).toBe(false)
		expect(select.props('options').map((o) => o.label)).toEqual([
			'read (openregister)',
			'update (openregister)',
			'approve (decidiq)',
		])
	})

	it('saves the picked verbs on the role', async () => {
		mockGet.mockResolvedValue({ status: 200, data: CATALOGUE })
		const wrapper = mountDialog({ name: 'Teamleider', permissions: ['read'] })
		await flushPromises()

		permissionsSelect(wrapper).vm.$emit('update:modelValue', [
			{ id: 'read', label: 'read (openregister)' },
			{ id: 'approve', label: 'approve (decidiq)' },
		])
		wrapper.vm.save()

		expect(wrapper.emitted('save')[0][0].permissions).toEqual([
			'read',
			'approve',
		])
	})

	it('names a staged deny', async () => {
		mockGet.mockResolvedValue({ status: 200, data: CATALOGUE })
		const wrapper = mountDialog()
		await flushPromises()

		expect(
			wrapper.find('[data-testid="rol-permissions-deny-staged"]').exists(),
		).toBe(true)
	})

	it('keeps a stored verb the catalogue no longer lists', async () => {
		mockGet.mockResolvedValue({ status: 200, data: CATALOGUE })
		const wrapper = mountDialog({ name: 'Oud', permissions: ['archive'] })
		await flushPromises()

		expect(
			permissionsSelect(wrapper)
				.props('modelValue')
				.map((o) => o.id),
		).toEqual(['archive'])
		wrapper.vm.save()
		expect(wrapper.emitted('save')[0][0].permissions).toEqual(['archive'])
	})

	it('says so when the catalogue cannot be read and keeps the stored verbs', async () => {
		mockGet.mockRejectedValue({ response: { status: 404 } })
		const wrapper = mountDialog({ name: 'Teamleider', permissions: ['read'] })
		await flushPromises()

		const select = permissionsSelect(wrapper)
		expect(select.props('disabled')).toBe(true)
		expect(select.props('options').map((o) => o.id)).toEqual(['read'])
		expect(wrapper.find('[data-testid="rol-permissions-unread"]').exists()).toBe(
			true,
		)
		wrapper.vm.save()
		expect(wrapper.emitted('save')[0][0].permissions).toEqual(['read'])
	})
})
