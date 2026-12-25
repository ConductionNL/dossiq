/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The saving emitter marks the component as saving while it emits, and
 * clears the mark afterwards, also when a listener throws.
 */

import { describe, expect, it } from 'vitest'
import { savingEmitter } from '../../src/mixins/savingEmitter.js'

/**
 * A component-shaped object using the mixin, with a recording $emit.
 *
 * @param {Function} listener Called on every emit, with the saving flag at that moment.
 * @return {object} The component.
 */
function component(listener) {
	const vm = { ...savingEmitter.data(), ...savingEmitter.methods }
	vm.$emit = (event, payload) => listener(event, payload, vm.saving)
	return vm
}

describe('savingEmitter', () => {
	it('starts not saving', () => {
		expect(savingEmitter.data()).toEqual({ saving: false })
	})

	it('is saving while it emits, and not after', () => {
		const seen = []
		const vm = component((event, payload, saving) =>
			seen.push([event, payload, saving]),
		)

		vm.emitWhileSaving('save', { id: 1 })

		expect(seen).toEqual([['save', { id: 1 }, true]])
		expect(vm.saving).toBe(false)
	})

	it('clears the mark when a listener throws', () => {
		const vm = component(() => {
			throw new Error('listener failed')
		})

		expect(() => vm.emitWhileSaving('save', {})).toThrow('listener failed')
		expect(vm.saving).toBe(false)
	})
})
