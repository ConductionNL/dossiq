// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A card low on a settings tab mounts (and so reads) only once it comes near
 * the viewport, and stays mounted after that (admin-settings-tabs 2.3).
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { h, nextTick } from 'vue'
import WhenNearView from '../../src/views/settings/components/WhenNearView.vue'

const observers = []

class FakeObserver {
	constructor(callback, options) {
		this.callback = callback
		this.options = options
		this.targets = []
		this.disconnected = false
		observers.push(this)
	}

	observe(target) {
		this.targets.push(target)
	}

	disconnect() {
		this.disconnected = true
	}
}

const Card = { name: 'Card', render: () => h('p', { class: 'card' }, 'card') }

function mountIt(props = {}) {
	return mount(WhenNearView, { props, slots: { default: () => h(Card) } })
}

describe('WhenNearView', () => {
	const original = window.IntersectionObserver

	afterEach(() => {
		window.IntersectionObserver = original
		observers.length = 0
	})

	it('holds a placeholder and does not mount its content while far from view', () => {
		window.IntersectionObserver = FakeObserver
		const wrapper = mountIt({ placeholderHeight: '200px' })
		expect(wrapper.findComponent(Card).exists()).toBe(false)
		expect(wrapper.attributes('style')).toContain('min-height: 200px')
		expect(observers).toHaveLength(1)
		expect(observers[0].targets[0]).toBe(wrapper.element)
		expect(observers[0].options.rootMargin).toBe('300px 0px')
	})

	it('mounts its content once near view and stops watching', async () => {
		window.IntersectionObserver = FakeObserver
		const wrapper = mountIt()
		observers[0].callback([{ isIntersecting: false }])
		await nextTick()
		expect(wrapper.findComponent(Card).exists()).toBe(false)
		observers[0].callback([{ isIntersecting: true }])
		await nextTick()
		expect(wrapper.findComponent(Card).exists()).toBe(true)
		expect(wrapper.attributes('style')).toBeUndefined()
		expect(wrapper.attributes('data-near')).toBe('true')
		expect(observers[0].disconnected).toBe(true)
	})

	it('mounts at once without an IntersectionObserver', async () => {
		window.IntersectionObserver = undefined
		const wrapper = mountIt()
		await nextTick()
		expect(wrapper.findComponent(Card).exists()).toBe(true)
	})

	it('disconnects when unmounted before it came near', () => {
		window.IntersectionObserver = FakeObserver
		const wrapper = mountIt({ margin: '50px' })
		expect(observers[0].options.rootMargin).toBe('50px 0px')
		wrapper.unmount()
		expect(observers[0].disconnected).toBe(true)
	})
})
