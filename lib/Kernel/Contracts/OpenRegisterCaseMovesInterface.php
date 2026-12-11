<?php

/**
 * Contract of OpenRegisterCaseMoves
 *
 * The public surface of OpenRegisterCaseMoves that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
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

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * Contract of OpenRegisterCaseMoves: a case's status moves through OpenRegister's lifecycle.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
 */
interface OpenRegisterCaseMovesInterface {

	/**
	 * Move a case along one edge, as a user.
	 *
	 * @param string               $caseId The case uuid.
	 * @param string               $edgeId The edge (transition) id.
	 * @param array<string, mixed> $inputs The edge's declared inputs (resultType, moveComment).
	 * @param string|null          $userId The user the move is made as; null for the session user.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws \RuntimeException When OpenRegister cannot move cases, or refuses the move.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	public function move(string $caseId, string $edgeId, array $inputs = [], ?string $userId = null): array;

	/**
	 * Move a case along one edge as the system, after dossiq checked the caller itself.
	 *
	 * @param string               $caseId The case uuid.
	 * @param string               $edgeId The edge (transition) id.
	 * @param array<string, mixed> $inputs The edge's declared inputs.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws \RuntimeException When OpenRegister cannot move cases, or refuses the move.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	public function moveAsSystem(string $caseId, string $edgeId, array $inputs = []): array;

	/**
	 * Move a case to a known status off its edges, audited as dossiq's (D-6).
	 *
	 * @param string $caseId   The case uuid.
	 * @param string $toStatus The status to move to.
	 * @param string $reason   Why, recorded on the audit row.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws \RuntimeException When OpenRegister cannot move cases, or refuses the move.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	public function moveOffTheEdges(string $caseId, string $toStatus, string $reason): array;

	/**
	 * The moves OpenRegister offers on a case, or null when it cannot be asked.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int|string, mixed>|null OpenRegister's answer, verbatim.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
	 */
	public function offeredMoves(string $caseId): ?array;
}//end interface
