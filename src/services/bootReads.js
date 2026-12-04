/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The GETs every dossiq page's shell sends at boot (manifest, settings, the
 * reader's teams, the saved-view menu preference), answered by the server
 * while it rendered the page (`PageBootReads`, initial state `boot_reads`).
 * The first matching GET is served from the page instead of the network;
 * any later one (a reload after a write, a refresh) goes out as before.
 *
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */

import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'

/** The app's URL segment; a carried path is relative to it. */
const APP_SEGMENT = '/apps/dossiq'

/**
 * The carried path of a request URL: the part after `/apps/dossiq`, or
 * null for another app's URL or one with a query (none is carried).
 *
 * @param {string} url The request URL, absolute or relative, with or without `/index.php`.
 * @param {object} [params] Axios params; a request with any is not carried.
 * @return {string|null} The path, e.g. `/api/manifest`.
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */
export function bootReadPath(url, params) {
	if (params && Object.keys(params).length > 0) {
		return null
	}
	const raw = String(url || '')
	const at = raw.indexOf(APP_SEGMENT + '/')
	if (at === -1 || raw.includes('?')) {
		return null
	}
	return raw.slice(at + APP_SEGMENT.length)
}

/**
 * The carried reads as a map of path to answer.
 *
 * @param {(app: string, key: string, fallback: unknown) => unknown} [read] loadState, or a stand-in.
 * @return {Map<string, unknown>} The reads; empty when the page carries none.
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */
export function readBootReads(read = loadState) {
	let list
	try {
		list = read('dossiq', 'boot_reads', [])
	} catch {
		return new Map()
	}
	if (!Array.isArray(list)) {
		return new Map()
	}
	return new Map(list
		.filter((entry) => typeof entry?.path === 'string' && Object.hasOwn(entry, 'data'))
		.map((entry) => [entry.path, entry.data]))
}

/**
 * Serve a GET from the carried reads, once: the request config gets an
 * adapter that answers with the carried data instead of the network.
 *
 * @param {object} config The axios request config.
 * @param {Map<string, unknown>} reads The carried reads; a served one is removed.
 * @return {object} The config.
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */
export function answerBootRead(config, reads) {
	if (String(config?.method || 'get').toLowerCase() !== 'get') {
		return config
	}
	const path = bootReadPath(config.url, config.params)
	if (path === null || !reads.has(path)) {
		return config
	}
	const data = reads.get(path)
	reads.delete(path)
	// A task later, not a microtask: the answers land after the boot task, so they
	// do not hold the first paint (they answered within the boot task otherwise).
	config.adapter = () => new Promise((resolve) => {
		setTimeout(() => resolve({ data, status: 200, statusText: 'OK', headers: {}, config, request: null }), 0)
	})
	return config
}

/**
 * Install the carried reads on the axios client: the first GET of each
 * carried path is answered from the page. The interceptor removes itself
 * once every carried read has been served.
 *
 * @param {object} [options] Stand-ins for tests.
 * @param {object} [options.client] The axios client.
 * @param {(app: string, key: string, fallback: unknown) => unknown} [options.read] loadState.
 * @return {boolean} Whether anything was carried.
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */
export function installBootReads({ client = axios, read = loadState } = {}) {
	const reads = readBootReads(read)
	if (reads.size === 0) {
		return false
	}
	const id = client.interceptors.request.use((config) => {
		const answered = answerBootRead(config, reads)
		if (reads.size === 0) {
			client.interceptors.request.eject(id)
		}
		return answered
	})
	return true
}
