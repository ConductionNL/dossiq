/**
 * The current user's primary team, for the library's `@myTeam` filter token.
 *
 * The team queue (board DqTeamQueue) opens on `assignedGroup: '@myTeam'`.
 * Which of the user's groups is their team is dossiq's knowledge (the
 * organisation roles' `ncGroupId`), so dossiq answers it from GET
 * /api/me/team and hands the library that loader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Read the current user's teams: every team when they are in several (the team
 * queue, its tile and its badge count all of them), else the one team.
 *
 * @return {Promise<string|string[]|null>} The team's Nextcloud group id, the ids of several, or null for
 *   no team or a team the server could not read (503; the server logs why).
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
 */
export async function fetchMyTeam() {
	let data
	try {
		({ data } = await axios.get(generateUrl('/apps/dossiq/api/me/team')))
	} catch {
		return null
	}
	const ids = textsOf(data?.groupIds)
	return ids.length > 1 ? ids : textOrNull(data?.groupId)
}

/**
 * The non-empty strings of a list; nothing for a value that is no list.
 *
 * @param {unknown} list A list from the answer.
 * @return {Array<string>} The non-empty strings.
 */
function textsOf(list) {
	return Array.isArray(list) ? list.filter((text) => typeof text === 'string' && text !== '') : []
}

/**
 * A value when it is a non-empty string, otherwise null.
 *
 * @param {unknown} value A value from the answer.
 * @return {string|null} The string, or null.
 */
function textOrNull(value) {
	return typeof value === 'string' && value !== '' ? value : null
}

/**
 * Read the current user's team name, for `{myTeam}` in the team queue's line
 * ("· team Woo en informatie", DqTeamQueue); several teams are listed.
 *
 * @return {Promise<string|null>} The team's name (or names), or null for no team or an unreadable team.
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
 */
export async function fetchMyTeamName() {
	let data
	try {
		({ data } = await axios.get(generateUrl('/apps/dossiq/api/me/team')))
	} catch {
		return null
	}
	const names = textsOf(data?.names)
	return names.length > 1 ? names.join(', ') : textOrNull(data?.name)
}

/**
 * Hand the name loader to the library, when it offers the hook.
 *
 * @param {Function|undefined} register The library's `registerMyTeamNameSource`.
 * @return {boolean} Whether it was registered.
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
 */
export function installMyTeamNameSource(register) {
	if (typeof register !== 'function') {
		return false
	}
	register(fetchMyTeamName)
	return true
}

/**
 * Hand the loader to the library, when it offers the hook.
 *
 * @param {Function|undefined} register The library's `registerMyTeamSource`.
 * @return {boolean} Whether it was registered.
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-team-queue-opens-on-the-readers-team
 */
export function installMyTeamSource(register) {
	if (typeof register !== 'function') {
		return false
	}
	register(fetchMyTeam)
	return true
}
