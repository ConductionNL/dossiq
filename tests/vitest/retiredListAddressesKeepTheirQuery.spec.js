// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lists that became views of the case list keep the filter a deep link
 * names: `/queue?caseType=…` opens the team-queue view narrowed to that case
 * type, not the whole view.
 *
 * @spec openspec/specs/add-work-queue/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { routesFromManifest } from '../../src/utils/manifestRoutes.js'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)

/**
 * A router over the shipped manifest.
 *
 * @return {Promise<object>} The router.
 */
async function router() {
	const { createMemoryHistory, createRouter } = await import('vue-router')
	return createRouter({
		history: createMemoryHistory(),
		routes: routesFromManifest(manifest, {}),
	})
}

describe('a retired list address keeps its query', () => {
	it.each([
		['/queue', 'default:team-queue'],
		['/my-work', 'default:my-work'],
		['/privacy/requests', 'default:data-subject-requests'],
		['/subsidies', 'default:subsidies'],
	])('%s still opens %s with nothing else asked', async (address, view) => {
		const r = await router()
		await r.push(address)
		expect(r.currentRoute.value.name).toBe('Cases')
		expect(r.currentRoute.value.query).toEqual({ savedView: view })
	})

	it('carries the case type and the title a queue link names', async () => {
		const r = await router()
		await r.push('/queue?caseType=ct-1&title=Dakkapel')
		expect(r.currentRoute.value.name).toBe('Cases')
		expect(r.currentRoute.value.query).toEqual({
			caseType: 'ct-1',
			title: 'Dakkapel',
			savedView: 'default:team-queue',
		})
	})

	it('names the view of the old address over any savedView in the link', async () => {
		const r = await router()
		await r.push('/queue?savedView=default:my-work')
		expect(r.currentRoute.value.query.savedView).toBe('default:team-queue')
	})
})
