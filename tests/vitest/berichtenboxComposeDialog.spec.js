// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The compose surface for a citizen's digital post, and the fact that
 * anything at all can open it.
 *
 * `BerichtenboxComposeDialog.vue` worked, and was referenced NOWHERE in
 * dossiq: not by `src/registry.js`, not by `src/manifest.json`, not by another
 * component. The only occurrence of its name in the repository was its own
 * `name:` line. So the dialog, the routing service and the stored message all
 * worked and there was no button to press that reached any of them.
 *
 * The other half of this file is the refusal. `BerichtenboxService` records a
 * refused letter as not sent, with integriq's own reason, and a dialog that
 * closed on it would put the reader back where they started: told that
 * something happened, with no way to learn what.
 *
 * @spec openspec/specs/berichtenbox-integration/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { fold } from './support/foldSource.js'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const registrySource = fs.readFileSync(path.join(ROOT, 'src', 'registry.js'), 'utf8')

const mockGet = vi.fn()
const mockPost = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => mockGet(...a), post: (...a) => mockPost(...a) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

/**
 * A stand-in for one @nextcloud/vue control.
 *
 * @param {string} name The component name.
 * @return {object} The stub.
 */
function control(name) {
	return defineComponent({
		name,
		props: [
			'modelValue',
			'label',
			'error',
			'options',
			'trackBy',
			'ariaLabelCombobox',
			'type',
			'disabled',
			'size',
		],
		emits: ['update:modelValue', 'close'],
		render() {
			return h('div', { class: name }, this.$slots.default?.() ?? [])
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
	NcCheckboxRadioSwitch: control('NcCheckboxRadioSwitch'),
	NcDialog: control('NcDialog'),
	NcNoteCard: control('NcNoteCard'),
	NcSelect: control('NcSelect'),
	NcTextField: control('NcTextField'),
}))

const { default: BerichtenboxComposeDialog } =
	await import('../../src/dialogs/BerichtenboxComposeDialog.vue')

beforeEach(() => {
	mockGet.mockReset()
	mockPost.mockReset()
	mockGet.mockResolvedValue({ data: {} })
})

/**
 * Mount the dialog on a case, with a filled-in letter.
 *
 * @param {object} props Extra props.
 * @return {object} The wrapper.
 */
function open(props = {}) {
	const wrapper = mount(BerichtenboxComposeDialog, {
		props: { open: true, caseId: 'case-1', ...props },
		global: { mocks: { $route: { params: { id: 'case-from-route' } } } },
	})
	wrapper.vm.form.bsn = '123456782'
	wrapper.vm.form.subject = 'Besluit'
	wrapper.vm.form.body = 'De tekst'
	return wrapper
}

describe('a case can reach the compose dialog at all', () => {
	it('registers the dialog as a modal', () => {
		expect(registrySource).toContain('BerichtenboxComposeDialog: {')
		expect(fold(registrySource)).toContain(
			"const BerichtenboxComposeDialog = lazyComponent(() => import('./dialogs/BerichtenboxComposeDialog.vue'), 'BerichtenboxComposeDialog')",
		)
	})

	it('names it from a CaseDetail header action', () => {
		const page = manifest.pages.find((p) => p.id === 'CaseDetail')
		const action = page.config.headerActions.find(
			(a) => a.id === 'send-digital-post',
		)

		expect(action).toBeDefined()
		expect(action.type).toBe('open-modal')
		expect(action.target).toBe('BerichtenboxComposeDialog')
		// `open`, not `show`: every other registry modal on this page is
		// mounted with `open`, and an action declaring the other one would
		// mount a dialog that renders nothing at all.
		expect(action.props.open).toBe(true)
	})

	it('offers it only where a digital post box can exist', () => {
		const page = manifest.pages.find((p) => p.id === 'CaseDetail')
		const action = page.config.headerActions.find(
			(a) => a.id === 'send-digital-post',
		)

		// A company has a KvK number, not a BSN, and a letter cannot go to one.
		expect(action.visibleWhen).toEqual({
			field: 'initiatorType',
			op: 'eq',
			value: 'person',
		})
	})
})

describe('BerichtenboxComposeDialog', () => {
	it('falls back to the route when caseId is still the @objectId token', () => {
		const wrapper = open({ caseId: '@objectId' })

		expect(wrapper.vm.resolvedCaseId).toBe('case-from-route')
	})

	it('fills the recipient from a person case, and not from a company one', async () => {
		mockGet.mockResolvedValue({
			data: { initiatorType: 'person', initiatorSourceId: '123456782' },
		})
		const person = mount(BerichtenboxComposeDialog, {
			props: { open: true, caseId: 'case-1' },
		})
		await flushPromises()
		expect(person.vm.form.bsn).toBe('123456782')

		mockGet.mockResolvedValue({
			data: { initiatorType: 'company', initiatorSourceId: '69599084' },
		})
		const company = mount(BerichtenboxComposeDialog, {
			props: { open: true, caseId: 'case-2' },
		})
		await flushPromises()
		// A KvK number in the BSN field is an address a letter would go to.
		expect(company.vm.form.bsn).toBe('')
	})

	it("shows the case's BSN masked, marks it optional, and still sends it", async () => {
		mockGet.mockResolvedValue({
			data: { initiatorType: 'person', initiatorSourceId: '999997609' },
		})
		const wrapper = mount(BerichtenboxComposeDialog, {
			props: { open: true, caseId: 'case-1' },
		})
		await flushPromises()
		const field = () => wrapper.findAllComponents({ name: 'NcTextField' })[0]
		expect(field().props('modelValue')).toBe('*****7609')
		expect(wrapper.find('[data-testid="compose-bsn-optional"]').text()).toBe(
			'(optional)',
		)
		expect(wrapper.html()).not.toContain('999997609')
		expect(wrapper.vm.form.bsn).toBe('999997609')

		// Focus empties the field for another number; leaving it empty goes back.
		wrapper.vm.onBsnFocus()
		await flushPromises()
		expect(field().props('modelValue')).toBe('')
		wrapper.vm.onBsnBlur()
		await flushPromises()
		expect(wrapper.vm.form.bsn).toBe('999997609')
		expect(field().props('modelValue')).toBe('*****7609')

		// A typed number is shown as typed and drops the optional mark.
		wrapper.vm.onBsnFocus()
		field().vm.$emit('update:modelValue', '123456782')
		wrapper.vm.onBsnBlur()
		await flushPromises()
		expect(wrapper.vm.form.bsn).toBe('123456782')
		expect(field().props('modelValue')).toBe('123456782')
		expect(wrapper.find('[data-testid="compose-bsn-optional"]').exists()).toBe(
			false,
		)
	})

	it('lines the besluit note up with its checkbox label, through the board dialog inset', () => {
		const source = fs.readFileSync(
			path.join(ROOT, 'src', 'dialogs', 'BerichtenboxComposeDialog.vue'),
			'utf8',
		)
		expect(source).toMatch(
			/\.compose-dialog__check-note \{\s*padding-inline-start: var\(--cn-dialog-check-label-inset, 44px\);/,
		)
	})

	it('opens on the kind Status update, as board DqSendMessage does', () => {
		const wrapper = open()
		expect(wrapper.vm.form.berichtTypeCode?.code).toBe('status')
		expect(
			wrapper.findComponent({ name: 'NcSelect' }).props('modelValue'),
		).toEqual(wrapper.vm.typeCodes.find((type) => type.code === 'status'))
	})

	it('marks the delivery note with the outgoing-mail icon, as board DqSendMessage does', () => {
		const wrapper = open()
		const note = wrapper.findAllComponents({ name: 'NcNoteCard' })[0]
		const icon = note.vm.$slots.icon?.()
		expect(icon?.[0]?.type?.name).toBe('EmailFastOutlineIcon')
	})

	it("offers the case type's Berichtenbox templates and fills subject and message from the chosen one, still editable", async () => {
		mockGet.mockResolvedValue({
			data: {
				initiatorType: 'person',
				initiatorSourceId: '999997609',
				caseType: 'ct-woo',
			},
		})
		const wrapper = mount(BerichtenboxComposeDialog, {
			props: { open: true, caseId: 'case-1' },
		})
		await flushPromises()
		const picker = wrapper.findComponent({ name: 'MessageTemplateSelect' })
		expect(picker.props('caseId')).toBe('case-1')
		expect(picker.props('caseTypeId')).toBe('ct-woo')
		expect(picker.props('channels')).toEqual(['mailbox', 'mailbox-then-email'])
		picker.vm.$emit('fill', {
			templateId: 't-status',
			subject: 'Uw Woo-verzoek 2026-0082: we beoordelen de stukken',
			body: 'Beste mevrouw De Vries,',
		})
		await flushPromises()
		expect(wrapper.vm.form.subject).toBe(
			'Uw Woo-verzoek 2026-0082: we beoordelen de stukken',
		)
		expect(wrapper.vm.form.body).toBe('Beste mevrouw De Vries,')
		wrapper
			.findAllComponents({ name: 'NcTextField' })[1]
			.vm.$emit('update:modelValue', 'Eigen onderwerp')
		expect(wrapper.vm.form.subject).toBe('Eigen onderwerp')
	})

	it('shows the provider’s own sentence and stays open on a refusal', async () => {
		mockPost.mockRejectedValue({
			response: {
				data: { error: 'No PKIoverheid certificate is configured.' },
			},
		})
		const wrapper = open()

		await wrapper.vm.send()
		await flushPromises()

		// THE SENTENCE, not a generic one: a handler told which credential is
		// missing can ask for it.
		expect(wrapper.vm.sendError).toBe(
			'No PKIoverheid certificate is configured.',
		)
		expect(wrapper.emitted('sent')).toBeUndefined()
	})

	it('treats a 200 carrying a refusal as a refusal, not as a send', async () => {
		// 🔴 THE BRANCH THAT WOULD OTHERWISE CLOSE OVER A LETTER NOBODY GOT.
		// The endpoint answers 400 for a refusal today, but the service records
		// the refused message and hands its record back, so a 200 carrying
		// `refused` is reachable the moment that status code is softened.
		mockPost.mockResolvedValue({
			data: {
				success: true,
				message: { refused: true, error: 'Integriq is not installed.' },
			},
		})
		const wrapper = open()

		await wrapper.vm.send()
		await flushPromises()

		expect(wrapper.vm.sendError).toBe('Integriq is not installed.')
		expect(wrapper.emitted('sent')).toBeUndefined()
	})

	it('says what the administrator sets up when no Berichtenbox connection exists (DqSendMessage)', async () => {
		mockPost.mockRejectedValue({
			response: {
				status: 400,
				data: { code: 'provider-not-configured', error: 'No provider.' },
			},
		})
		const wrapper = open()

		await wrapper.vm.send()
		await flushPromises()

		expect(wrapper.vm.sendNotice).toMatchObject({
			variant: 'error',
			role: 'alert',
			title: 'Not sent: no Berichtenbox connection is set up',
		})
		expect(wrapper.vm.sendNotice.text).toContain(
			'berichtenbox_provider in integriq',
		)
		const banner = wrapper.find('[data-testid="dialog-notice"]')
		expect(banner.exists()).toBe(true)
		expect(banner.attributes('role')).toBe('alert')
		expect(wrapper.emitted('sent')).toBeUndefined()
	})

	it('shows any other refusal as its own sentence in the same banner', async () => {
		mockPost.mockRejectedValue({
			response: {
				status: 400,
				data: { error: 'No PKIoverheid certificate is configured.' },
			},
		})
		const wrapper = open()

		await wrapper.vm.send()
		await flushPromises()

		expect(wrapper.vm.sendNotice).toMatchObject({
			variant: 'error',
			title: 'No PKIoverheid certificate is configured.',
			text: '',
		})
	})

	it('emits sent for a letter integriq accepted', async () => {
		mockPost.mockResolvedValue({
			data: { success: true, message: { externalMessageId: 'dp-4711' } },
		})
		const wrapper = open()

		await wrapper.vm.send()
		await flushPromises()

		expect(wrapper.emitted('sent')).toHaveLength(1)
		expect(wrapper.vm.sendError).toBeNull()
	})

	it('refuses to send a letter with no body rather than posting one', async () => {
		const wrapper = open()
		wrapper.vm.form.body = ''

		await wrapper.vm.send()

		expect(mockPost).not.toHaveBeenCalled()
		expect(wrapper.vm.errors.body).toBeTruthy()
	})
})

describe('the category decides, and a refusal says why (opt-out-before-send)', () => {
	it('sends a case update unless the handler marks a besluit', async () => {
		mockPost.mockResolvedValue({
			data: { success: true, message: { id: 'm-1' } },
		})
		const wrapper = open()

		await wrapper.vm.send()
		expect(mockPost.mock.calls[0][1].category).toBe('case-update')

		wrapper.vm.form.isBesluit = true
		await wrapper.vm.send()
		expect(mockPost.mock.calls[1][1].category).toBe('besluit')
	})

	it('announces an opted-out refusal in an alert and stays open', async () => {
		mockPost.mockRejectedValue({
			response: {
				data: {
					success: false,
					code: 'opted-out',
					error: 'integriq refused',
				},
			},
		})
		const wrapper = open()

		await wrapper.vm.send()
		await flushPromises()

		const alert = wrapper.find('[role="alert"]')
		expect(alert.exists()).toBe(true)
		expect(alert.text()).toContain(
			'This person asked not to receive updates about this case. Nothing was sent.',
		)
		expect(wrapper.emitted('sent')).toBeUndefined()
	})

	it('names integriq when it could not answer', async () => {
		mockPost.mockRejectedValue({
			response: {
				data: { success: false, code: 'authority-unavailable', error: 'x' },
			},
		})
		const wrapper = open()

		await wrapper.vm.send()
		await flushPromises()

		expect(wrapper.find('[role="alert"]').text()).toContain(
			'integriq is not available',
		)
	})
})
