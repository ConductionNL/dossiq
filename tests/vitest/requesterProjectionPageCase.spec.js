/*!
 * @vitest-environment jsdom
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The back-fill takes the case the detail page already holds.
 *
 * CnDetailPage binds its resolved record to the `actions` slot, where this
 * component mounts. Reading the route's case again cost one request on every
 * case open (measured live 20 Dec, perf-dossiq), so the page's copy is used
 * and the component reads the case itself only when no page hands it one.
 *
 * @spec openspec/specs/initiator-display/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('../../src/store/store.js', () => ({
	initializeStores: vi.fn(async () => ({})),
	storesReady: Promise.resolve(),
}))

const { emitPageRefresh, subscribers } = vi.hoisted(() => {
	const subscribers = new Map()
	return {
		subscribers,
		emitPageRefresh: async () => {
			for (const handler of subscribers.get('cn:page:refresh') ?? []) {
				await handler()
			}
		},
	}
})

vi.mock('@nextcloud/event-bus', () => ({
	subscribe: (name, handler) => {
		subscribers.set(name, [...(subscribers.get(name) ?? []), handler])
	},
	unsubscribe: (name, handler) => {
		subscribers.set(
			name,
			(subscribers.get(name) ?? []).filter((h) => h !== handler),
		)
	},
}))

let storeStub = {}

vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => storeStub,
}))

const { default: RequesterProjection } =
	await import('../../src/components/initiator/RequesterProjection.vue')

const PERSON_ROW = {
	id: 'uuid-person-1',
	citizenServiceNumber: '999990627',
	displayName: 'Stephan Janssen',
}

/**
 * A store stub that answers register rows and counts every read.
 *
 * @param {object} [caseOnRoute] What a read of the case answers.
 * @return {object} The stub.
 */
function makeStore(caseOnRoute = { id: 'case-1' }) {
	return {
		fetchObject: vi.fn(async (type) => {
			if (type === 'case') {
				return caseOnRoute
			}
			return type === 'brpPerson' ? PERSON_ROW : null
		}),
		saveObject: vi.fn().mockResolvedValue({}),
	}
}

/**
 * Mount with the page's slot binding.
 *
 * @param {object|null} object The page's case.
 * @param {string} [routeId] The case id on the route.
 * @return {Promise<object>} The wrapper.
 */
async function mountWithPage(object, routeId = 'case-1') {
	subscribers.clear()
	const wrapper = mount(RequesterProjection, {
		props: { object },
		global: { mocks: { $route: { params: { id: routeId } } } },
	})
	await flushPromises()
	await flushPromises()
	return wrapper
}

/**
 * The case types the stub was asked for.
 *
 * @return {string[]} One entry per read.
 */
function readTypes() {
	return storeStub.fetchObject.mock.calls.map((call) => call[0])
}

describe('RequesterProjection with the page case', () => {
	it('does not read the case the page already holds', async () => {
		storeStub = makeStore()
		await mountWithPage({ id: 'case-1', requester: 'uuid-person-1' })

		expect(readTypes()).not.toContain('case')
		expect(storeStub.saveObject).toHaveBeenCalledTimes(1)
		expect(storeStub.saveObject.mock.calls[0][1]).toMatchObject({
			id: 'case-1',
			initiatorType: 'person',
			initiatorSourceId: '999990627',
			initiatorDisplayName: 'Stephan Janssen',
		})
	})

	it('matches the page case by its @self id', async () => {
		storeStub = makeStore()
		await mountWithPage({
			'@self': { id: 'case-1' },
			requester: 'uuid-person-1',
		})

		expect(readTypes()).not.toContain('case')
		expect(storeStub.saveObject.mock.calls[0][1].id).toBe('case-1')
	})

	it('waits for the page case instead of reading it while the page is loading', async () => {
		storeStub = makeStore()
		const wrapper = await mountWithPage(null)
		expect(storeStub.fetchObject).not.toHaveBeenCalled()

		await wrapper.setProps({
			object: { id: 'case-1', requester: 'uuid-person-1' },
		})
		await flushPromises()

		expect(readTypes()).not.toContain('case')
		expect(storeStub.saveObject).toHaveBeenCalledTimes(1)
	})

	it('ignores a page case that is not the one on the route', async () => {
		storeStub = makeStore()
		await mountWithPage(
			{ id: 'case-previous', requester: 'uuid-person-1' },
			'case-1',
		)

		expect(storeStub.fetchObject).not.toHaveBeenCalled()
		expect(storeStub.saveObject).not.toHaveBeenCalled()
	})

	it('checks a refreshed copy only when its requester changed', async () => {
		storeStub = makeStore()
		const projected = {
			id: 'case-1',
			requester: 'uuid-person-1',
			initiatorType: 'person',
			initiatorSourceId: '999990627',
			initiatorDisplayName: 'Stephan Janssen',
		}
		const wrapper = await mountWithPage(projected)
		const readsAfterOpen = storeStub.fetchObject.mock.calls.length

		// A refresh that leaves the requester alone: a new copy, same requester.
		await wrapper.setProps({ object: { ...projected, title: 'Renamed' } })
		await emitPageRefresh()
		await flushPromises()
		expect(storeStub.fetchObject.mock.calls.length).toBe(readsAfterOpen)

		// A form replaced the requester: checked again.
		await wrapper.setProps({
			object: { ...projected, requester: 'uuid-person-2' },
		})
		await flushPromises()
		expect(storeStub.fetchObject.mock.calls.length).toBeGreaterThan(
			readsAfterOpen,
		)
		expect(readTypes()).not.toContain('case')
	})

	it('still reads the case itself on a page refresh when no page hands it one', async () => {
		storeStub = makeStore({ id: 'case-1' })
		subscribers.clear()
		mount(RequesterProjection, {
			global: { mocks: { $route: { params: { id: 'case-1' } } } },
		})
		await flushPromises()
		expect(readTypes()).toEqual(['case'])

		await emitPageRefresh()
		await flushPromises()
		expect(readTypes()).toEqual(['case', 'case'])
	})
})
