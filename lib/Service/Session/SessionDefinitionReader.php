<?php

/**
 * Dossiq session reader.
 *
 * Reads every session a case type declares in its `sessions[]`, each through
 * {@see SessionDefinition}, and refuses a session key declared twice.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Session
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Session;

use InvalidArgumentException;

/**
 * Reads the sessions of a case type.
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-case-type-declares-the-sessions-a-case-holds-req-css-1
 */
final class SessionDefinitionReader {

	/**
	 * Every session a case type declares, keyed by session key.
	 *
	 * @param array<string, mixed> $caseType The case type object.
	 *
	 * @return array<string, SessionDefinition> The sessions.
	 *
	 * @throws InvalidArgumentException When an entry is malformed, or two share a key.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-case-type-declares-the-sessions-a-case-holds-req-css-1
	 */
	public function allOf(array $caseType): array {
		$entries = ($caseType['sessions'] ?? []);
		if (is_array($entries) === false) {
			return [];
		}

		$sessions = [];
		foreach ($entries as $entry) {
			$definition = new SessionDefinition(config: $entry);
			if (isset($sessions[$definition->key]) === true) {
				throw new InvalidArgumentException("Session '{$definition->key}' is declared twice.");
			}

			$sessions[$definition->key] = $definition;
		}

		return $sessions;
	}//end allOf()

	/**
	 * The public shape of each declared session, in order.
	 *
	 * @param array<string, SessionDefinition> $definitions The declared sessions by key.
	 *
	 * @return array<int, array<string, mixed>> One entry per declared session.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-case-type-declares-the-sessions-a-case-holds-req-css-1
	 */
	public function describe(array $definitions): array {
		return array_values(array_map(static fn (SessionDefinition $def): array => $def->toArray(), $definitions));
	}//end describe()

	/**
	 * The definition of a declared session.
	 *
	 * @param array<string, SessionDefinition> $definitions The declared sessions.
	 * @param string                           $sessionKey  The key asked for.
	 *
	 * @return SessionDefinition The definition.
	 *
	 * @throws InvalidArgumentException When the case type declares no such session.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-case-type-declares-the-sessions-a-case-holds-req-css-1
	 */
	public function declared(array $definitions, string $sessionKey): SessionDefinition {
		if (isset($definitions[$sessionKey]) === false) {
			throw new InvalidArgumentException("This case type declares no session '$sessionKey'.");
		}

		return $definitions[$sessionKey];
	}//end declared()
}//end class
