<?php

/**
 * Who asks the KCC services: the agent and whether they see every agent's records
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Kcc
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Kcc;

/**
 * The caller of a KCC read or write: an agent, who sees their own records, or a
 * team lead or administrator, who sees every agent's.
 *
 * It replaces the `string $agentId, bool $isPrivileged = false` pair the contact
 * moment and callback services took, so the scoping rule is said once: an agent
 * holds a record whose owner field names them; a caller who sees every agent
 * holds them all.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class KccCaller {

	/**
	 * Constructor.
	 *
	 * @param string $agentId        The signed-in agent's user id.
	 * @param bool   $seesEveryAgent Whether the caller sees every agent's records (team lead, administrator).
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $agentId,
		private readonly bool $seesEveryAgent,
	) {
	}//end __construct()

	/**
	 * Whether the caller sees every agent's records.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function seesEveryAgent(): bool {
		return $this->seesEveryAgent;
	}//end seesEveryAgent()

	/**
	 * Whether the caller holds a record owned by this agent.
	 *
	 * @param string $ownerRef The user id the record's owner field holds.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function holds(string $ownerRef): bool {
		return $this->seesEveryAgent === true || $ownerRef === $this->agentId;
	}//end holds()

	/**
	 * A list query narrowed to the caller's own records, unless they see every agent's.
	 *
	 * @param array<string, mixed> $query      The query filters.
	 * @param string               $ownerField The field that names a record's agent.
	 *
	 * @return array<string, mixed> The filters to search with.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function scoped(array $query, string $ownerField): array {
		if ($this->seesEveryAgent === false) {
			$query[$ownerField] = $this->agentId;
		}

		return $query;
	}//end scoped()
}//end class
