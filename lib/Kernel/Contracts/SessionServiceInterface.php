<?php

/**
 * Contract of SessionService
 *
 * The public surface of SessionService that other components call, so they depend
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

use OCA\Dossiq\Service\Session\SessionPlan;
use OCA\Dossiq\Service\Session\SessionWaiver;

/**
 * Contract of SessionService.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface SessionServiceInterface {

	/**
	 * The sessions a case's case type declares, and the sessions it holds.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{definitions: array<int, array<string, mixed>>, sessions: array<int, array<string, mixed>>} The sessions.
	 *
	 * @throws \RuntimeException When the case or its case type cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-case-type-declares-the-sessions-a-case-holds-req-css-1
	 */
	public function sessionsFor(string $caseId): array;

	/**
	 * Plan a session the case type declares.
	 *
	 * @param SessionPlan $plan The case, the `sessions[]` entry, the ISO-8601 start, who chairs it, and the `invitees`
	 *                          (each {role, name?, channel?}) and extra fields (location, videoCallUrl, ...).
	 *
	 * @return array<string, mixed> The stored session.
	 *
	 * @throws \InvalidArgumentException When the session is not declared or the plan breaks its rules.
	 * @throws \RuntimeException When the register cannot be reached or refuses the write.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
	 */
	public function schedule(SessionPlan $plan): array;

	/**
	 * Record the minutes of a stored session, which closes it as held.
	 *
	 * @param string               $sessionId The session.
	 * @param array<string, mixed> $payload   {minutesSummary?, minutesDocument?, audioRecording?, recordingConsent?}.
	 *
	 * @return array<string, mixed> The updated session.
	 *
	 * @throws \InvalidArgumentException When the minutes the session needs are missing.
	 * @throws \RuntimeException When the session cannot be read or written.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
	 */
	public function addMinutes(string $sessionId, array $payload): array;
	/**
	 * Record that a party waived a session the case type lets them waive.
	 *
	 * @param SessionWaiver $waiver The case, the `sessions[]` entry, who records the waiver, why, and any extra fields.
	 *
	 * @return array<string, mixed> The stored session.
	 *
	 * @throws \InvalidArgumentException When the session cannot be waived or the reason is empty.
	 * @throws \RuntimeException When the register cannot be reached or refuses the write.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
	 */
	public function waive(SessionWaiver $waiver): array;

	/**
	 * Add attendance entries to a stored session; after its grace window each entry needs a correction reason.
	 *
	 * @param string                           $sessionId The session.
	 * @param array<int, array<string, mixed>> $entries   Each {invitee, present, arrivalTime?, correctionReason?}.
	 *
	 * @return array<string, mixed> The updated session.
	 *
	 * @throws \InvalidArgumentException When there are no entries or a late one has no reason.
	 * @throws \RuntimeException When the session cannot be read or written.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	public function recordAttendance(string $sessionId, array $entries): array;
}//end interface
