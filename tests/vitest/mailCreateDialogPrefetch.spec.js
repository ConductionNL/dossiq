// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * New case from a mail: the form's schema is read into the store side by
 * side with the case type's questions, under the slug the library's action
 * host resolves, so the dialog no longer waits for one read after the other.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 */

import { flushPromises } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	formTypeSlug,
	prefetchFormSchema,
	prefetchReferencedObject,
} from '../../src/mailCreateDialog/prefetchFormSchema.js'

const mockStore = {
	objectTypeRegistry: {},
	registerObjectType: vi.fn(function (slug, schema, register) {
		this.objectTypeRegistry[slug] = { schema, register }
	}),
	fetchSchema: vi.fn(),
	createObjectTypeSlug: (...parts) => parts.join('-'),
	fetchObject: vi.fn(),
}
const mockOpenActionForm = vi.fn(() => Promise.resolve({ id: 'case-1' }))
vi.mock('@conduction/nextcloud-vue', () => ({
	DYNAMIC_KEY_PREFIX: 'x-prop:',
	useObjectStore: () => mockStore,
	openActionForm: (...args) => mockOpenActionForm(...args),
}))
vi.mock('@conduction/nextcloud-vue/css/index.css', () => ({}))
vi.mock('../../src/registry.js', () => ({ default: {} }))
const mockFileMailOnCase = vi.fn(() => Promise.resolve())
vi.mock('../../src/mailCreateDialog/fileMailOnCase.js', () => ({
	caseTarget: (context, created) => (created?.id ? { id: created.id } : null),
	fileMailOnCase: (...args) => mockFileMailOnCase(...args),
}))
let releaseAnswers
const mockMailAnswersFor = vi.fn(
	() =>
		new Promise((resolve) => {
			releaseAnswers = resolve
		}),
)
vi.mock('../../src/mailCreateDialog/mailAnswers.js', () => ({
	readMailQuestions: (...args) => mockMailAnswersFor(...args),
}))

afterEach(() => {
	mockStore.objectTypeRegistry = {}
	mockStore.registerObjectType.mockClear()
	mockStore.fetchSchema.mockReset()
	mockStore.fetchObject.mockReset()
	mockOpenActionForm.mockClear()
	mockMailAnswersFor.mockClear()
	document.body.innerHTML = ''
})

describe('the form schema read before the dialog opens', () => {
	it('uses the slug already registered for the register and schema', () => {
		mockStore.objectTypeRegistry = {
			case: { register: 'dossiq', schema: 'case' },
		}
		expect(formTypeSlug(mockStore, 'dossiq', 'case')).toBe('case')
		expect(mockStore.registerObjectType).not.toHaveBeenCalled()
	})

	it('registers register/schema when nothing is registered, as the action host would', () => {
		mockStore.objectTypeRegistry = {
			other: { register: 'dossiq', schema: 'task' },
		}
		expect(formTypeSlug(mockStore, 'dossiq', 'case')).toBe('dossiq/case')
		expect(mockStore.registerObjectType).toHaveBeenCalledWith(
			'dossiq/case',
			'case',
			'dossiq',
		)
	})

	it('reads the schema through the store and never fails', async () => {
		mockStore.fetchSchema.mockResolvedValueOnce({ slug: 'case' })
		expect(
			await prefetchFormSchema(mockStore, {
				register: 'dossiq',
				schema: 'case',
			}),
		).toEqual({ slug: 'case' })
		expect(mockStore.fetchSchema).toHaveBeenCalledWith('dossiq/case')
		mockStore.fetchSchema.mockRejectedValueOnce(new Error('offline'))
		expect(
			await prefetchFormSchema(mockStore, {
				register: 'dossiq',
				schema: 'case',
			}),
		).toBeNull()
	})

	it('reads nothing for an action without a plain register and schema', async () => {
		expect(await prefetchFormSchema(mockStore, { schema: 'case' })).toBeNull()
		expect(
			await prefetchFormSchema(mockStore, {
				register: 'dossiq',
				schema: '#/components/schemas/case',
			}),
		).toBeNull()
		expect(await prefetchFormSchema(mockStore, null)).toBeNull()
		expect(await prefetchFormSchema(mockStore, { register: 7, schema: 'case' })).toBeNull()
		expect(mockStore.fetchSchema).not.toHaveBeenCalled()
	})
})

describe('the case type read before the dialog opens', () => {
	it('reads it under the slug the form dialog names a reference by, and never fails', async () => {
		mockStore.fetchObject.mockResolvedValueOnce({
			id: 'woo-type',
			title: 'Woo-verzoek',
		})
		expect(
			await prefetchReferencedObject(
				mockStore,
				'dossiq',
				'caseType',
				'woo-type',
			),
		).toEqual({ id: 'woo-type', title: 'Woo-verzoek' })
		expect(mockStore.registerObjectType).toHaveBeenCalledWith(
			'dossiq-caseType',
			'caseType',
			'dossiq',
		)
		expect(mockStore.fetchObject).toHaveBeenCalledWith(
			'dossiq-caseType',
			'woo-type',
		)
		mockStore.fetchObject.mockRejectedValueOnce(new Error('offline'))
		expect(
			await prefetchReferencedObject(
				mockStore,
				'dossiq',
				'caseType',
				'woo-type',
			),
		).toBeNull()
	})

	it('reads nothing without a case type', async () => {
		expect(
			await prefetchReferencedObject(
				mockStore,
				'dossiq',
				'caseType',
				undefined,
			),
		).toBeNull()
		expect(
			await prefetchReferencedObject(mockStore, 'dossiq', 'caseType', ''),
		).toBeNull()
		expect(mockStore.fetchObject).not.toHaveBeenCalled()
	})
})

describe('opening New case from a mail', () => {
	it('reads the schema while the questions are still being read, then opens with the mail answers', async () => {
		mockStore.fetchSchema.mockResolvedValue({ slug: 'case' })
		const { openNewCaseDialog } =
			await import('../../src/mailCreateDialog/openNewCaseDialog.js')
		const opened = openNewCaseDialog({
			initialData: { caseType: 'woo-type', title: 'Street light' },
			mail: { values: { senderName: 'Ahmed Bakker' } },
		})
		await flushPromises()

		expect(mockMailAnswersFor).toHaveBeenCalledWith('woo-type', {
			senderName: 'Ahmed Bakker',
		})
		expect(mockStore.fetchSchema).toHaveBeenCalledWith('dossiq/case')
		expect(mockStore.fetchObject).toHaveBeenCalledWith(
			'dossiq-caseType',
			'woo-type',
		)
		expect(mockOpenActionForm).not.toHaveBeenCalled()

		releaseAnswers({
			answers: { 'x-prop:q-name': 'Ahmed Bakker' },
			definitions: [{ id: 'q-name' }],
		})
		await flushPromises()
		expect(mockOpenActionForm).toHaveBeenCalledTimes(1)
		const [action, options] = mockOpenActionForm.mock.calls[0]
		expect(action).toMatchObject({
			id: 'new-case',
			type: 'open-form',
			register: 'dossiq',
			schema: 'case',
		})
		expect(action.props).toMatchObject({
			caseType: 'woo-type',
			title: 'Street light',
			'x-prop:q-name': 'Ahmed Bakker',
		})
		expect(action.preloadedDefinitions).toEqual({
			caseType: { value: 'woo-type', records: [{ id: 'q-name' }] },
		})
		expect(typeof options.setup).toBe('function')
		await expect(opened).resolves.toEqual({ id: 'case-1' })
	})

	it('hands the dialog no questions when they could not be read, so it reads them itself', async () => {
		mockStore.fetchSchema.mockResolvedValue({ slug: 'case' })
		const { openNewCaseDialog } =
			await import('../../src/mailCreateDialog/openNewCaseDialog.js')
		openNewCaseDialog({
			initialData: { caseType: 'woo-type' },
			mail: { values: {} },
		})
		await flushPromises()
		releaseAnswers({ answers: {}, definitions: null })
		await flushPromises()
		expect(mockOpenActionForm).toHaveBeenCalledTimes(1)
		expect(
			mockOpenActionForm.mock.calls[0][0].preloadedDefinitions,
		).toBeUndefined()
	})

	it('files the mail on the case the dialog created, and nothing when it closes without one', async () => {
		mockStore.fetchSchema.mockResolvedValue({ slug: 'case' })
		mockFileMailOnCase.mockClear()
		const { openNewCaseDialog } = await import('../../src/mailCreateDialog/openNewCaseDialog.js')
		const opened = openNewCaseDialog({ initialData: {}, mail: { values: {}, messageId: 42 } })
		await flushPromises()
		releaseAnswers({ answers: {}, definitions: null })
		await expect(opened).resolves.toEqual({ id: 'case-1' })
		expect(mockFileMailOnCase).toHaveBeenCalledWith({ id: 'case-1' }, 42)

		mockFileMailOnCase.mockClear()
		mockOpenActionForm.mockResolvedValueOnce(null)
		const closed = openNewCaseDialog({ initialData: {}, mail: { values: {}, messageId: 42 } })
		await flushPromises()
		releaseAnswers({ answers: {}, definitions: null })
		await expect(closed).resolves.toBeNull()
		expect(mockFileMailOnCase).not.toHaveBeenCalled()
	})

	it('resolves with null when the dialog closes without a case', async () => {
		mockStore.fetchSchema.mockResolvedValue({ slug: 'case' })
		mockOpenActionForm.mockResolvedValueOnce(null)
		const { openNewCaseDialog } =
			await import('../../src/mailCreateDialog/openNewCaseDialog.js')
		const opened = openNewCaseDialog({ initialData: {}, mail: { values: {} } })
		await flushPromises()
		releaseAnswers({ answers: {}, definitions: null })
		await expect(opened).resolves.toBeNull()
	})
})
