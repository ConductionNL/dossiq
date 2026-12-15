// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dossiq's own New case dialog, offered to OpenRegister's Mail panel: the
 * entry registers it for the case schema without loading it, the action is
 * the New case action of dossiq's own pages seeded with the mail's values,
 * and the dialog's Vue app gets what dossiq's own pages provide.
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-011-the-same-new-case-dialog-from-a-mail
 */

import fs from 'fs'
import path from 'path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	actionFromMail,
	fillFromMail,
	findNewCaseAction,
	questionAnswersFromMail,
} from '../../src/mailCreateDialog/newCaseAction.js'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)

vi.mock('@conduction/nextcloud-vue', () => ({
	DYNAMIC_KEY_PREFIX: 'x-prop:',
	openActionForm: vi.fn(),
	useObjectStore: vi.fn(),
}))
vi.mock('@conduction/nextcloud-vue/css/index.css', () => ({}))
vi.mock('../../src/registry.js', () => ({ default: {} }))
vi.mock('../../src/publicPath.js', () => ({}))
const mockAxiosGet = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...args) => mockAxiosGet(...args) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

afterEach(() => {
	delete window.OCA
	vi.resetModules()
	mockAxiosGet.mockReset()
})

describe('the Mail-page entry', () => {
	it('offers a dialog for the case schema of the dossiq register, and keeps what others offered', async () => {
		const other = { register: 'x', schema: 'y', open: () => null }
		window.OCA = { OpenRegister: { mailCreateDialogs: [other] } }
		await import('../../src/mail-create-dialog.js')
		const offered = window.OCA.OpenRegister.mailCreateDialogs
		expect(offered[0]).toBe(other)
		expect(offered[1]).toMatchObject({ register: 'dossiq', schema: 'case' })
		expect(typeof offered[1].open).toBe('function')
	})

	it("titles the case section in the reader's language", async () => {
		await import('../../src/mail-create-dialog.js')
		expect(window.OCA.OpenRegister.mailCreateDialogs[0].title).toBe('Case')
	})

	it("titles it through core's t(), so a Dutch Mail page reads Zaak", async () => {
		const nl = JSON.parse(
			fs.readFileSync(path.join(ROOT, 'l10n', 'source', 'nl.json'), 'utf8'),
		).translations
		window.t = (app, text) => (app === 'dossiq' && nl[text]) || text
		try {
			await import('../../src/mail-create-dialog.js')
			expect(window.OCA.OpenRegister.mailCreateDialogs[0].title).toBe('Zaak')
		} finally {
			delete window.t
		}
	})

	it("imports no package, so it waits on no shared chunk Mail's page never loads", () => {
		const source = fs.readFileSync(
			path.join(ROOT, 'src', 'mail-create-dialog.js'),
			'utf8',
		)
		const imports = [...source.matchAll(/^import\s.*?['"]([^'"]+)['"]/gm)].map(
			(match) => match[1],
		)
		expect(imports).toEqual(['./l10nOnDemand.js', './publicPath.js'])
	})

	it('titles the section with the title the page carries, so it needs no catalogue (dashboard-widgets-translations-on-demand)', async () => {
		const carried = document.createElement('input')
		carried.type = 'hidden'
		carried.id = 'initial-state-dossiq-mailCaseTitle'
		carried.value = btoa(JSON.stringify('Zaak'))
		document.body.appendChild(carried)
		try {
			await import('../../src/mail-create-dialog.js')
			expect(window.OCA.OpenRegister.mailCreateDialogs[0].title).toBe('Zaak')
		} finally {
			carried.remove()
		}
	})

	it('asks for no catalogue until the dialog opens, then loads it before the dialog (dashboard-widgets-translations-on-demand)', async () => {
		const own = document.createElement('script')
		own.src =
			'http://localhost/apps/dossiq/js/dossiq-mail-create-dialog-l10nOnDemand.js?v=k1'
		Object.defineProperty(document, 'currentScript', {
			value: own,
			configurable: true,
		})
		document.documentElement.setAttribute('lang', 'nl')
		const dialog = vi.fn(() => 'opened')
		vi.doMock('../../src/mailCreateDialog/openNewCaseDialog.js', () => ({
			openNewCaseDialog: dialog,
		}))
		try {
			await import('../../src/mail-create-dialog.js')
			Object.defineProperty(document, 'currentScript', {
				value: null,
				configurable: true,
			})
			const tags = () =>
				[...document.head.querySelectorAll('script')].filter((tag) =>
					tag.src.includes('/l10n/'),
				)
			expect(tags()).toHaveLength(0)
			const opening = window.OCA.OpenRegister.mailCreateDialogs[0].open({
				subject: 'x',
			})
			await vi.waitFor(() => expect(tags()).toHaveLength(1))
			expect(tags()[0].src).toBe(
				'http://localhost/apps/dossiq/l10n/nl.js?v=k1',
			)
			expect(dialog).not.toHaveBeenCalled()
			tags()[0].onload()
			await expect(opening).resolves.toBe('opened')
		} finally {
			vi.doUnmock('../../src/mailCreateDialog/openNewCaseDialog.js')
			document.documentElement.removeAttribute('lang')
			document.head.innerHTML = ''
		}
	})

	it('creates the list when the panel has not loaded yet', async () => {
		await import('../../src/mail-create-dialog.js')
		expect(window.OCA.OpenRegister.mailCreateDialogs).toHaveLength(1)
	})
})

describe('the New case action from a mail', () => {
	it("is the New case open-form action of dossiq's own pages", () => {
		const action = findNewCaseAction(manifest)
		expect(action).toMatchObject({
			id: 'new-case',
			type: 'open-form',
			register: 'dossiq',
			schema: 'case',
		})
		expect(action.includeFields).toContain('caseType')
		expect(
			findNewCaseAction({
				pages: [
					{
						config: {
							headerActions: [{ id: 'other', type: 'open-form' }],
						},
					},
				],
			}),
		).toBeNull()
		expect(findNewCaseAction(null)).toBeNull()
	})

	it("seeds the mail's values over the action's own and stays on the page", () => {
		const action = {
			id: 'new-case',
			type: 'open-form',
			onSuccessRoute: 'CaseDetail',
			props: { assignee: '@me', confidentiality: 'vertrouwelijk' },
		}
		const fromMail = actionFromMail(action, {
			title: 'Street light',
			confidentiality: 'openbaar',
		})
		expect(fromMail.props).toEqual({
			assignee: '@me',
			confidentiality: 'openbaar',
			title: 'Street light',
		})
		expect(fromMail.onSuccessRoute).toBeUndefined()
		expect(actionFromMail({ id: 'new-case' }, undefined).props).toEqual({})
	})
})

describe("the dialog's page context", () => {
	it("gives the dialog the store, look, manifest, registry and translations of dossiq's own pages", async () => {
		const { installPageContext } =
			await import('../../src/mailCreateDialog/openNewCaseDialog.js')
		const provided = {}
		const app = {
			use: vi.fn(),
			provide: (key, value) => {
				provided[key] = value
			},
			config: { globalProperties: {} },
		}
		installPageContext(app)
		expect(app.use).toHaveBeenCalledTimes(1)
		expect(Object.keys(provided).sort()).toEqual([
			'cnLook',
			'cnManifest',
			'cnRegistry',
			'cnTranslate',
		])
		expect(provided.cnManifest).toMatchObject({ pages: expect.any(Array) })
		expect(provided.cnLook).toBe(manifest.look || 'nextcloud')
		expect(typeof provided.cnTranslate).toBe('function')
		expect(typeof app.config.globalProperties.t).toBe('function')
		expect(typeof app.config.globalProperties.n).toBe('function')
	})
})

describe("the case type's questions answered from the mail", () => {
	const values = {
		subject: 'Havenpark permit documents',
		sender: 'a.bakker@example.net',
		senderName: 'Ahmed Bakker',
	}

	it("fills a template the way the schema's mail template is filled, and keeps a placeholder the mail has no value for", () => {
		expect(fillFromMail('{{senderName}} <{{sender}}>', values)).toBe(
			'Ahmed Bakker <a.bakker@example.net>',
		)
		expect(fillFromMail('{{unknown}}', values)).toBe('{{unknown}}')
	})

	it('answers each question with a mail value under the key the form uses, and nothing else', () => {
		const questions = [
			{ id: 'q-name', mailValue: '{{senderName}}' },
			{ id: 'q-email', mailValue: '{{sender}}' },
			{ id: 'q-subject', mailValue: '{{subject}}' },
			{ id: 'q-period' },
			{ id: 'q-unknown', mailValue: '{{attachmentCount}}' },
			{ id: 'q-empty', mailValue: '{{preview}}' },
		]
		expect(
			questionAnswersFromMail(questions, { ...values, preview: '' }),
		).toEqual({
			'x-prop:q-name': 'Ahmed Bakker',
			'x-prop:q-email': 'a.bakker@example.net',
			'x-prop:q-subject': 'Havenpark permit documents',
		})
	})

	it('reads the questions of the case type the mail chose, and answers nothing without one or when they cannot be read', async () => {
		const { mailAnswersFor } =
			await import('../../src/mailCreateDialog/mailAnswers.js')
		mockAxiosGet.mockResolvedValueOnce({
			data: { results: [{ id: 'q-name', mailValue: '{{senderName}}' }] },
		})
		expect(await mailAnswersFor('woo-type', values)).toEqual({
			'x-prop:q-name': 'Ahmed Bakker',
		})
		expect(mockAxiosGet).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/propertyDefinition',
			{ params: { caseType: 'woo-type', _limit: 100 } },
		)
		expect(await mailAnswersFor(undefined, values)).toEqual({})
		mockAxiosGet.mockRejectedValueOnce(new Error('offline'))
		expect(await mailAnswersFor('woo-type', values)).toEqual({})
	})

	it('hands back the question records it read, for the dialog to show without reading them again', async () => {
		const { readMailQuestions } =
			await import('../../src/mailCreateDialog/mailAnswers.js')
		const records = [
			{ id: 'q-name', mailValue: '{{senderName}}' },
			{ id: 'q-other' },
		]
		mockAxiosGet.mockResolvedValueOnce({ data: { results: records } })
		expect(await readMailQuestions('woo-type', values)).toEqual({
			answers: { 'x-prop:q-name': 'Ahmed Bakker' },
			definitions: records,
		})
		mockAxiosGet.mockResolvedValueOnce({ data: { results: records } })
		expect(await readMailQuestions('woo-type', undefined)).toEqual({
			answers: {},
			definitions: records,
		})
		expect(await readMailQuestions(undefined, values)).toEqual({
			answers: {},
			definitions: null,
		})
		mockAxiosGet.mockRejectedValueOnce(new Error('offline'))
		expect(await readMailQuestions('woo-type', values)).toEqual({
			answers: {},
			definitions: null,
		})
		mockAxiosGet.mockResolvedValueOnce({ data: {} })
		expect(await readMailQuestions('woo-type', values)).toEqual({
			answers: {},
			definitions: null,
		})
	})
})
