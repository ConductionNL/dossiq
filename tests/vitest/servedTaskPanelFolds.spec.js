// @vitest-environment jsdom
/**
 * The case page's task list, served beside the tabs and collapsed, is drawn
 * folded to its header by the library's detail page, and opens on a click.
 *
 * Both halves together: dossiq's `servedLayoutDetailPage` asks the
 * buildiq-page-layout leaf on the case and marks the side card `collapsible`
 * and `collapsed`; nextcloud-vue's CnDetailPage (through CnDetailWidgetHost,
 * nextcloud-vue#2612 `detail-card-folds`) folds a card whose widget says so.
 * The task list is a Widget, so it is folded on CnWidgetWrapper's chrome: its
 * content hidden and its collapse button saying "Expand". Mounted on the
 * manifest's real CaseDetail config.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-07-competitor-parity-2026-09/tasks.md#15
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import CnDetailPage from '@conduction/nextcloud-vue/src/components/CnDetailPage/CnDetailPage.vue'
import registry from '../../src/registry.js'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => {
	const stub = await importOriginal()
	// buildiq serves the case page layout on this instance. The rest stays the
	// suite's stub, which leaves exports it does not name undefined, as an
	// unmocked import of it does.
	const useAppStatus = (app) => ({
		installed: { value: app === 'buildiq' },
		enabled: { value: app === 'buildiq' },
		loading: { value: false },
	})
	return new Proxy(stub, {
		get: (target, key) => (key === 'useAppStatus' ? useAppStatus : target[key]),
		has: () => true,
	})
})
vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: () => {},
	showError: () => {},
	showWarning: () => {},
	showInfo: () => {},
	getFilePickerBuilder: () => ({}),
}))
vi.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'admin', displayName: 'Admin' }),
	getRequestToken: () => 'token',
	onRequestTokenUpdate: () => {},
}))
vi.mock('@nextcloud/password-confirmation', () => ({
	addPasswordConfirmationInterceptors: () => {},
	confirmPassword: async () => {},
	PwdConfirmationMode: {},
}))
vi.mock('axios-retry', () => {
	const retry = Object.assign(() => {}, {
		exponentialDelay: () => 0,
		isNetworkOrIdempotentRequestError: () => false,
	})
	return {
		default: retry,
		exponentialDelay: () => 0,
		isNetworkOrIdempotentRequestError: () => false,
	}
})

const { servedLayoutDetailPage } =
	await import('../../src/components/case/ServedLayoutDetailPage.js')

const ROOT = path.resolve(__dirname, '../..')
const register = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'lib', 'Settings', 'dossiq_register.json'),
		'utf8',
	),
)
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const pageConfig = manifest.pages.find((page) => page.id === 'CaseDetail').config

const SCHEMA = { ...register.components.schemas.case, id: 5, slug: 'case' }
const CASE = {
	id: 'case-1',
	'@self': { id: 'case-1', register: 'dossiq', schema: 'case' },
	title: 'Woo request',
	caseType: 'type-1',
	assignee: 'admin',
	isDraft: false,
}
const CASE_TYPE = {
	id: 'type-1',
	title: 'Woo request',
	'@self': { id: 'type-1', register: 'dossiq', schema: 'caseType' },
}
const LEAF = /\/objects\/dossiq\/case\/case-1\/integrations\/buildiq-page-layout$/

globalThis.ResizeObserver =
	globalThis.ResizeObserver
	|| class {
		observe() {}
		unobserve() {}
		disconnect() {}
	}

/** The panel the leaf serves in the current test. */
let servedPanel = null

/**
 * Answer the page's fetch reads like OpenRegister does.
 *
 * @param {string} url The url.
 * @return {Promise<Response>} The response.
 */
async function fakeFetch(url) {
	let body = { results: [] }
	if (/\/schemas\/case(\?|$)/.test(url)) {
		body = SCHEMA
	} else if (/\/objects\/dossiq\/caseType\/type-1(\?|$)/.test(url)) {
		body = CASE_TYPE
	} else if (/\/objects\/dossiq\/case\/case-1(\?|$)/.test(url)) {
		body = CASE
	}
	return new Response(JSON.stringify(body), {
		status: 200,
		headers: { 'content-type': 'application/json' },
	})
}

/**
 * Mount the case page as dossiq mounts it, and let it settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountCasePage() {
	const pinia = createPinia()
	setActivePinia(pinia)
	const wrapper = mount(servedLayoutDetailPage(CnDetailPage), {
		props: { ...pageConfig, objectId: 'case-1' },
		global: { plugins: [pinia], provide: { cnRegistry: registry } },
		attachTo: document.body,
	})
	for (let round = 0; round < 4; round++) {
		await flushPromises()
		await new Promise((resolve) => setTimeout(resolve, 200))
	}
	return wrapper
}

/**
 * The widget chrome the served task list is drawn in, in the side column.
 *
 * @param {object} wrapper The page.
 * @return {Element|null} The chrome.
 */
function taskCard(wrapper) {
	return wrapper.element.querySelector(
		'[data-testid="cn-detail-page-side-case-tasks"] .cn-widget-wrapper',
	)
}

/**
 * Whether the chrome is folded to its header: the folded class, the content
 * hidden and the collapse button saying it would expand (a card that does not
 * fold has no such button).
 *
 * @param {Element} card The chrome.
 * @return {boolean} Folded.
 */
function isFolded(card) {
	const content = card.querySelector('.cn-widget-wrapper__content')
	const button = card.querySelector('[data-testid="cn-widget-wrapper-collapse"]')
	const folded = card.classList.contains('cn-widget-wrapper--collapsed')
	expect(
		content.style.display === 'none',
		'the content is hidden exactly when folded',
	).toBe(folded)
	if (button === null) {
		// A card that does not fold draws no collapse button; it is open.
		expect(folded, 'a card without a collapse button cannot be folded').toBe(
			false,
		)
		return folded
	}
	expect(button.getAttribute('aria-expanded'), 'the button says the state').toBe(
		folded ? 'false' : 'true',
	)
	return folded
}

describe('the served task panel beside the case tabs', () => {
	beforeEach(() => {
		servedPanel = null
		globalThis.fetch = vi.fn(fakeFetch)
		for (const verb of ['get', 'post', 'put', 'patch', 'delete']) {
			axios[verb].mockReset()
			axios[verb].mockImplementation(async (url) => {
				if (verb === 'get' && LEAF.test(String(url))) {
					return {
						data: {
							items: [{ taskList: { panel: servedPanel } }],
							total: 1,
						},
					}
				}
				return {
					data: /\/caseType\/type-1(\?|$)/.test(String(url))
						? CASE_TYPE
						: { results: [] },
				}
			})
		}
	})

	it('draws the task list folded to its header when served collapsed, and opens it on a click', async () => {
		servedPanel = { placement: 'side', tabs: [], collapsed: true }
		const wrapper = await mountCasePage()

		const card = taskCard(wrapper)
		expect(card, 'the task list is drawn in the side column').toBeTruthy()
		expect(
			card.querySelector('.cn-widget-wrapper__title').textContent,
		).toContain('Tasks')
		expect(isFolded(card), 'served collapsed, it starts folded').toBe(true)

		card.querySelector('[data-testid="cn-widget-wrapper-collapse"]').click()
		await flushPromises()
		expect(isFolded(taskCard(wrapper)), 'its button opens it').toBe(false)
		wrapper.unmount()
	}, 60000)

	it('draws it open when served beside the tabs but not collapsed', async () => {
		servedPanel = { placement: 'side', tabs: [], collapsed: false }
		const wrapper = await mountCasePage()

		const card = taskCard(wrapper)
		expect(card, 'the task list is drawn in the side column').toBeTruthy()
		expect(isFolded(card), 'not served collapsed, it is drawn open').toBe(false)
		wrapper.unmount()
	}, 60000)
})
