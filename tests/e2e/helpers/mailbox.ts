/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A real inbox for the case-email specs.
 *
 * The specs that start in Nextcloud Mail need a mail server the instance's
 * Mail app can read: GreenMail is the one the workspace demo runs (any login
 * with the full address, nothing goes out). These helpers do the two things a
 * spec needs from it without any extra package:
 *
 *  - `deliverMail` speaks plain SMTP over a socket to drop a message (with an
 *    optional attachment) into an address's INBOX;
 *  - `ensureMailAccount` gives the signed-in Nextcloud user a Mail account on
 *    that server, and returns its id and its INBOX's id.
 *
 * Where the server lives is read from E2E_MAIL_HOST (and E2E_MAIL_IMAP_PORT,
 * E2E_MAIL_SMTP_PORT, default 3143/3025, GreenMail's test ports; and
 * E2E_MAIL_ACCOUNT_HOST when Nextcloud reaches it by another name). Without
 * E2E_MAIL_HOST there is no inbox, and `mailServer()` returns null so the spec
 * can say so instead of failing on a missing service.
 */

import type { APIRequestContext } from '@playwright/test'

import * as net from 'net'

export interface MailServer {
	host: string
	/** The host Nextcloud's Mail app reaches the server by (a container name). */
	accountHost: string
	imapPort: number
	smtpPort: number
}

export interface MailAttachment {
	name: string
	contentType: string
	content: Buffer
}

export interface OutgoingMail {
	from: string
	to: string
	subject: string
	body: string
	attachment?: MailAttachment
}

/**
 * The mail server the run may use, or null when none is configured.
 */
export function mailServer(): MailServer | null {
	const host = process.env.E2E_MAIL_HOST ?? ''
	if (host === '') {
		return null
	}
	return {
		host,
		accountHost: process.env.E2E_MAIL_ACCOUNT_HOST ?? host,
		imapPort: Number(process.env.E2E_MAIL_IMAP_PORT ?? 3143),
		smtpPort: Number(process.env.E2E_MAIL_SMTP_PORT ?? 3025),
	}
}

/**
 * The message as RFC 5322 text, multipart when it carries an attachment.
 *
 * @param mail The message to write.
 */
export function messageSource(mail: OutgoingMail): string {
	const head = [
		`From: ${mail.from}`,
		`To: ${mail.to}`,
		`Subject: ${mail.subject}`,
		`Date: ${new Date().toUTCString()}`,
		`Message-ID: <${Date.now().toString(36)}.${Math.random().toString(36).slice(2)}@e2e.test>`,
		'MIME-Version: 1.0',
	]
	if (!mail.attachment) {
		return [
			...head,
			'Content-Type: text/plain; charset=utf-8',
			'',
			mail.body,
			'',
		].join('\r\n')
	}

	const boundary = `b-${Math.random().toString(36).slice(2)}`
	const encoded = mail.attachment.content
		.toString('base64')
		.replace(/(.{76})/g, '$1\r\n')
	return [
		...head,
		`Content-Type: multipart/mixed; boundary="${boundary}"`,
		'',
		`--${boundary}`,
		'Content-Type: text/plain; charset=utf-8',
		'',
		mail.body,
		`--${boundary}`,
		`Content-Type: ${mail.attachment.contentType}; name="${mail.attachment.name}"`,
		`Content-Disposition: attachment; filename="${mail.attachment.name}"`,
		'Content-Transfer-Encoding: base64',
		'',
		encoded,
		`--${boundary}--`,
		'',
	].join('\r\n')
}

/**
 * Deliver a message to `mail.to` over plain SMTP.
 *
 * @param server The mail server.
 * @param mail   The message.
 */
export async function deliverMail(
	server: MailServer,
	mail: OutgoingMail,
): Promise<void> {
	const data = messageSource(mail).replace(/^\./gm, '..')
	const steps = [
		'EHLO e2e.test',
		`MAIL FROM:<${mail.from}>`,
		`RCPT TO:<${mail.to}>`,
		'DATA',
		`${data}\r\n.`,
		'QUIT',
	]

	await new Promise<void>((resolve, reject) => {
		const socket = net.connect(server.smtpPort, server.host)
		let buffer = ''
		let step = -1
		socket.setTimeout(15_000, () => socket.destroy(new Error('SMTP timed out')))
		socket.on('error', reject)
		socket.on('close', () =>
			step >= steps.length - 1
				? resolve()
				: reject(new Error(`SMTP closed at step ${step}`)),
		)
		socket.on('data', (chunk) => {
			buffer += chunk.toString()
			// Wait for a complete final reply line ("250 ok", not "250-ext").
			const lines = buffer.split('\r\n').filter((line) => line !== '')
			const last = lines[lines.length - 1] ?? ''
			if (!/^\d{3} /.test(last) || !buffer.endsWith('\r\n')) {
				return
			}
			buffer = ''
			if (!/^[23]/.test(last)) {
				socket.destroy(new Error(`SMTP refused: ${last}`))
				return
			}
			step++
			if (step < steps.length) {
				socket.write(`${steps[step]}\r\n`)
			}
		})
	})
}

/**
 * The signed-in user's Mail account for `address` on the mail server, made
 * when it does not exist yet. Returns the account id and its INBOX id.
 *
 * @param api     Authenticated request context.
 * @param token   CSRF request token.
 * @param server  The mail server.
 * @param address The account's address (also its login on GreenMail).
 */
export async function ensureMailAccount(
	api: APIRequestContext,
	token: string,
	server: MailServer,
	address: string,
): Promise<{ accountId: number; inboxId: number }> {
	const headers = { requesttoken: token, 'Content-Type': 'application/json' }
	const listed = await api.get('/index.php/apps/mail/api/accounts', { headers })
	const accounts: any[] = listed.ok() ? await listed.json() : []
	let account = accounts.find(
		(row) =>
			String(row.emailAddress ?? '').toLowerCase() === address.toLowerCase(),
	)

	if (!account) {
		const made = await api.post('/index.php/apps/mail/api/accounts', {
			headers,
			data: {
				accountName: address,
				emailAddress: address,
				imapHost: server.accountHost,
				imapPort: server.imapPort,
				imapSslMode: 'none',
				imapUser: address,
				imapPassword: 'demo',
				smtpHost: server.accountHost,
				smtpPort: server.smtpPort,
				smtpSslMode: 'none',
				smtpUser: address,
				smtpPassword: 'demo',
				authMethod: 'password',
			},
		})
		if (!made.ok()) {
			throw new Error(
				`Mail refused the account: ${made.status()} ${await made.text()}`,
			)
		}
		const body = await made.json()
		account = body?.data ?? body
	}

	const accountId = Number(account.accountId ?? account.id)
	const boxes = await api.get(
		`/index.php/apps/mail/api/mailboxes?accountId=${accountId}`,
		{ headers },
	)
	const listedBoxes = boxes.ok() ? await boxes.json() : {}
	const rows: any[] = listedBoxes?.mailboxes ?? listedBoxes?.data?.mailboxes ?? []
	const inbox = rows.find(
		(row) => String(row.name ?? '').toUpperCase() === 'INBOX',
	)
	if (!inbox) {
		throw new Error(`Mail account ${accountId} has no INBOX`)
	}
	return { accountId, inboxId: Number(inbox.databaseId ?? inbox.id) }
}
