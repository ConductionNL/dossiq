/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The bundled manifest loses its rationale keys (build/strip-notes-loader.js),
 * but not the `_note` nextcloud-vue's schema requires on a custom page with an
 * app component. Without it the resolved manifest failed validation at
 * runtime, the server delta with the case-type views was thrown away and
 * `/cases?savedView=default:complaints` opened All cases, unfiltered.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-a-complaint-is-a-case-of-the-shipped-complaint-case-type-req-cmp-ct-01
 */

import fs from 'fs'
import { createRequire } from 'module'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { validateManifestV2 } from '../../node_modules/@conduction/nextcloud-vue/src/utils/validateManifest.js'

const require = createRequire(import.meta.url)
const ROOT = path.resolve(__dirname, '../..')
const { withoutNotes, noteIsRequired } = require(
	path.join(ROOT, 'build/strip-notes-loader.js'),
)

const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)

describe('strip-notes-loader keeps the schema-required note', () => {
	it('keeps _note on a custom page with an app component and drops it elsewhere', () => {
		const out = withoutNotes({
			pages: [
				{ id: 'A', type: 'custom', component: 'PublicStatus', _note: 'why' },
				{
					id: 'B',
					type: 'custom',
					component: 'CnDashboardPage',
					_note: 'why',
				},
				{
					id: 'C',
					type: 'index',
					_note: 'why',
					config: { _columnsNote: 'x', _view: 'kept' },
				},
			],
		})
		expect(out.pages[0]._note).toBe('why')
		expect(out.pages[1]._note).toBeUndefined()
		expect(out.pages[2]._note).toBeUndefined()
		expect(out.pages[2].config).toEqual({ _view: 'kept' })
	})

	it('treats a custom page without a component as needing its note', () => {
		expect(noteIsRequired({ type: 'custom' })).toBe(true)
		expect(noteIsRequired({ type: 'custom', component: 'CnFoo' })).toBe(false)
		expect(noteIsRequired({ type: 'detail', component: 'Foo' })).toBe(false)
	})

	it('leaves every custom page of the bundled manifest valid against the schema', () => {
		const stripped = withoutNotes(manifest)
		const errors = (validateManifestV2(stripped).errors || []).filter((error) =>
			String(error).includes('_note'),
		)
		expect(errors).toEqual([])
	})
})
