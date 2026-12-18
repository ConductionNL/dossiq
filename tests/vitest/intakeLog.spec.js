// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The intake log as a surface: what the mailbox processed, what decided, and
 * why a message became no case.
 *
 * 🔴 THE ASSERTION THAT CARRIES THIS SPEC IS THE ONE ON `unavailable`. A check
 * nobody made and a check that passed are different facts, and a table that
 * renders an absent SPF header as a blank cell invites a reader to take it for
 * a pass. So the row is asserted on the WORDS it shows and on the class that
 * colours it, not on the value being non-empty.
 *
 * The second is the refusal. The log holds the original of every message the
 * mailbox received, so a reader without the intake role must see a refusal and
 * no table at all, rather than an empty one they could read as "nothing came
 * in".
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

/**
 * A stub that renders its default slot inside a tag.
 *
 * @param {string} name The component name.
 * @param {string} tag  The element to render.
 * @return {object} The stub component.
 */
function boxStub(name, tag = 'div') {
	return {
		name,
		props: {
			type: { type: String, default: '' },
			variant: { type: String, default: '' },
			name: { type: String, default: '' },
			description: { type: String, default: '' },
		},
		emits: ['click'],
		render() {
			return h(
				tag,
				{
					class: name,
					'data-type': this.type,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default
					? this.$slots.default()
					: [this.name, this.description].filter(Boolean),
			)
		},
	}
}

vi.mock('@nextcloud/vue', () => ({
	NcAppContent: boxStub('NcAppContent'),
	NcButton: boxStub('NcButton', 'button'),
	// The file-on-a-case form arrived in a dialog. A component the view
	// imports and this mock does not declare takes the WHOLE file down at
	// collection time, which reads as a spec nobody wrote rather than as one
	// component short.
	NcDialog: boxStub('NcDialog'),
	NcEmptyContent: boxStub('NcEmptyContent'),
	NcLoadingIcon: boxStub('NcLoadingIcon', 'span'),
	NcNoteCard: boxStub('NcNoteCard'),
	NcSelect: {
		name: 'NcSelect',
		props: {
			modelValue: { type: Object, default: null },
			options: { type: Array, default: () => [] },
			inputLabel: { type: String, default: '' },
		},
		render() {
			return h('select', { class: 'NcSelect' })
		},
	},
	NcTextField: {
		name: 'NcTextField',
		props: { modelValue: { type: String, default: '' } },
		emits: ['update:modelValue'],
		render() {
			return h('input', {
				class: 'NcTextField',
				value: this.modelValue,
				onInput: (event) =>
					this.$emit('update:modelValue', event.target.value),
			})
		},
	},
}))

const MailIntakeLogView = (
	await import('../../src/views/intake/MailIntakeLogView.vue')
).default

const MailIntakeFileOnCaseDialog = (
	await import('../../src/dialogs/MailIntakeFileOnCaseDialog.vue')
).default

/**
 * One log entry, as the endpoint answers it.
 *
 * @param {object} overrides Fields to override.
 * @return {object} The entry.
 */
function entry(overrides = {}) {
	return {
		'@self': { id: 'entry-1' },
		sender: 'aanvrager@voorbeeld.nl',
		subject: 'Bezwaar tegen het besluit',
		decidingFilter: '',
		spfResult: 'pass',
		dkimResult: 'pass',
		dmarcResult: 'pass',
		threadingResult: 'none',
		outcome: 'case',
		reason: 'Became case ZAAK-2026-0001.',
		junkRule: '',
		...overrides,
	}
}

/**
 * The calls the component made, and the answers it got.
 *
 * @type {Array<{url: string, options: object}>}
 */
let calls = []

/**
 * Answer every read with this payload.
 *
 * @param {object} payload   The body the log endpoint returns.
 * @param {number} status    The status the log endpoint returns.
 * @return {void}
 */
function serve(payload, status = 200) {
	calls = []
	globalThis.fetch = vi.fn(async (url, options = {}) => {
		calls.push({ url: String(url), options })

		return {
			status,
			json: async () => payload,
		}
	})
}

/**
 * Mount the view and let its mounted read settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountLog() {
	const wrapper = mount(MailIntakeLogView)
	await flushPromises()

	return wrapper
}

describe('the intake log', () => {
	beforeEach(() => {
		globalThis.OC = { requestToken: 'token' }
		calls = []
	})

	it('reads the log with its filters and keeps what it answers, as before', async () => {
		serve({
			results: [entry()],
			filterOrder: ['bounce-notification'],
			junkRules: [{ id: 'r1' }],
		})
		const wrapper = await mountLog()
		const view = wrapper.vm
		const stateOf = () => ({
			loading: view.loading,
			forbidden: view.forbidden,
			entries: view.entries.length,
			filterOrder: view.filterOrder,
			junkRules: view.junkRules,
		})
		const states = [stateOf()]

		view.sender = 'a@b.nl'
		view.outcome = 'junk'
		serve({})
		await view.reload()
		states.push(stateOf())
		const asked = calls.map((call) => [call.url, call.options])

		serve({}, 403)
		await view.reload()
		states.push(stateOf())

		serve({ results: [entry()] })
		await view.reload()
		globalThis.fetch = vi.fn(async () => {
			throw new Error('offline')
		})
		await view.reload()
		states.push(stateOf())

		expect({ states, asked }).toEqual({
			states: [
				{
					loading: false,
					forbidden: false,
					entries: 1,
					filterOrder: ['bounce-notification'],
					junkRules: [{ id: 'r1' }],
				},
				{
					loading: false,
					forbidden: false,
					entries: 0,
					filterOrder: [],
					junkRules: [],
				},
				{
					loading: false,
					forbidden: true,
					entries: 0,
					filterOrder: [],
					junkRules: [],
				},
				{
					loading: false,
					forbidden: false,
					entries: 0,
					filterOrder: [],
					junkRules: [],
				},
			],
			asked: [
				[
					'/index.php/apps/dossiq/api/mail-intake/log?sender=a%40b.nl&outcome=junk',
					{ headers: { 'OCS-APIRequest': 'true' } },
				],
			],
		})
	})

	it('names a check nobody made rather than leaving it blank', async () => {
		serve({
			results: [
				entry({
					spfResult: 'unavailable',
					dmarcResult: 'unavailable',
					dkimResult: 'fail',
				}),
			],
		})

		const row = (await mountLog()).find('[data-testid="intake-log-row-entry-1"]')
		const cells = row.findAll('td')

		expect(cells[3].text()).toBe('not checked')
		expect(cells[3].text()).not.toBe('passed')
		expect(cells[3].classes()).toContain('intake-log__result--unknown')
		expect(cells[5].text()).toBe('not checked')
		expect(cells[4].text()).toBe('failed')
		expect(cells[4].classes()).toContain('intake-log__result--fail')
	})

	it('refuses a reader without the intake role instead of showing an empty log', async () => {
		serve({}, 403)

		const wrapper = await mountLog()

		expect(wrapper.find('[data-testid="intake-log-forbidden"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="intake-log-table"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="intake-log-sender"]').exists()).toBe(
			false,
		)
	})

	it('finds a message by its sender', async () => {
		serve({ results: [entry()] })

		const wrapper = await mountLog()
		await wrapper
			.find('input[data-testid="intake-log-sender"]')
			.setValue('aanvrager@voorbeeld.nl')
		await flushPromises()

		expect(calls.at(-1).url).toContain('sender=aanvrager%40voorbeeld.nl')
	})

	it('names the rule that junked a message', async () => {
		serve({
			results: [
				entry({
					outcome: 'refused',
					junkRule: 'spam-header',
					reason: 'Refused as junk.',
				}),
			],
			junkRules: [
				{
					name: 'spam-header',
					description: 'The mail server marked it as spam in X-Spam-Flag.',
				},
			],
		})

		const row = (await mountLog()).find('[data-testid="intake-log-row-entry-1"]')

		expect(row.findAll('td')[8].text()).toBe(
			'spam-header: The mail server marked it as spam in X-Spam-Flag.',
		)
	})

	it('lets a person correct a wrong junk verdict', async () => {
		serve({ results: [entry({ junkRule: 'spam-header' })] })

		const wrapper = await mountLog()
		await wrapper
			.find('[data-testid="intake-log-not-junk-entry-1"]')
			.trigger('click')
		await flushPromises()

		const correction = calls.find((call) => call.url.includes('/junk'))
		expect(correction).toBeTruthy()
		expect(correction.options.method).toBe('POST')
		expect(JSON.parse(correction.options.body)).toEqual({ junk: false })
	})

	it('offers release on a held message and on nothing else', async () => {
		serve({
			results: [
				entry({ '@self': { id: 'held' }, outcome: 'quarantined' }),
				entry({ '@self': { id: 'filed' }, outcome: 'case' }),
			],
		})

		const wrapper = await mountLog()
		expect(
			wrapper.find('[data-testid="intake-log-release-held"]').exists(),
		).toBe(true)
		expect(
			wrapper.find('[data-testid="intake-log-release-filed"]').exists(),
		).toBe(false)

		await wrapper
			.find('[data-testid="intake-log-release-held"]')
			.trigger('click')
		await flushPromises()

		expect(calls.some((call) => call.url.endsWith('/held/release'))).toBe(true)
	})

	// 🔴 UNLIKE RELEASE, THIS ONE IS ON EVERY ROW, and that is the point of it.
	// Release files a message on the case the matcher already chose, so a
	// handler who knew it belonged on 2026-114 could do nothing with that
	// knowledge. A wrong match is the common reason somebody reaches for this,
	// and an entry that became 2026-090 when it belonged on 2026-114 looks
	// exactly like a successful match until a person reads it.
	// @spec openspec/specs/case-email-integration/spec.md
	it('offers File on a case on every entry, matched or not', async () => {
		serve({
			results: [
				entry({
					'@self': { id: 'wrong' },
					outcome: 'case',
					case: '2026-090',
				}),
				entry({ '@self': { id: 'nowhere' }, outcome: 'inbox', case: '' }),
			],
		})

		const wrapper = await mountLog()

		expect(
			wrapper.find('[data-testid="intake-log-file-on-case-wrong"]').exists(),
		).toBe(true)
		expect(
			wrapper.find('[data-testid="intake-log-file-on-case-nowhere"]').exists(),
		).toBe(true)
		// Found by COMPONENT, not by its `data-testid`: the dialog's own
		// NcDialog teleports its markup to the body, so a DOM query on this
		// wrapper answers false whether the dialog opened or not.
		expect(wrapper.findComponent(MailIntakeFileOnCaseDialog).exists()).toBe(
			false,
		)

		await wrapper
			.find('[data-testid="intake-log-file-on-case-wrong"]')
			.trigger('click')
		await flushPromises()

		// The dialog opens on the entry that was clicked, carrying where the
		// matcher put it. Nothing is posted until the handler confirms.
		const dialog = wrapper.findComponent(MailIntakeFileOnCaseDialog)
		expect(dialog.exists()).toBe(true)
		expect(dialog.props('entryId')).toBe('wrong')
		expect(dialog.props('entry').case).toBe('2026-090')
		expect(calls.some((call) => call.url.includes('/file-on-case'))).toBe(false)
	})

	it('says the order the filters ran in', async () => {
		serve({
			results: [entry()],
			filterOrder: ['blocked-sender', 'auto-reply', 'bounce-notification'],
		})

		const wrapper = await mountLog()

		expect(wrapper.find('[data-testid="intake-log-order"]').text()).toContain(
			'blocked-sender, auto-reply, bounce-notification',
		)
	})

	it('does not read an empty log as a mailbox that filtered something', async () => {
		serve({ results: [] })

		const wrapper = await mountLog()
		const empty = wrapper.find('.NcEmptyContent')

		expect(empty.exists()).toBe(true)
		expect(empty.text()).toContain('filtered before it reached the folder')
	})
})
