/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A mail in Nextcloud Mail ends up on a case, with its attachments.
 *
 * Both ways a handler gets it there start in Mail, in OpenRegister's
 * Connections panel beside the open message:
 *
 *  (a) New case from this mail: dossiq's own New case dialog opens, prefilled
 *      from the message; the case it creates is connected to the mail, and the
 *      mail (.eml) and its attachment are filed on that case;
 *  (b) search an existing case and pick it: the mail is connected to it and
 *      filed on it the same way.
 *
 * Filing happens on the server when the case gains the mail link
 * (CaseMailConnectedListener), so each flow is asserted on the case's dossier,
 * not on a toast: the message and the attachment are each there exactly once.
 *
 * It needs a mail server Nextcloud Mail can read (GreenMail, as the workspace
 * demo runs it): set E2E_MAIL_HOST (ports E2E_MAIL_IMAP_PORT/E2E_MAIL_SMTP_PORT,
 * default 3143/3025) and enable the Mail app. Without them the file says what
 * is missing and runs nothing.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	ensureCaseType,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { deliverMail, ensureMailAccount, mailServer } from './helpers/mailbox.ts'

const ADDRESS = process.env.E2E_MAIL_ADDRESS ?? 'admin@dossiq.test'
const SENDER = 'resident@example.test'
const ATTACHMENT = 'bouwtekening.pdf'
const PREVIEW_A = `Voor nummer 12 ligt een tegel los (${RUN_PREFIX}).`
const PREVIEW_B = `Hierbij de tekening die u vroeg (${RUN_PREFIX}).`

/**
 * Every document on the case's dossier, one entry per document (the dossier
 * groups them by document type).
 *
 * @param api    Authenticated request context.
 * @param caseId The case.
 */
async function dossierDocuments(
	api: APIRequestContext,
	caseId: string,
): Promise<Array<{ id: string; fileName: string }>> {
	const token = await getRequestToken(api)
	const res = await api.get(`/index.php/apps/dossiq/api/cases/${caseId}/dossier`, {
		headers: { requesttoken: token, 'OCS-APIRequest': 'true' },
	})
	if (!res.ok()) {
		return []
	}
	const body = await res.json()
	const groups: any[] = Array.isArray(body?.groups) ? body.groups : []
	return groups
		.flatMap((group) => (Array.isArray(group?.documents) ? group.documents : []))
		.map((doc: any) => ({
			id: String(doc?.id ?? ''),
			fileName: String(doc?.fileName ?? ''),
		}))
}

/**
 * Wait until the dossier holds the message and its attachment, then return the
 * names so the caller can check nothing was filed twice.
 *
 * @param api     Authenticated request context.
 * @param caseId  The case.
 * @param subject The mail's subject (the .eml is named after it).
 */
async function expectMailFiled(
	api: APIRequestContext,
	caseId: string,
	subject: string,
): Promise<void> {
	let names: string[] = []
	await expect
		.poll(
			async () => {
				const documents = await dossierDocuments(api, caseId)
				// The server files them under the mail's subject, which carries this
				// run's prefix, so teardown has to know they are this run's.
				documents.forEach(
					(doc) =>
						doc.id !== ''
						&& trackCreatedObject('informatieobject', doc.id),
				)
				names = documents.map((doc) => doc.fileName)
				return (
					names.some((n) => n.endsWith('.eml') && n.includes(subject))
					&& names.includes(ATTACHMENT)
				)
			},
			{
				timeout: 60_000,
				message: `the case's dossier lists ${subject}.eml and ${ATTACHMENT}`,
			},
		)
		.toBe(true)

	// Filed once: a second upload of the same mail (a client-side copy next to
	// the server's) would show up as a second document or a "(2)" copy.
	expect(
		names.filter((n) => n.endsWith('.eml')),
		`dossier documents: ${names.join(', ')}`,
	).toHaveLength(1)
	expect(
		names.filter((n) => n.startsWith('bouwtekening')),
		`dossier documents: ${names.join(', ')}`,
	).toHaveLength(1)
}

/**
 * Open the mail with `subject` in Mail and return the Connections panel.
 *
 * @param page    The page.
 * @param inboxId The INBOX's database id.
 * @param subject The mail's subject.
 * @param preview The mail's first body line (unique per test).
 */
async function openMail(
	page: Page,
	inboxId: number,
	subject: string,
	preview: string,
) {
	await page.goto(`/index.php/apps/mail/box/${inboxId}`)
	// Mail syncs the inbox on open; a fresh delivery can need one refresh.
	// The list row's preview line: clicking the subject or the avatar selects
	// the row instead of opening it.
	const row = page.getByText(preview).first()
	await expect(async () => {
		if (!(await row.isVisible())) {
			await page.reload()
		}
		await expect(row).toBeVisible({ timeout: 10_000 })
	}).toPass({ timeout: 60_000 })
	await row.click()

	const panel = page
		.getByRole('complementary', { name: 'Connections' })
		.or(page.locator('.or-mail-sidebar'))
		.first()
	await expect(panel).toBeVisible({ timeout: 30_000 })
	await expect(panel.getByText(subject).first()).toBeVisible()
	return panel
}

test.describe('a mail in Nextcloud Mail is filed on a case', () => {
	test.setTimeout(300_000)

	const server = mailServer()
	let inboxId = 0
	let caseTypeName = ''
	let existingCaseId = ''
	let existingCaseTitle = ''

	test.beforeAll(async ({ request }) => {
		test.skip(
			server === null,
			'needs a mail server for Nextcloud Mail: set E2E_MAIL_HOST (GreenMail)',
		)
		const token = await getRequestToken(request)
		const mailApp = await request.get('/index.php/apps/mail/api/accounts', {
			headers: { requesttoken: token },
		})
		test.skip(
			!mailApp.ok(),
			`needs the Mail app (GET /apps/mail/api/accounts -> ${mailApp.status()})`,
		)

		inboxId = (await ensureMailAccount(request, token, server!, ADDRESS)).inboxId

		const caseType = await ensureCaseType(request, token)
		caseTypeName = caseType.name
		existingCaseTitle = `${RUN_PREFIX} Geluidsoverlast Dorpsstraat`
		const created = await createObject(request, token, 'case', {
			title: existingCaseTitle,
			caseType: caseType.id,
			description: 'Case a mail is filed on from Nextcloud Mail',
		})
		existingCaseId = objectId(created)
		trackCreatedObject('case', existingCaseId)
	})

	test.afterAll(async ({ request }) => {
		await cleanupRunObjects(request, await getRequestToken(request))
	})

	// @e2e openspec/specs/case-email-integration/spec.md#a-handler-files-a-mail-with-its-attachment-on-an-existing-case
	test('(b) a mail connected to an existing case is filed on it with its attachment', async ({
		page,
		request,
	}) => {
		const subject = `${RUN_PREFIX} Aanvulling op mijn melding`
		await deliverMail(server!, {
			from: SENDER,
			to: ADDRESS,
			subject,
			body: PREVIEW_B,
			attachment: {
				name: ATTACHMENT,
				contentType: 'application/pdf',
				content: Buffer.from('%PDF-1.4\n% e2e\n'),
			},
		})

		const panel = await openMail(page, inboxId, subject, PREVIEW_B)
		await panel.getByRole('searchbox', { name: 'Case' }).fill(existingCaseTitle)
		const hit = panel
			.getByRole('option')
			.filter({ hasText: 'Geluidsoverlast Dorpsstraat' })
			.first()
		await expect(hit).toBeVisible({ timeout: 30_000 })
		await hit.click()

		await expect(page.getByText(/Connected to/).first()).toBeVisible({
			timeout: 30_000,
		})
		await expectMailFiled(request, existingCaseId, subject)
	})

	// @e2e openspec/specs/friendly-case-create-form/spec.md#new-case-from-a-mail-opens-dossiqs-dialog
	// @e2e openspec/specs/case-email-integration/spec.md#a-case-made-from-a-mail-holds-the-mail-once
	test("(a) New case from this mail opens dossiq's dialog, and the new case holds the mail and its attachment", async ({
		page,
		request,
	}) => {
		const subject = `${RUN_PREFIX} Melding losliggende stoeptegel`
		await deliverMail(server!, {
			from: SENDER,
			to: ADDRESS,
			subject,
			body: PREVIEW_A,
			attachment: {
				name: ATTACHMENT,
				contentType: 'application/pdf',
				content: Buffer.from('%PDF-1.4\n% e2e\n'),
			},
		})

		const panel = await openMail(page, inboxId, subject, PREVIEW_A)
		await panel.getByRole('button', { name: 'New case from this mail' }).click()

		// dossiq's own New case dialog, not OpenRegister's generic form.
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-testid-modal="cn-form-dialog"]') })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(
			dialog.locator('[data-cn-field="title"]').getByRole('textbox'),
		).toHaveValue(subject)

		const combo = dialog.getByRole('combobox', { name: /Case type/ })
		await combo.click()
		await page
			.getByRole('option')
			.filter({ hasText: caseTypeName })
			.first()
			.click()
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect(page.getByText(/Connected to/).first()).toBeVisible({
			timeout: 30_000,
		})

		let caseId = ''
		await expect
			.poll(
				async () => {
					const rows = await listObjects(request, 'case', {
						title: subject,
						_limit: '5',
					})
					caseId = rows.length > 0 ? objectId(rows[0]) : ''
					return caseId
				},
				{ timeout: 30_000, message: `a case titled "${subject}" exists` },
			)
			.not.toBe('')
		trackCreatedObject('case', caseId)

		await expectMailFiled(request, caseId, subject)
	})
})
