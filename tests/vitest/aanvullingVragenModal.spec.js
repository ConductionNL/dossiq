// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The handler asks the applicant for missing information from the case page
 * (handler-asks-the-applicant-for-missing-information, task 3.1).
 *
 * Pinned: the payload the form posts to the one endpoint that sends the
 * letter and suspends the term, the sentence that tells the handler what the
 * applicant receives, a refusal shown as the server's own words, and the
 * header action that offers the form only while the case can be asked.
 *
 * @spec openspec/specs/termijn-pause-extension/spec.md#requirement-the-handler-asks-for-missing-information-from-the-case-page-req-avr-05
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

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
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, s, vars = {}) =>
		s.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
	translatePlural: (app, one, many, count, vars = {}) =>
		(count === 1 ? one : many)
			.replace('%n', String(count))
			.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))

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
			'disabled',
			'variant',
			'type',
			'size',
			'name',
			'options',
			'inputLabel',
			'max',
			'helperText',
			'heading',
			'placeholder',
		],
		emits: ['update:modelValue', 'close', 'click'],
		render() {
			return h(
				'div',
				{ class: name, onClick: () => this.$emit('click') },
				this.$slots.default?.() ?? [],
			)
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
	NcDialog: control('NcDialog'),
	NcNoteCard: control('NcNoteCard'),
	NcSelect: control('NcSelect'),
	NcTextField: control('NcTextField'),
	NcTextArea: control('NcTextArea'),
}))

const {
	default: AanvullingVragenModal,
	missingItemsOf,
	maxSuspensionDaysOf,
	recipientOptionsOf,
	refusalSentenceOf,
	termLabelOf,
	termOptionsOf,
} = await import('../../src/modals/AanvullingVragenModal.vue')

const PAUSE_REASONS = [
	{
		key: 'aanvraag-onvolledig',
		name: 'Aanvraag onvolledig',
		legalBasis: 'Awb 4:5',
		defaultDays: 21,
	},
]

const PARTIES = {
	results: [
		{
			partyUuid: 'p-advisor',
			displayName: 'B. de Vries',
			role: 'adviseur',
			email: '',
		},
		{
			partyUuid: 'p-peters',
			displayName: 'J. Peters',
			role: 'aanvrager',
			email: 'j.peters@example.org',
			primaryParty: true,
		},
	],
}

/**
 * Answer the reads the form makes when it opens.
 *
 * @param {object} caseType The case type object.
 * @param {object|null} parties The parties listing, or null for a failed read.
 * @return {void}
 */
function answerReads(
	caseType = { id: 'ct-1', maxSuspensionDays: 28, processingDeadline: 'P42D' },
	parties = PARTIES,
) {
	mockGet.mockImplementation((url) => {
		if (url === '/apps/dossiq/api/case/case-1/lifecycle') {
			return Promise.resolve({
				data: {
					caseType: 'ct-1',
					suspended: false,
					pauseReasons: PAUSE_REASONS,
				},
			})
		}
		if (url === '/apps/openregister/api/objects/dossiq/caseType/ct-1') {
			return Promise.resolve({ data: caseType })
		}
		if (url === '/apps/openregister/api/objects/dossiq/case/case-1') {
			return Promise.resolve({ data: { title: 'Kapvergunning Molenweg 4' } })
		}
		if (url === '/apps/openregister/api/objects/dossiq/case/case-1/parties') {
			return parties === null
				? Promise.reject(new Error('down'))
				: Promise.resolve({ data: parties })
		}
		return Promise.reject(new Error(`unexpected GET ${url}`))
	})
}

/**
 * Mount the form open on one case and let its reads settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountForm() {
	const wrapper = mount(AanvullingVragenModal, {
		props: { caseId: 'case-1', open: true },
		global: { mocks: { $route: { params: {} } } },
	})
	await flushPromises()
	return wrapper
}

/**
 * Fill a control by its test id.
 *
 * @param {object} wrapper The form.
 * @param {string} testId The control's test id.
 * @param {unknown} value The value.
 * @return {Promise<void>}
 */
async function fill(wrapper, testId, value) {
	wrapper
		.findComponent(`[data-testid="${testId}"]`)
		.vm.$emit('update:modelValue', value)
	await flushPromises()
}

/**
 * Add one missing item through the field and its button.
 *
 * @param {object} wrapper The form.
 * @param {string} item The item.
 * @return {Promise<void>}
 */
async function addItem(wrapper, item) {
	await fill(wrapper, 'aanvulling-vragen-item-new', item)
	await wrapper.find('[data-testid="aanvulling-vragen-item-add"]').trigger('click')
	await flushPromises()
}

/**
 * Fill every field with a valid ask.
 *
 * @param {object} wrapper The form.
 * @return {Promise<void>}
 */
async function fillValid(wrapper) {
	await addItem(wrapper, '  Bankafschrift ')
	await addItem(wrapper, 'Loonstrook maart')
	await fill(wrapper, 'aanvulling-vragen-days', { id: 7, label: '1 week' })
	await fill(
		wrapper,
		'aanvulling-vragen-rationale',
		'Zonder deze stukken kan de aanvraag niet worden beoordeeld.',
	)
}

/**
 * Press Send and let the post settle.
 *
 * @param {object} wrapper The form.
 * @return {Promise<void>}
 */
async function pressSend(wrapper) {
	await wrapper.find('[data-testid="aanvulling-vragen-send"]').trigger('click')
	await flushPromises()
}

describe('AanvullingVragenModal', () => {
	beforeEach(() => {
		mockGet.mockReset()
		mockPost.mockReset()
		answerReads()
	})

	it('tells the handler what the applicant receives and that the term is suspended, before sending', async () => {
		const wrapper = await mountForm()

		const notice = wrapper.findComponent(
			'[data-testid="aanvulling-vragen-notice"]',
		)
		expect(notice.props('heading')).toBe('What the applicant receives')
		expect(notice.findAll('p').map((line) => line.text())).toEqual([
			'The summary and the list of missing items go to the applicant. The term is suspended once the letter has gone out.',
			'The term runs again once the items are in or the term for the applicant lapses.',
		])
		expect(wrapper.find('[data-testid="aanvulling-vragen-send"]').text()).toBe(
			'Send and suspend the term',
		)
		expect(mockPost).not.toHaveBeenCalled()
	})

	it('names the case and its running term above the title, as the board does', async () => {
		const wrapper = await mountForm()

		expect(wrapper.vm.kicker).toBe(
			'Kapvergunning Molenweg 4 · term running, 42 days',
		)
	})

	it('lists each missing item as a row the handler can remove', async () => {
		const wrapper = await mountForm()
		await addItem(wrapper, 'Situatietekening')
		await addItem(wrapper, 'Toestemming eigenaar')
		await addItem(wrapper, '   ')

		const rows = wrapper.findAll('[data-testid="aanvulling-vragen-item"]')
		expect(
			rows.map((row) => row.find('.aanvulling-vragen__item-text').text()),
		).toEqual(['Situatietekening', 'Toestemming eigenaar'])

		await wrapper
			.findAll('[data-testid="aanvulling-vragen-item-remove"]')[0]
			.trigger('click')
		await flushPromises()

		expect(wrapper.vm.form.items).toEqual(['Toestemming eigenaar'])
	})

	it("offers the case's parties as recipients, the applicant first and picked", async () => {
		const wrapper = await mountForm()

		const select = wrapper.findComponent(
			'[data-testid="aanvulling-vragen-recipient"]',
		)
		expect(select.props('options').map((option) => option.label)).toEqual([
			'J. Peters, aanvrager',
			'B. de Vries, adviseur',
		])
		expect(select.props('modelValue').id).toBe('p-peters')
		expect(
			wrapper.find('[data-testid="aanvulling-vragen-recipient-hint"]').text(),
		).toBe('By email to j.peters@example.org.')
	})

	it('keeps a free address field when the case has no parties to pick from', async () => {
		answerReads(undefined, null)
		const wrapper = await mountForm()

		const field = wrapper.findComponent(
			'[data-testid="aanvulling-vragen-recipient"]',
		)
		expect(field.props('label')).toBe('Recipient (email address)')
		expect(field.props('options')).toBeUndefined()
	})

	it('posts the missing items, the recipient and its party, the term, the pause reason and the motivation', async () => {
		mockPost.mockResolvedValue({
			data: { sent: true, suspended: true, request: { id: 'avr-1' } },
		})
		const wrapper = await mountForm()
		await fillValid(wrapper)
		await fill(wrapper, 'aanvulling-vragen-reason', PAUSE_REASONS[0])

		await pressSend(wrapper)

		expect(mockPost).toHaveBeenCalledTimes(1)
		expect(mockPost).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case-1/information-request',
			{
				items: ['Bankafschrift', 'Loonstrook maart'],
				recipient: 'j.peters@example.org',
				party: 'p-peters',
				durationDays: 7,
				pauseReason: 'aanvraag-onvolledig',
				rationale:
					'Zonder deze stukken kan de aanvraag niet worden beoordeeld.',
			},
		)
		expect(wrapper.emitted('sent')).toEqual([
			[{ sent: true, suspended: true, request: { id: 'avr-1' } }],
		])
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(
			wrapper.find('[data-testid="aanvulling-vragen-error"]').exists(),
		).toBe(false)
	})

	it('sends a party without an address by its id, and the server says whether it can reach them', async () => {
		mockPost.mockResolvedValue({ data: { sent: true } })
		const wrapper = await mountForm()
		await fillValid(wrapper)
		await fill(
			wrapper,
			'aanvulling-vragen-recipient',
			wrapper.vm.recipientOptions[1],
		)

		await pressSend(wrapper)

		expect(mockPost.mock.calls[0][1]).toMatchObject({
			recipient: 'p-advisor',
			party: 'p-advisor',
		})
	})

	it('counts an item typed but not yet added', async () => {
		mockPost.mockResolvedValue({ data: { sent: true } })
		const wrapper = await mountForm()
		await fill(wrapper, 'aanvulling-vragen-item-new', 'Situatietekening')
		await fill(wrapper, 'aanvulling-vragen-rationale', 'Nodig.')

		await pressSend(wrapper)

		expect(mockPost.mock.calls[0][1].items).toEqual(['Situatietekening'])
	})

	it("takes a pause reason's default term while the handler has not changed the term", async () => {
		const wrapper = await mountForm()

		await fill(wrapper, 'aanvulling-vragen-reason', PAUSE_REASONS[0])

		expect(
			wrapper
				.findComponent('[data-testid="aanvulling-vragen-days"]')
				.props('modelValue'),
		).toEqual({ id: 21, label: '3 weeks' })
	})

	it('shows the reason select even when the case type names no reasons', async () => {
		mockGet.mockImplementation((url) =>
			url.endsWith('/lifecycle')
				? Promise.resolve({ data: { caseType: '', pauseReasons: [] } })
				: Promise.resolve({ data: {} }),
		)
		const wrapper = await mountForm()

		const select = wrapper.findComponent(
			'[data-testid="aanvulling-vragen-reason"]',
		)
		expect(select.exists()).toBe(true)
		expect(select.props('disabled')).toBe(true)
		expect(select.props('placeholder')).toBe('This case type names no reasons')
	})

	it("shows a refusal as the server's own sentence, and neither closes nor reports a send", async () => {
		const sentence =
			'This case is already waiting on the applicant. Record the answer to the open request, or withdraw it, before asking again.'
		mockPost.mockRejectedValue({
			response: {
				status: 409,
				data: {
					message: sentence,
					error: 'aanvullingsverzoek-already-open',
				},
			},
		})
		const wrapper = await mountForm()
		await fillValid(wrapper)

		await pressSend(wrapper)

		expect(wrapper.find('[data-testid="aanvulling-vragen-error"]').text()).toBe(
			sentence,
		)
		expect(
			wrapper
				.findComponent('[data-testid="aanvulling-vragen-error"]')
				.props('heading'),
		).toBe('Not sent')
		expect(wrapper.emitted('sent')).toBeUndefined()
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('refuses an ask without a missing item before anything is sent', async () => {
		const wrapper = await mountForm()
		await fill(wrapper, 'aanvulling-vragen-rationale', 'Nodig.')

		await pressSend(wrapper)

		expect(mockPost).not.toHaveBeenCalled()
		expect(wrapper.find('[data-testid="aanvulling-vragen-error"]').text()).toBe(
			'Name at least one thing the applicant has to send.',
		)
		expect(
			wrapper
				.findComponent('[data-testid="aanvulling-vragen-item-new"]')
				.props('error'),
		).toBe(true)
	})

	it("offers terms in weeks up to the case type's declared limit and names it", async () => {
		const wrapper = await mountForm()

		const select = wrapper.findComponent(
			'[data-testid="aanvulling-vragen-days"]',
		)
		expect(select.props('options').map((option) => option.label)).toEqual([
			'1 week',
			'2 weeks',
			'3 weeks',
			'4 weeks',
		])
		expect(select.props('modelValue')).toEqual({ id: 14, label: '2 weeks' })
		expect(
			wrapper.find('[data-testid="aanvulling-vragen-days-hint"]').text(),
		).toBe('This case type allows a suspension of at most 4 weeks.')
	})

	it("refuses a term beyond the case type's declared suspension limit before anything is sent", async () => {
		const wrapper = await mountForm()
		await fillValid(wrapper)
		wrapper.vm.form.durationDays = '29'

		await pressSend(wrapper)

		expect(mockPost).not.toHaveBeenCalled()
		expect(wrapper.find('[data-testid="aanvulling-vragen-error"]').text()).toBe(
			'This case type allows a suspension of at most 4 weeks.',
		)
		expect(
			wrapper
				.findComponent('[data-testid="aanvulling-vragen-error"]')
				.props('heading'),
		).toBe('')
	})

	it('offers longer terms when the case type declares no limit, and the server decides', async () => {
		answerReads({ id: 'ct-1' })
		mockPost.mockResolvedValue({ data: { sent: true } })
		const wrapper = await mountForm()
		await fillValid(wrapper)
		await fill(wrapper, 'aanvulling-vragen-days', { id: 56, label: '8 weeks' })

		await pressSend(wrapper)

		expect(mockPost.mock.calls[0][1].durationDays).toBe(56)
		expect(
			wrapper.find('[data-testid="aanvulling-vragen-days-hint"]').exists(),
		).toBe(false)
	})

	it('says under the fields what the board says: the list goes as written, the motivation into the letter', async () => {
		const wrapper = await mountForm()

		expect(
			wrapper.find('[data-testid="aanvulling-vragen-items"]').text(),
		).toContain('At least one item. The applicant sees this list as written.')
		const rationale = wrapper.findComponent(
			'[data-testid="aanvulling-vragen-rationale"]',
		)
		expect(rationale.props('label')).toBe('Motivation')
		expect(rationale.props('helperText')).toBe(
			'Goes into the letter and into the case history.',
		)
	})
})

describe('the helpers', () => {
	it('keeps only the items that say something, trimmed, from a list or from lines', () => {
		expect(missingItemsOf(' a \n\n b\n   ')).toEqual(['a', 'b'])
		expect(missingItemsOf([' a ', '', null, 'b'])).toEqual(['a', 'b'])
		expect(missingItemsOf(undefined)).toEqual([])
	})

	it('reads the declared suspension limit, 0 when none is declared', () => {
		expect(maxSuspensionDaysOf({ maxSuspensionDays: 42 })).toBe(42)
		expect(maxSuspensionDaysOf({ maxSuspensionDays: '35' })).toBe(35)
		expect(maxSuspensionDaysOf({ maxSuspensionDays: 0 })).toBe(0)
		expect(maxSuspensionDaysOf(null)).toBe(0)
	})

	it("prefers the server's message, then its error, then a general sentence", () => {
		expect(
			refusalSentenceOf({
				message: 'No running term.',
				error: 'no-running-term-to-suspend',
			}),
		).toBe('No running term.')
		expect(refusalSentenceOf({ error: 'Not authorized' })).toBe('Not authorized')
		expect(refusalSentenceOf({})).toBe('The request could not be made.')
	})

	it('writes whole weeks as weeks and the rest as days', () => {
		expect(termLabelOf(7)).toBe('1 week')
		expect(termLabelOf(14)).toBe('2 weeks')
		expect(termLabelOf(10)).toBe('10 days')
		expect(termLabelOf(1)).toBe('1 day')
	})

	it('offers whole weeks to the limit, the limit itself, and the term already chosen', () => {
		expect(termOptionsOf(30, 14).map((option) => option.id)).toEqual([
			7, 14, 21, 28, 30,
		])
		expect(termOptionsOf(28, 10).map((option) => option.id)).toEqual([
			7, 10, 14, 21, 28,
		])
		expect(termOptionsOf(28, 35).map((option) => option.id)).toEqual([
			7, 14, 21, 28,
		])
		expect(termOptionsOf(0, 90).map((option) => option.id)).toEqual([
			7, 14, 21, 28, 42, 56, 90,
		])
	})

	it('lists each party once, the applicant first, with its role', () => {
		expect(recipientOptionsOf(null)).toEqual([])
		expect(
			recipientOptionsOf({
				results: [
					{ partyUuid: 'a', displayName: 'A', role: 'Adviseur' },
					{
						contactUid: 'c-1',
						displayName: 'C',
						role: 'initiator',
						email: ' c@x.nl ',
					},
					{
						partyUuid: 'a',
						displayName: 'A again',
						role: 'belanghebbende',
					},
					{ displayName: 'nobody' },
					{ partyUuid: 'd' },
				],
			}),
		).toEqual([
			{ id: 'c-1', label: 'C, initiator', email: 'c@x.nl', applicant: true },
			{ id: 'a', label: 'A, adviseur', email: '', applicant: false },
			{ id: 'd', label: 'd', email: '', applicant: false },
		])
	})
})

describe('the case page offers the ask', () => {
	const caseDetail = manifest.pages.find((page) => page.id === 'CaseDetail')
	const action = caseDetail.config.headerActions.find(
		(a) => a.id === 'request-information',
	)

	it('opens the registered modal with the case', () => {
		expect(action).toMatchObject({
			type: 'open-modal',
			target: 'AanvullingVragenModal',
			props: { caseId: '@objectId', open: true },
		})
		expect(registrySource).toMatch(
			/AanvullingVragenModal: \{\s*kind: 'modal',\s*component: AanvullingVragenModal,/,
		)
	})

	it('only while the case is open, its term is not suspended and no request is open', () => {
		expect(action.visibleWhen.all).toEqual([
			{ field: '@self.archived', op: 'empty' },
			{ field: 'isFinalStatus', op: 'neq', value: true },
			{
				endpoint: '/apps/dossiq/api/case/@objectId/lifecycle',
				field: 'suspended',
				op: 'eq',
				value: false,
			},
			{
				endpoint: '/apps/dossiq/api/cases/@objectId/aanvullingsverzoeken',
				field: 'waiting',
				op: 'eq',
				value: false,
			},
		])
	})
})
