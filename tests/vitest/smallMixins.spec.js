// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The small shared mixins: loadOnMount loads on mount, caseTypeWidget reads
 * the case type from the route, modalForm closes when the dialog closes, and
 * the dialog mixins declare the props their dialogs are opened with.
 */

import { describe, expect, it, vi } from 'vitest'
import { caseShareDialog } from '../../src/mixins/caseShareDialog.js'
import { caseTypeWidget } from '../../src/mixins/caseTypeWidget.js'
import { fileNodeDialog } from '../../src/mixins/fileNodeDialog.js'
import { loadOnMount } from '../../src/mixins/loadOnMount.js'
import { modalForm } from '../../src/mixins/modalForm.js'
import { savingEmitter } from '../../src/mixins/savingEmitter.js'

describe('loadOnMount', () => {
	it('awaits load() when the component mounts', async () => {
		const vm = { load: vi.fn().mockResolvedValue(undefined) }

		await loadOnMount.mounted.call(vm)

		expect(vm.load).toHaveBeenCalledTimes(1)
	})
})

describe('caseTypeWidget', () => {
	it("reads the case type id from the route, as a string, and '' without one", () => {
		expect(
			caseTypeWidget.computed.caseTypeId.call({
				$route: { params: { id: 42 } },
			}),
		).toBe('42')
		expect(
			caseTypeWidget.computed.caseTypeId.call({ $route: { params: {} } }),
		).toBe('')
		expect(caseTypeWidget.computed.caseTypeId.call({})).toBe('')
	})
})

describe('modalForm', () => {
	it('emits close when the dialog closes, and nothing when it opens', () => {
		const vm = { $emit: vi.fn() }

		modalForm.methods.onDialogClose.call(vm, true)
		expect(vm.$emit).not.toHaveBeenCalled()

		modalForm.methods.onDialogClose.call(vm, false)
		expect(vm.$emit).toHaveBeenCalledWith('close')
	})
})

describe('the dialog mixins', () => {
	it('opens a share dialog on a required case id, saving while it emits', () => {
		expect(caseShareDialog.props.caseId).toEqual({
			type: String,
			required: true,
		})
		expect(caseShareDialog.mixins).toContain(savingEmitter)
	})

	it('opens a file dialog on an optional file id and name', () => {
		expect(fileNodeDialog.props.fileId).toEqual({
			type: [String, Number],
			default: '',
		})
		expect(fileNodeDialog.props.fileName).toEqual({ type: String, default: '' })
	})
})
