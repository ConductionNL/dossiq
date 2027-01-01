// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Where a case lives outside: the "Open in Jira" / "Open in GitHub" rows of
// the case page's Linked card, read from integriq's synchronization contracts.
//
// The case holds no external id. integriq's contracts do, and
// `GET /apps/integriq/api/contracts/links/{uuid}` lists, per contract that
// links the case, the outside record's key (`originKey`) and address
// (`originUrl`) with the source it lives in. This leaf reads that list and
// reports one row per contract with an address to the Linked card
// (nextcloud-vue CnLinkedWidget), which draws the rows. It renders nothing
// itself, and it reports no noun, so a case without a contract adds no
// "nothing linked" line to the card.
//
// It is registered only when integriq is installed: without integriq there is
// no leaf, so the card leaves it out and nothing is requested.
//
// @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside

import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/** The leaf id the case page's Linked card names. */
export const CONTRACT_LINKS_LEAF = 'dossiq-contract-links'

/**
 * The name of the system a link points into: its source, else its
 * synchronization, else the address's host.
 *
 * @param {object} link One entry of the contract links read.
 * @return {string} The name, or '' when none can be read.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 */
export function linkSystemName(link) {
	const named = [link?.source?.name, link?.synchronization?.name].find(
		(name) => typeof name === 'string' && name.trim() !== '',
	)
	if (named !== undefined) {
		return named.trim()
	}
	try {
		return new URL(link.originUrl).host
	} catch {
		return ''
	}
}

/**
 * The Linked card rows for a case's contract links: one per link with an
 * http(s) address, labelled "Open in <system> (<key>)".
 *
 * @param {Array<object>} links The `results` of the contract links read.
 * @return {Array<{label: string, href: string, icon: string}>} The rows.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 */
export function contractLinkRows(links) {
	if (Array.isArray(links) === false) {
		return []
	}
	return links.map((link) => contractLinkRow(link)).filter((row) => row !== null)
}

/**
 * The Linked card row for one contract link, labelled "Open in <system> (<key>)".
 *
 * @param {object} link One entry of the contract links read.
 * @return {{label: string, href: string, icon: string}|null} The row, or null without an http(s) address.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 */
function contractLinkRow(link) {
	const href = typeof link?.originUrl === 'string' ? link.originUrl.trim() : ''
	if (/^https?:\/\//i.test(href) === false) {
		return null
	}
	const system = linkSystemName({ ...link, originUrl: href })
	const key = [link.originKey, link.externalId].find(
		(value) => typeof value === 'string' && value.trim() !== '',
	)
	const label =
		key === undefined
			? t('dossiq', 'Open in {system}', { system })
			: t('dossiq', 'Open in {system} ({key})', { system, key: key.trim() })
	return { label, href, icon: 'OpenInNew' }
}

/**
 * Read a case's contract links from integriq.
 *
 * @param {string} objectId The case uuid.
 * @return {Promise<Array<object>>} The links; empty for a case no contract links.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 */
export async function readContractLinks(objectId) {
	const url = generateUrl('/apps/integriq/api/contracts/links/{uuid}', {
		uuid: objectId,
	})
	const { data } = await axios.get(url)
	return Array.isArray(data?.results) ? data.results : []
}

/**
 * The Linked card rows of a case, empty when the read fails.
 *
 * @param {string} objectId The case uuid.
 * @return {Promise<Array<{label: string, href: string, icon: string}>>} The rows.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-without-a-contract-shows-no-link
 */
async function contractRowsOf(objectId) {
	try {
		return contractLinkRows(await readContractLinks(objectId))
	} catch {
		return []
	}
}

/**
 * The mounts still waiting for their read, by host element. An unmount
 * before the read settles drops the element, so the late answer is not
 * reported.
 *
 * @type {Map<Element, object>}
 */
const pending = new Map()

/**
 * Mount hand-off: read the case's links and report them to the host.
 * A failed read reports an empty summary, so the card does not wait on it.
 *
 * @param {Element} el    The host-owned element (left empty).
 * @param {object}  props The host context: `objectId` and `onSummary`.
 * @return {Promise<void>}
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-without-a-contract-shows-no-link
 */
export async function mountContractLinks(el, props) {
	const objectId = String(props?.objectId || '')
	const report = props?.onSummary
	if (objectId === '' || typeof report !== 'function') {
		return
	}
	const token = {}
	pending.set(el, token)
	const rows = await contractRowsOf(objectId)
	if (pending.get(el) !== token) {
		return
	}
	pending.delete(el)
	report({ count: rows.length, noun: '', rows })
}

/**
 * Teardown hand-off.
 *
 * @param {Element} el The element given to `mountContractLinks`.
 * @return {void}
 */
export function unmountContractLinks(el) {
	pending.delete(el)
}

/**
 * The leaf descriptor: a mount-mode leaf without a card of its own. Written as
 * one literal beside the function that registers it, so
 * `scripts/check-integration-parity.sh` reads its id, render mode, mount and
 * unmount straight off the call (hydra gate 24). The server half is
 * `RegisterContractLinksLeafListener`.
 *
 * @type {object}
 */
const contractLinksDescriptor = {
	id: 'dossiq-contract-links',
	label: t('dossiq', 'Outside links'),
	icon: 'OpenInNew',
	group: 'external',
	requiredApp: 'integriq',
	renderMode: 'mount',
	chrome: 'card',
	mount: mountContractLinks,
	unmount: unmountContractLinks,
}

/**
 * The leaf descriptor, for a caller that registers it itself.
 *
 * @return {object} The descriptor for `registerIntegration`.
 */
export function contractLinksLeaf() {
	return contractLinksDescriptor
}

/**
 * Register the leaf when integriq is installed. `OC.appswebroots` is keyed by
 * installed app id, the question `IAppManager::isInstalled()` answers on the
 * server.
 *
 * The parameter is named like the function it receives, so the parity check
 * reads the call below as a registration.
 *
 * @param {function(object): void} registerIntegration `registerIntegration`.
 * @param {object}                 [roots]             The app web roots; defaults to `OC.appswebroots`.
 * @return {boolean} Whether the leaf was registered.
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-without-a-contract-shows-no-link
 */
export function registerContractLinksLeaf(
	registerIntegration,
	roots = globalThis.OC?.appswebroots ?? {},
) {
	if (Object.hasOwn(roots || {}, 'integriq') === false) {
		return false
	}
	registerIntegration(contractLinksDescriptor)
	return true
}
