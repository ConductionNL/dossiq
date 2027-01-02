<?php

/**
 * Contract of EngineTaskInbox
 *
 * The public surface of EngineTaskInbox that other components call, so they depend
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
 * Contract of EngineTaskInbox.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface EngineTaskInboxInterface {

	/**
	 * The open tasks one person is assigned.
	 *
	 * @param string  $actor The person whose work this is.
	 * @param integer $limit How many rows at most.
	 *
	 * @return array<int, array<string, mixed>> The tasks.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function openForAssignee(string $actor, int $limit = 200): array;

	/**
	 * How many open tasks exist for the acting identity, across every case.
	 *
	 * @param string      $actor     The acting identity.
	 * @param string|null $dueBefore Only tasks due strictly before this instant.
	 *
	 * @return integer How many, or 0 when the read could not be made.
	 *
	 * @spec openspec/specs/dossiq-app-scaffold/spec.md
	 */
	public function countOpenEverywhere(string $actor, ?string $dueBefore = null): int;

	/**
	 * The tasks on one case, whoever they are assigned to.
	 *
	 * @param string  $caseId The case (object) uuid.
	 * @param string  $actor  The acting identity.
	 * @param integer $limit  How many rows at most.
	 *
	 * @return array<int, array<string, mixed>> The tasks.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md#requirement-three-surfaces-one-rule
	 */
	public function forCase(string $caseId, string $actor, int $limit = 200): array;

	/**
	 * How many open tasks one person holds, optionally inside a due window.
	 *
	 * @param string      $actor     The person whose work this is.
	 * @param string|null $dueAfter  Only tasks due at or after this instant.
	 * @param string|null $dueBefore Only tasks due strictly before this instant.
	 *
	 * @return integer How many, or 0 when the read could not be made.
	 *
	 * @spec openspec/specs/dashboard/spec.md#REQ-DASH-001
	 */
	public function countOpenForAssignee(
		string $actor,
		?string $dueAfter = null,
		?string $dueBefore = null,
	): int;

	/**
	 * Why the last read on this instance answered nothing.
	 *
	 * @return string The engine's message, or '' when the read succeeded.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function lastError(): string;
}//end interface
