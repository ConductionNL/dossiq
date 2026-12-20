// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * watcherApi: the watch routes it calls, for a case by default and for any
 * other register and schema.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import axios from '@nextcloud/axios'
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	CASE_TYPE,
	follow,
	setFollowing,
	unfollow,
} from '../../src/services/watcherApi.js'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

describe('watcherApi', () => {
	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('follows a case by default and answers the subscription row', async () => {
		const put = vi.spyOn(axios, 'put').mockResolvedValue({ data: { id: 'w1' } })
		expect(await follow('c 1')).toEqual({ id: 'w1' })
		expect(put).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/case/c%201/watch',
		)
		expect(CASE_TYPE).toEqual({ register: 'dossiq', schema: 'case' })
	})

	it('answers an empty object when the write has no body', async () => {
		vi.spyOn(axios, 'put').mockResolvedValue({ data: null })
		expect(await follow('c1')).toEqual({})
	})

	it('follows and unfollows an object of another register and schema', async () => {
		const put = vi.spyOn(axios, 'put').mockResolvedValue({ data: {} })
		const del = vi.spyOn(axios, 'delete').mockResolvedValue({})
		const type = { register: 'pipelinq', schema: 'lead' }
		await follow('l1', type)
		await unfollow('l1', type)
		expect(put).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/pipelinq/lead/l1/watch',
		)
		expect(del).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/pipelinq/lead/l1/watch',
		)
	})

	it('sets the wanted state on a case', async () => {
		const put = vi.spyOn(axios, 'put').mockResolvedValue({ data: {} })
		const del = vi.spyOn(axios, 'delete').mockResolvedValue({})
		await setFollowing('c1', true)
		expect(put).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/case/c1/watch',
		)
		expect(del).not.toHaveBeenCalled()
		await setFollowing('c1', 'yes')
		expect(del).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/case/c1/watch',
		)
		expect(put).toHaveBeenCalledTimes(1)
	})
})
