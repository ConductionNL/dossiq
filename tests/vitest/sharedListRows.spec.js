/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The case type labels of the Cases list share their read with the page's
 * folder pane, in either order, so the list of case types is read once.
 *
 * @spec openspec/specs/case-management/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	FOLDER_LISTS,
	installListSharing,
	readSharedListRows,
	sharingOf,
} from '../../src/services/sharedListRows.js'

/**
 * A stand-in for the library's two helpers, with nextcloud-vue's rules: a read
 * is shared only while it runs.
 *
 * @return {object} The fake library.
 */
function fakeLibrary() {
	const inFlight = new Map()
	return {
		inFlight,
		shareFolderRows: vi.fn((register, schema, read) => {
			const key = `${register}/${schema}`
			const rows = read.then(
				(list) => (Array.isArray(list) ? list : null),
				() => null,
			)
			inFlight.set(key, rows)
			rows.then(() => inFlight.delete(key))
		}),
		folderRowsInFlight: vi.fn((register, schema) =>
			inFlight.get(`${register}/${schema}`),
		),
	}
}

/**
 * Hand the library in, then read the way the page does.
 *
 * @param {string} type The registered object type.
 * @param {Function} read Reads the rows the caller's own way.
 * @param {object} lib The library module to hand in.
 * @return {Promise<Array>} The rows.
 */
function readWith(type, read, lib) {
	installListSharing(lib)
	return readSharedListRows(type, read)
}

const ROWS = [{ id: 'ct-1', title: 'Objection' }]

describe('readSharedListRows', () => {
	it('names the folder pane list of the case types', () => {
		expect(FOLDER_LISTS.caseType).toEqual(['dossiq', 'caseType'])
	})

	it('takes the rows of a folder pane read on its way and reads nothing itself', async () => {
		const lib = fakeLibrary()
		lib.shareFolderRows('dossiq', 'caseType', Promise.resolve(ROWS))
		const read = vi.fn()
		await expect(readWith('caseType', read, lib)).resolves.toEqual(ROWS)
		expect(read).not.toHaveBeenCalled()
	})

	it('reads its own way and shares that read while it runs', async () => {
		const lib = fakeLibrary()
		const read = vi.fn(() => Promise.resolve(ROWS))
		const rows = readWith('caseType', read, lib)
		expect(read).toHaveBeenCalledTimes(1)
		expect(lib.shareFolderRows).toHaveBeenCalledWith(
			'dossiq',
			'caseType',
			expect.any(Promise),
		)
		await expect(lib.folderRowsInFlight('dossiq', 'caseType')).resolves.toEqual(
			ROWS,
		)
		await expect(rows).resolves.toEqual(ROWS)
	})

	it('reads its own way when the pane read failed', async () => {
		const lib = fakeLibrary()
		lib.shareFolderRows('dossiq', 'caseType', Promise.reject(new Error('down')))
		const read = vi.fn(() => Promise.resolve(ROWS))
		await expect(readWith('caseType', read, lib)).resolves.toEqual(ROWS)
		expect(read).toHaveBeenCalledTimes(1)
	})

	it('does not share a type no folder pane lists', async () => {
		const lib = fakeLibrary()
		const read = vi.fn(() => Promise.resolve([{ id: 's-1' }]))
		await readWith('statusType', read, lib)
		expect(lib.folderRowsInFlight).not.toHaveBeenCalled()
		expect(lib.shareFolderRows).not.toHaveBeenCalled()
	})

	it('reads its own way on a library release without the helpers', async () => {
		const read = vi.fn(() => Promise.resolve(ROWS))
		expect(sharingOf({})).toBeNull()
		await expect(readWith('caseType', read, {})).resolves.toEqual(ROWS)
		expect(read).toHaveBeenCalledTimes(1)
	})
})

describe('installListSharing', () => {
	it('uses the handed-in library by default', async () => {
		const lib = fakeLibrary()
		expect(installListSharing(lib)).toBe(true)
		const read = vi.fn(() => Promise.resolve(ROWS))
		await readSharedListRows('caseType', read)
		expect(lib.shareFolderRows).toHaveBeenCalledTimes(1)
		expect(installListSharing(null)).toBe(false)
	})
})
