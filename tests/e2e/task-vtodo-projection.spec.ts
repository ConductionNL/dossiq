/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A dossiq task reaches Nextcloud Tasks, and ticking it off there completes it
 * (dossiq-duplication-to-abstractions 2.6).
 *
 * WHAT THIS PROVES, AND WHOSE CODE IT IS
 * --------------------------------------
 * Dossiq writes no CalDAV code (design D-4). The projection is OpenRegister's:
 * after a task transition commits, `TaskCalendarProjector` renders the engine
 * task as a VTODO in the ASSIGNEE's first VTODO-capable calendar, and
 * `TaskVtodoWriteBackPlugin` hands a client's edit of that VTODO to
 * `TaskVtodoWriteBackGate`. What only an instance can show is that a task
 * DOSSIQ created, through a status transition on one of its cases, takes that
 * whole path: the calendar object appears, and a `STATUS:COMPLETED` written
 * the way the Tasks app writes it moves the engine task to `completed`.
 *
 * The projection runs in the request that commits the transition, so no cron
 * and no worker pass is needed here.
 *
 * A CALENDAR THE TASKS APP WOULD HAVE MADE
 * ----------------------------------------
 * Nextcloud 34 gives a new user a `personal` calendar holding VEVENT only, so
 * a fresh rig has nowhere to project a VTODO and the projector, correctly,
 * writes nothing. The Tasks app creates a VTODO calendar when a user first
 * opens it; this spec does the same over CalDAV when the user has none, and
 * removes it again afterwards.
 *
 * @e2e openspec/changes/dossiq-duplication-to-abstractions/tasks.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	executeTransition,
	getRequestToken,
	objectId,
	RUN_PREFIX,
	seedCase,
	updateObject,
} from './helpers/fixtures.ts'

/** The engine's own table. A flow task is not an OpenRegister object. */
const FLOW_TASKS_BASE = '/index.php/apps/openregister/api/flow-tasks'

/** The transition the seeded workflow declares. */
const START = 'vtodo-start'

/** The checklist item the working status asks for. */
const ITEM = `${RUN_PREFIX} Check the file is complete`

let api: APIRequestContext
let token = ''
let currentUser = ''

/** The calendar this run made, when the user had no VTODO calendar. */
let madeCalendar = ''

const seeded = { caseType: '', intake: '', progress: '', caseId: '' }

/** The engine task the transition created, and where its VTODO lives. */
const projected = { task: '', href: '', etag: '', body: '' }

/**
 * Headers for a CalDAV request on the browser session.
 *
 * Nextcloud's DAV server takes the session cookie only with the CSRF token
 * beside it; without it the request answers 401 as if signed out.
 *
 * @param extra Further headers.
 */
function dav(extra: Record<string, string> = {}): Record<string, string> {
	return { requesttoken: token, ...extra }
}

/**
 * The calendars of the signed-in user's OWN that accept a VTODO.
 *
 * Only the user's own calendars count, because those are what the projector
 * looks in (`VtodoCalendarLocator`, the CalDAV backend's calendars for the
 * user). The calendar home also lists app-generated collections, such as
 * OpenRegister's schema calendars (`app-generated--dav-wrapper--…`), which
 * advertise VTODO too; a spec that counted one would make no calendar and then
 * find no projection.
 *
 * @return Collection hrefs, each ending in a slash.
 */
async function vtodoCalendars(): Promise<string[]> {
	const res = await api.fetch(`/remote.php/dav/calendars/${currentUser}/`, {
		method: 'PROPFIND',
		headers: dav({ Depth: '1', 'Content-Type': 'application/xml' }),
		data:
			'<?xml version="1.0"?><d:propfind xmlns:d="DAV:" '
			+ 'xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop>'
			+ '<c:supported-calendar-component-set/></d:prop></d:propfind>',
	})
	expect(res.status(), `PROPFIND calendar home -> ${res.status()}`).toBe(207)

	const xml = await res.text()
	const found: string[] = []
	for (const response of xml.split(/<d:response>/i).slice(1)) {
		const href = /<d:href>([^<]+)<\/d:href>/i.exec(response)?.[1] ?? ''
		if (href === '' || href.includes('/app-generated--')) continue
		if (/name="VTODO"/i.test(response)) found.push(href)
	}
	return found
}

/**
 * Read one engine task.
 *
 * @param uuid The engine task uuid.
 */
async function engineTask(uuid: string): Promise<any> {
	const res = await api.get(`${FLOW_TASKS_BASE}/${uuid}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok(), `read task ${uuid} -> ${res.status()}`).toBeTruthy()
	const body = await res.json()
	return body?.results ?? body
}

test.describe('A dossiq task is projected into Nextcloud Tasks and written back', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		const whoami = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(whoami.ok(), `whoami -> ${whoami.status()}`).toBeTruthy()
		currentUser = String((await whoami.json())?.ocs?.data?.id ?? '')
		expect(currentUser, 'the session must resolve to a user id').not.toBe('')

		if ((await vtodoCalendars()).length === 0) {
			madeCalendar = `/remote.php/dav/calendars/${currentUser}/${RUN_PREFIX.toLowerCase()}-tasks/`
			const made = await api.fetch(madeCalendar, {
				method: 'MKCALENDAR',
				headers: dav({ 'Content-Type': 'application/xml' }),
				data:
					'<?xml version="1.0"?><c:mkcalendar xmlns:d="DAV:" '
					+ 'xmlns:c="urn:ietf:params:xml:ns:caldav"><d:set><d:prop>'
					+ `<d:displayname>${RUN_PREFIX} Tasks</d:displayname>`
					+ '<c:supported-calendar-component-set><c:comp name="VTODO"/>'
					+ '</c:supported-calendar-component-set></d:prop></d:set></c:mkcalendar>',
			})
			expect(made.status(), `MKCALENDAR -> ${made.status()}`).toBe(201)
		}

		seeded.caseType = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} VTODO projection`,
				identifier: `${RUN_PREFIX.toLowerCase()}-vtodo`,
				description: 'Throwaway caseType for the task VTODO projection e2e.',
			}),
		)
		seeded.intake = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} Intake`,
				caseType: seeded.caseType,
				order: 1,
				isFinal: false,
				checklist: [],
			}),
		)
		seeded.progress = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} In behandeling`,
				caseType: seeded.caseType,
				order: 2,
				isFinal: false,
				checklist: [{ title: ITEM, required: false }],
			}),
		)
		await updateObject(api, token, 'caseType', seeded.caseType, {
			initialStatus: seeded.intake,
		})
		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} VTODO projection workflow`,
			caseType: seeded.caseType,
			isActive: true,
			isDraft: false,
			version: 1,
			transitions: JSON.stringify([
				{
					id: START,
					label: `${RUN_PREFIX} Start behandeling`,
					fromStatus: seeded.intake,
					toStatus: seeded.progress,
					guards: [],
				},
			]),
		})

		// The case's `assignee` is its handler, and a checklist task goes to
		// the handler (CreateTaskHandler, step 3): the calendar it lands in is
		// that user's.
		seeded.caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} vtodo`,
				caseType: seeded.caseType,
				status: seeded.intake,
				assignee: currentUser,
			}),
		)
	})

	test.afterAll(async () => {
		if (projected.task !== '') {
			await api
				.post(`${FLOW_TASKS_BASE}/${projected.task}/cancel`, {
					headers: {
						requesttoken: token,
						'OCS-APIRequest': 'true',
						'Content-Type': 'application/json',
					},
					data: {},
				})
				.catch(() => undefined)
		}
		if (madeCalendar !== '') {
			await api
				.fetch(madeCalendar, { method: 'DELETE', headers: dav() })
				.catch(() => undefined)
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	test("the task a transition creates appears in the handler's Tasks calendar", async () => {
		const moved = await executeTransition(api, token, seeded.caseId, START)
		expect(moved.status, JSON.stringify(moved.body)).toBe(200)

		const query = new URLSearchParams({
			objectUuid: seeded.caseId,
			scope: 'all',
			limit: '50',
		})
		const listed = await api.get(`${FLOW_TASKS_BASE}?${query.toString()}`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(listed.ok(), `list tasks -> ${listed.status()}`).toBeTruthy()
		const rows: any[] = (await listed.json())?.results ?? []
		const task = rows.find((row) => String(row.title) === ITEM)
		expect(task, 'the status brought its checklist task').toBeTruthy()
		expect(String(task.assignee), 'the task goes to the handler').toBe(
			currentUser,
		)
		projected.task = String(task.uuid)

		// The projector writes into the user's FIRST VTODO calendar, so every
		// one is asked; the object uri is fixed by the task uuid.
		for (const calendar of await vtodoCalendars()) {
			const href = `${calendar}openregister-task-${projected.task}.ics`
			const res = await api.get(href, { headers: dav() })
			if (res.status() !== 200) continue
			projected.href = href
			projected.etag = res.headers().etag ?? ''
			projected.body = await res.text()
			break
		}
		expect(
			projected.href,
			'a VTODO for the task exists in a Tasks calendar',
		).not.toBe('')
		expect(projected.body).toContain('BEGIN:VTODO')
		expect(projected.body).toContain(`X-OPENREGISTER-TASK:${projected.task}`)
		expect(projected.body).toContain(
			`X-OPENREGISTER-TASK-ASSIGNEE:${currentUser}`,
		)
		expect(projected.body).toContain('STATUS:NEEDS-ACTION')
	})

	test('ticking it off in the calendar completes the engine task', async () => {
		test.skip(projected.href === '', 'no projected VTODO to tick off')

		// What the Tasks app writes when a user ticks a task: STATUS, the
		// percentage and the completion stamp, on the same object.
		const stamp = new Date()
			.toISOString()
			.replace(/[-:]/g, '')
			.replace(/\.\d+/, '')
		const ticked = projected.body
			.replace(/\r?\n/g, '\r\n')
			.replace(/STATUS:NEEDS-ACTION/, 'STATUS:COMPLETED')
			.replace(
				/END:VTODO/,
				`PERCENT-COMPLETE:100\r\nCOMPLETED:${stamp}\r\nEND:VTODO`,
			)

		const headers = dav({ 'Content-Type': 'text/calendar; charset=utf-8' })
		if (projected.etag !== '') headers['If-Match'] = projected.etag
		const put = await api.put(projected.href, { headers, data: ticked })
		expect(
			put.status(),
			`PUT ticked VTODO -> ${put.status()} ${await put.text()}`,
		).toBeLessThan(300)

		const task = await engineTask(projected.task)
		expect(String(task.state), 'the engine task after the calendar tick').toBe(
			'completed',
		)
		expect(
			String(task.completedBy ?? ''),
			'completed by the user who ticked it',
		).toBe(currentUser)

		// The stored VTODO is the engine's fresh rendering, not the client's.
		const after = await api.get(projected.href, { headers: dav() })
		expect(after.status()).toBe(200)
		expect(await after.text()).toContain('STATUS:COMPLETED')
	})

	test('removing the VTODO does not cancel the task', async () => {
		test.skip(projected.href === '', 'no projected VTODO to remove')

		const removed = await api.fetch(projected.href, {
			method: 'DELETE',
			headers: dav(),
		})
		expect(removed.status(), 'a projected VTODO cannot be deleted').toBe(403)
		expect(String((await engineTask(projected.task)).state)).toBe('completed')
	})
})
