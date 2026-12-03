/**
 * TEMPORARY diagnostic (lane TQC, 3 Dec 2026): `window.__cnNavDebug()` reports
 * what the navigation knows about a filtered menu count, so a missing badge can
 * be read on a production build where Vue devtools cannot see components.
 * Remove once the Werkvoorraad count is settled.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import { loadMyTeam, peekMyTeam } from '@conduction/nextcloud-vue'
import { fetchMyTeam } from './myTeamSource.js'

/**
 * Find a menu entry by id, top level or child.
 *
 * @param {Array|undefined} items The menu.
 * @param {string} id The entry id.
 * @return {object|null} The entry.
 */
function findEntry(items, id) {
	for (const item of items ?? []) {
		if (item?.id === id) {
			return item
		}
		const child = findEntry(item?.children, id)
		if (child) {
			return child
		}
	}
	return null
}

/**
 * Find the first component instance with this name under an instance.
 *
 * @param {object} instance A Vue 3 internal instance.
 * @param {string} name The component name.
 * @return {object|null} The instance.
 */
function findInstance(instance, name) {
	const seen = new Set()
	let visit = null
	const visitVnode = (vnode) => {
		if (!vnode || typeof vnode !== 'object' || seen.has(vnode)) {
			return null
		}
		seen.add(vnode)
		if (vnode.component) {
			const hit = visit(vnode.component)
			if (hit) {
				return hit
			}
		}
		if (vnode.suspense) {
			const hit = visitVnode(vnode.suspense.activeBranch)
			if (hit) {
				return hit
			}
		}
		for (const list of [vnode.children, vnode.dynamicChildren]) {
			if (Array.isArray(list)) {
				for (const child of list) {
					const hit = visitVnode(child)
					if (hit) {
						return hit
					}
				}
			}
		}
		return null
	}
	visit = (inst) => {
		if (!inst) {
			return null
		}
		if (inst.type?.name === name || inst.type?.__name === name) {
			return inst
		}
		return visitVnode(inst.subTree)
	}
	return visit(instance)
}

/**
 * Install `window.__cnNavDebug(id = 'Queue')`.
 *
 * @param {function(): (object|null)} getRoot Answers the mounted CnAppRoot component, or null.
 * @return {void}
 */
export function installNavCountDebug(getRoot) {
	window.__cnNavDebug = async (id = 'Queue') => {
		const out = { id, at: new Date().toISOString() }
		const root = getRoot()
		if (!root) {
			out.error = 'CnAppRoot not mounted'
			return out
		}
		out.rootCounts = JSON.stringify(root.cnMenuItemCounts)
		out.rootEntry = JSON.stringify(findEntry(root.manifest?.menu, id))
		out.menuManifestEntry = JSON.stringify(findEntry(root.menuManifest?.menu, id))
		out.teamPeek = JSON.stringify(peekMyTeam())
		const nav = findInstance(root.$, 'CnAppNav')
		if (nav) {
			const proxy = nav.proxy
			const navEntry = findEntry(proxy.effectiveManifest?.menu ?? proxy.manifest?.menu, id)
			out.navFound = true
			out.navEntry = JSON.stringify(navEntry)
			out.navCounts = JSON.stringify(proxy.cnMenuItemCounts)
			out.navSameMap = proxy.cnMenuItemCounts === root.cnMenuItemCounts
			out.navResolve = navEntry ? proxy.resolveCount(navEntry) : 'no entry'
			out.isBoard = proxy.isBoard
		} else {
			out.navFound = false
		}
		out.domBadge = document.querySelector(`[data-testid="cn-nav-count-${id}"]`)?.textContent?.trim() ?? null
		out.domEntry = Boolean(document.querySelector(`[data-testid="cn-nav-entry-${id}"]`))
		let started = Date.now()
		try {
			out.meTeam = JSON.stringify(await fetchMyTeam())
		} catch (error) {
			out.meTeam = `error ${error}`
		}
		out.meTeamMs = Date.now() - started
		started = Date.now()
		out.loadMyTeam = JSON.stringify(await Promise.race([
			loadMyTeam(),
			new Promise((resolve) => setTimeout(() => resolve('TIMEOUT 10s'), 10000)),
		]))
		out.loadMyTeamMs = Date.now() - started
		const entry = findEntry(root.manifest?.menu, id)
		if (entry && typeof root._fetchMenuItemCount === 'function') {
			await root._fetchMenuItemCount(entry)
			out.afterRefetchCounts = JSON.stringify(root.cnMenuItemCounts)
			await new Promise((resolve) => setTimeout(resolve, 100))
			out.afterRefetchDomBadge = document.querySelector(`[data-testid="cn-nav-count-${id}"]`)?.textContent?.trim() ?? null
		} else {
			out.refetch = entry ? 'no _fetchMenuItemCount' : 'no entry with that id in root.manifest.menu'
		}
		// eslint-disable-next-line no-console
		console.log('[cnNavDebug]', JSON.stringify(out, null, 2))
		return out
	}
}
