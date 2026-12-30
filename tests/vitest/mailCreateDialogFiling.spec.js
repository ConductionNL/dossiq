// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case made from a mail keeps the mail and its attachments: the `.eml` and
 * each attachment are read from Mail's API and uploaded in one call to
 * OpenRegister's file upload for the new case; a failure keeps the case and
 * warns.
 *
 * @spec openspec/specs/case-email-integration/spec.md#requirement-a-case-made-from-a-mail-keeps-the-mail-and-its-attachments
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const mockAxiosGet = vi.fn()
const mockAxiosPost = vi.fn()
const mockShowWarning = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...args) => mockAxiosGet(...args),
		post: (...args) => mockAxiosPost(...args),
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		url.replace(/\{(\w+)\}/g, (match, key) =>
			key in params ? String(params[key]) : match,
		),
}))
vi.mock('@nextcloud/dialogs', () => ({
	showWarning: (...args) => mockShowWarning(...args),
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one) => one,
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	useObjectStore: () => ({}),
	DYNAMIC_KEY_PREFIX: 'x-prop:',
	CnActionButtons: {},
}))
vi.mock('@conduction/nextcloud-vue/css/index.css', () => ({}))
vi.mock('../../src/pinia.js', () => ({ default: {} }))
vi.mock('../../src/registry.js', () => ({ default: {} }))

const { caseTarget, emlFileName, fileMailOnCase } =
	await import('../../src/mailCreateDialog/fileMailOnCase.js')
const { fileTheMail } =
	await import('../../src/mailCreateDialog/openNewCaseDialog.js')

/**
 * A fetch that answers each url with a small blob.
 *
 * @param {object} failing Urls that answer 404.
 * @return {Function}
 */
function fakeFetch(failing = {}) {
	return vi.fn(async (url) => ({
		ok: !failing[url],
		status: failing[url] ? 404 : 200,
		blob: async () =>
			new Blob(['content of ' + url], { type: 'application/octet-stream' }),
	}))
}

const message = {
	id: 42,
	subject: 'Aanvraag kapvergunning',
	attachments: [
		{
			id: '2',
			fileName: 'situatie.pdf',
			mime: 'application/pdf',
			downloadUrl: '/apps/mail/api/messages/42/attachment/2',
		},
	],
}

beforeEach(() => {
	mockAxiosGet.mockResolvedValue({ data: message })
	mockAxiosPost.mockResolvedValue({ data: {} })
	globalThis.fetch = fakeFetch()
})

afterEach(() => {
	mockAxiosGet.mockReset()
	mockAxiosPost.mockReset()
	mockShowWarning.mockReset()
})

describe('the name of the mail on the case', () => {
	it('is the subject with .eml', () => {
		expect(emlFileName('Aanvraag kapvergunning', 42)).toBe(
			'Aanvraag kapvergunning.eml',
		)
	})

	it('drops characters a file name cannot hold', () => {
		expect(emlFileName('Re: vraag / antwoord?', 42)).toBe(
			'Re vraag antwoord.eml',
		)
	})

	it('is mail-<id>.eml without subject', () => {
		expect(emlFileName('', 42)).toBe('mail-42.eml')
		expect(emlFileName(undefined, 7)).toBe('mail-7.eml')
	})
})

describe('the case the files go to', () => {
	it('takes register and schema from the panel and the id from the case', () => {
		expect(
			caseTarget({ register: { id: 3 }, schema: { id: 9 } }, { id: 'abc' }),
		).toEqual({ register: '3', schema: '9', id: 'abc' })
	})

	it("falls back on the case's own @self", () => {
		expect(
			caseTarget({}, { '@self': { register: '3', schema: '9', id: 'abc' } }),
		).toEqual({ register: '3', schema: '9', id: 'abc' })
	})

	it('is nothing without an id', () => {
		expect(caseTarget({ register: { id: 3 }, schema: { id: 9 } }, {})).toBeNull()
	})

	it('is nothing without a register or a schema, but a 0 reference still counts', () => {
		expect(caseTarget({ schema: { id: 9 } }, { id: 'abc' })).toBeNull()
		expect(caseTarget({ register: { id: 3 } }, { id: 'abc' })).toBeNull()
		expect(caseTarget({ register: { id: 0 }, schema: { id: 0 } }, { id: 'abc' }))
			.toEqual({ register: '0', schema: '0', id: 'abc' })
	})

	it('reads the case id from uuid when there is no id', () => {
		expect(caseTarget({ register: { id: 3 }, schema: { id: 9 } }, { uuid: 'u-1' }))
			.toEqual({ register: '3', schema: '9', id: 'u-1' })
	})
})

describe('filing the mail on the case', () => {
	it('uploads the .eml and every attachment in one call', async () => {
		const count = await fileMailOnCase(
			{ register: '3', schema: '9', id: 'abc' },
			42,
		)

		expect(count).toBe(2)
		expect(mockAxiosGet).toHaveBeenCalledWith(
			'/apps/mail/api/messages/42',
			expect.anything(),
		)
		expect(globalThis.fetch).toHaveBeenCalledWith(
			'/apps/mail/api/messages/42/export',
			expect.anything(),
		)
		expect(globalThis.fetch).toHaveBeenCalledWith(
			'/apps/mail/api/messages/42/attachment/2',
			expect.anything(),
		)
		expect(mockAxiosPost).toHaveBeenCalledTimes(1)
		const [url, form] = mockAxiosPost.mock.calls[0]
		expect(url).toBe('/apps/openregister/api/v1/objects/3/9/abc/files-multipart')
		const names = form.getAll('files[]').map((file) => file.name)
		expect(names).toEqual(['Aanvraag kapvergunning.eml', 'situatie.pdf'])
		expect(form.getAll('files[]')[0].type).toBe('message/rfc822')
	})

	it('files the mail alone when it has no attachments', async () => {
		mockAxiosGet.mockResolvedValue({ data: { id: 42, subject: 'Vraag' } })

		expect(
			await fileMailOnCase({ register: '3', schema: '9', id: 'abc' }, 42),
		).toBe(1)
	})
})

describe('after the dialog creates a case', () => {
	const context = {
		register: { id: 3 },
		schema: { id: 9 },
		mail: { accountId: 1, messageId: 42 },
	}

	it('files the mail on it', async () => {
		await fileTheMail(context, { id: 'abc' })

		expect(mockAxiosPost).toHaveBeenCalledTimes(1)
		expect(mockShowWarning).not.toHaveBeenCalled()
	})

	it('keeps the case and warns when filing fails', async () => {
		globalThis.fetch = fakeFetch({ '/apps/mail/api/messages/42/export': true })
		vi.spyOn(console, 'error').mockImplementation(() => {})

		await expect(fileTheMail(context, { id: 'abc' })).resolves.toBeUndefined()

		expect(mockAxiosPost).not.toHaveBeenCalled()
		expect(mockShowWarning).toHaveBeenCalledWith(
			'The case was created, but the mail and its attachments could not be saved on it',
		)
	})

	it('files nothing for a mail without an id', async () => {
		await fileTheMail({ ...context, mail: { accountId: 1, messageId: '' } }, { id: 'abc' })

		expect(mockAxiosGet).not.toHaveBeenCalled()
		expect(mockAxiosPost).not.toHaveBeenCalled()
	})

	it('files nothing without a mail', async () => {
		await fileTheMail({ register: { id: 3 }, schema: { id: 9 } }, { id: 'abc' })

		expect(mockAxiosGet).not.toHaveBeenCalled()
		expect(mockAxiosPost).not.toHaveBeenCalled()
	})
})
