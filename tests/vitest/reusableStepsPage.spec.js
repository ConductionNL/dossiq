// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#5840 part 1: reusable process steps get a settings list. An
 * administrator adds and edits a step there; Delete goes through the server
 * (DELETE /api/starter/steps/{id}) so a step a case type still uses is refused
 * with that case type named, and the list's built-in Delete, which would
 * delete straight from OpenRegister, is off.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
 */

import axios from '@nextcloud/axios'
import { subscribe, unsubscribe } from '@nextcloud/event-bus'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	deleteRefusalText,
	deleteReusableStep,
} from '../../src/utils/reusableSteps.js'

const mockShowSuccess = vi.fn()
const mockShowError = vi.fn()

vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: (...a) => mockShowSuccess(...a),
	showError: (...a) => mockShowError(...a),
}))

const ROOT = path.resolve(__dirname, '../..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const fragment = JSON.parse(read('src', 'manifest.d', '69-reusable-steps.json'))
const registrySource = read('src', 'registry.js')
const iconsSource = read('src', 'icons.js')
const routes = read('appinfo', 'routes.php')
const nl = JSON.parse(read('l10n', 'source', 'nl.json')).translations

const STEP = { id: 'st-1', name: 'Welstandsadvies vragen' }

beforeEach(() => {
	mockShowSuccess.mockReset()
	mockShowError.mockReset()
	vi.restoreAllMocks()
})

describe('the Reusable steps page', () => {
	const page = fragment.pages[0]

	it('lists reusableStep objects for administrators, under Settings', () => {
		expect(page).toMatchObject({
			id: 'ReusableSteps',
			type: 'index',
			permission: 'admin',
		})
		expect(page.config).toMatchObject({
			register: 'dossiq',
			schema: 'reusableStep',
		})
		expect(fragment.menu[0]).toMatchObject({
			route: 'ReusableSteps',
			section: 'settings',
			permission: 'admin',
		})
		expect(Number.isInteger(fragment.menu[0].order)).toBe(true)
		expect(nl[page.title]).toBe('Herbruikbare stappen')
	})

	it('deletes only through the server, never the built-in Delete', () => {
		expect(page.config.showDeleteAction).toBe(false)
		expect(
			page.config.actions.find((a) => a.id === 'delete-step'),
		).toMatchObject({ type: 'handler', handler: 'deleteReusableStep' })
		expect(registrySource).toMatch(
			/deleteReusableStep: \{\n\t\tkind: 'handler',\n\t\thandler: deleteReusableStep,/,
		)
		expect(routes).toContain("'url' => '/api/starter/steps/{stepId}',")
		for (const icon of [fragment.menu[0].icon, page.config.actions[0].icon]) {
			expect(iconsSource).toContain(`import ${icon} from`)
		}
	})
})

describe('deleting a reusable step', () => {
	it('asks first and does nothing on no', async () => {
		const del = vi.spyOn(axios, 'delete')
		await expect(deleteReusableStep({ item: STEP }, () => false)).resolves.toBe(
			false,
		)
		expect(del).not.toHaveBeenCalled()
	})

	it('deletes through the starter route', async () => {
		const del = vi
			.spyOn(axios, 'delete')
			.mockResolvedValue({ data: { ok: true } })
		await expect(deleteReusableStep({ item: STEP }, () => true)).resolves.toBe(
			true,
		)
		expect(del.mock.calls[0][0]).toContain('/api/starter/steps/st-1')
		expect(mockShowSuccess).toHaveBeenCalled()
	})

	it('deletes a row known only by its @self id, and refreshes the page', async () => {
		const del = vi.spyOn(axios, 'delete').mockResolvedValue({ data: { ok: true } })
		const refreshed = vi.fn()
		subscribe('cn:page:refresh', refreshed)
		await expect(deleteReusableStep({ item: { '@self': { id: 'st-2' }, name: 'Advies' } }, () => true)).resolves.toBe(true)
		unsubscribe('cn:page:refresh', refreshed)
		expect(del.mock.calls[0][0]).toContain('/api/starter/steps/st-2')
		expect(refreshed).toHaveBeenCalledTimes(1)
	})

	it('names the case type that still uses the step', async () => {
		vi.spyOn(axios, 'delete').mockRejectedValue({
			response: {
				status: 409,
				data: {
					ok: false,
					reason: 'in_use',
					usedBy: 'Omgevingsvergunning uitgebreid',
				},
			},
		})
		await expect(deleteReusableStep({ item: STEP }, () => true)).resolves.toBe(
			false,
		)
		expect(mockShowError).toHaveBeenCalledWith(
			'Not deleted: Welstandsadvies vragen is used by Omgevingsvergunning uitgebreid. Take the step out there first.',
		)
		expect(deleteRefusalText({ reason: 'not_found' }, 'x')).toBe(
			'This step no longer exists.',
		)
	})
})
