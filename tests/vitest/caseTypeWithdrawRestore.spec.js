// @vitest-environment jsdom
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#5834: a case type can be withdrawn from New case and restored, from
 * the Case types list and from the case type page. The server act already
 * existed (CaseTypeRetirementService); these assertions guard the wiring:
 * the row handlers exist in the registry and call the starter routes, the
 * header actions post to routes that exist, Withdraw and Restore never show
 * together, the Status column reads Withdrawn, and the delete refusal points
 * at an action that is there.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

import { compareVisibleWhen } from '@conduction/nextcloud-vue/src/utils/visibleWhen.js'
import axios from '@nextcloud/axios'
import fs from 'fs'
import path from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import formatters from '../../src/services/formatters.js'
import {
	refusalText,
	restoreWithdrawnCaseType,
	withdrawCaseType,
} from '../../src/utils/caseTypeRetirement.js'

const mockShowSuccess = vi.fn()
const mockShowError = vi.fn()

vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: (...a) => mockShowSuccess(...a),
	showError: (...a) => mockShowError(...a),
}))

const mockEmit = vi.fn()

vi.mock('@nextcloud/event-bus', async (importOriginal) => ({
	...(await importOriginal()),
	emit: (...a) => mockEmit(...a),
}))

const ROOT = path.resolve(__dirname, '../..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const manifest = JSON.parse(read('src', 'manifest.json'))
const routes = read('appinfo', 'routes.php')
const registrySource = read('src', 'registry.js')
const iconsSource = read('src', 'icons.js')
const page = (id) => manifest.pages.find((p) => p.id === id)
const action = (list, id) => (list || []).find((a) => a.id === id)

/**
 * Whether a local visibleWhen holds for a record (`all` of field conditions).
 *
 * @param {object} cond The condition.
 * @param {object} record The record.
 * @return {boolean}
 */
function holds(cond, record) {
	const parts = Array.isArray(cond.all) ? cond.all : [cond]
	return parts.every((part) =>
		compareVisibleWhen(record[part.field], part.op, part.value),
	)
}

const PUBLISHED = { id: 'ct-1', title: 'Subsidie coronasteun', isDraft: false }
const WITHDRAWN = { ...PUBLISHED, lifecycleAct: 'retired' }
const RESTORED = { ...PUBLISHED, lifecycleAct: 'restored' }
const DRAFT = { id: 'ct-2', title: 'Nieuw', isDraft: true }

beforeEach(() => {
	mockShowSuccess.mockReset()
	mockShowError.mockReset()
	vi.restoreAllMocks()
})

describe('withdraw and restore on the case type page', () => {
	const headerActions = page('CaseTypeDetail').config.headerActions

	it('posts to the starter routes that exist', () => {
		expect(action(headerActions, 'case-type-withdraw')).toMatchObject({
			type: 'api-call',
			method: 'POST',
			url: '/apps/dossiq/api/starter/case-types/@objectId/retire',
			label: 'Withdraw',
		})
		expect(action(headerActions, 'case-type-restore')).toMatchObject({
			type: 'api-call',
			method: 'POST',
			url: '/apps/dossiq/api/starter/case-types/@objectId/restore',
			label: 'Restore',
		})
		expect(routes).toContain(
			"'url' => '/api/starter/case-types/{caseTypeId}/retire'",
		)
		expect(routes).toContain(
			"'url' => '/api/starter/case-types/{caseTypeId}/restore'",
		)
	})

	it.each([
		['a published case type', PUBLISHED, true, false],
		['a restored case type', RESTORED, true, false],
		['a withdrawn case type', WITHDRAWN, false, true],
		['a draft', DRAFT, false, false],
	])(
		'on %s offers Withdraw %s and Restore %s',
		(_name, record, withdraw, restore) => {
			expect(
				holds(
					action(headerActions, 'case-type-withdraw').visibleWhen,
					record,
				),
			).toBe(withdraw)
			expect(
				holds(
					action(headerActions, 'case-type-restore').visibleWhen,
					record,
				),
			).toBe(restore)
		},
	)

	it('registers both icons', () => {
		for (const name of ['ArchiveArrowDownOutline', 'ArchiveArrowUpOutline']) {
			expect(iconsSource).toContain(`import ${name} from`)
		}
	})
})

describe('withdraw and restore on the Case types list', () => {
	const actions = page('CaseTypes').config.actions

	it('dispatches to registered handlers, shown on the same records as the page', () => {
		expect(action(actions, 'withdraw')).toMatchObject({
			type: 'handler',
			handler: 'withdrawCaseType',
		})
		expect(action(actions, 'restore')).toMatchObject({
			type: 'handler',
			handler: 'restoreWithdrawnCaseType',
		})
		expect(registrySource).toMatch(
			/withdrawCaseType: \{\n\t\tkind: 'handler',\n\t\thandler: withdrawCaseType,/,
		)
		expect(registrySource).toMatch(
			/restoreWithdrawnCaseType: \{\n\t\tkind: 'handler',\n\t\thandler: restoreWithdrawnCaseType,/,
		)
		const detail = page('CaseTypeDetail').config.headerActions
		expect(action(actions, 'withdraw').visibleWhen).toEqual(
			action(detail, 'case-type-withdraw').visibleWhen,
		)
		expect(action(actions, 'restore').visibleWhen).toEqual(
			action(detail, 'case-type-restore').visibleWhen,
		)
	})

	it('withdraws through the retire route and says so', async () => {
		const post = vi
			.spyOn(axios, 'post')
			.mockResolvedValue({ data: { ok: true, state: 'retired' } })
		await expect(withdrawCaseType({ item: PUBLISHED })).resolves.toBe(true)
		expect(post.mock.calls[0][0]).toContain(
			'/api/starter/case-types/ct-1/retire',
		)
		expect(mockShowSuccess.mock.calls[0][0]).toContain(
			'Subsidie coronasteun is withdrawn',
		)
		expect(mockEmit).toHaveBeenCalledWith('cn:page:refresh')
	})

	it('does nothing for a row without an id', async () => {
		const post = vi
			.spyOn(axios, 'post')
			.mockResolvedValue({ data: { ok: true } })
		await expect(withdrawCaseType({ item: { title: 'No id' } })).resolves.toBe(
			false,
		)
		expect(post).not.toHaveBeenCalled()
		expect(mockShowSuccess).not.toHaveBeenCalled()
	})

	it('restores through the restore route', async () => {
		const post = vi
			.spyOn(axios, 'post')
			.mockResolvedValue({ data: { ok: true, state: 'in_use' } })
		await expect(restoreWithdrawnCaseType({ item: WITHDRAWN })).resolves.toBe(
			true,
		)
		expect(post.mock.calls[0][0]).toContain(
			'/api/starter/case-types/ct-1/restore',
		)
		expect(mockShowSuccess.mock.calls[0][0]).toContain(
			'appears under New case again',
		)
	})

	it('says why the server refused, in words', async () => {
		vi.spyOn(axios, 'post').mockRejectedValue({
			response: {
				status: 409,
				data: { ok: false, reason: 'already_retired' },
			},
		})
		await expect(withdrawCaseType({ item: WITHDRAWN })).resolves.toBe(false)
		expect(mockShowError).toHaveBeenCalledWith(refusalText('already_retired'))
		expect(refusalText('is_draft')).toContain('draft')
		expect(refusalText('something_else')).toBe('This did not work. Try again.')
	})
})

describe('the Status column and the delete refusal', () => {
	it('reads Withdrawn for a withdrawn case type', () => {
		expect(formatters.draftState(false, WITHDRAWN)).toBe('Withdrawn')
		expect(formatters.draftState(false, RESTORED)).toBe('Published')
		expect(formatters.draftState(true, DRAFT)).toBe('Draft')
	})

	it('points the delete refusal at Withdraw, which the page now offers', () => {
		const guard = read('lib', 'Listener', 'CaseTypeDeleteGuard.php')
		expect(guard).toContain('Withdraw it, or make a new version.')
		expect(guard).not.toContain('Deprecate it, or make a new version.')
	})
})
