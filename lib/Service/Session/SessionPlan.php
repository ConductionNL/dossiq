<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Session;

/**
 * A session to plan: the case, the declared session, when it starts, who chairs it and the plan.
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
 */
final class SessionPlan {
	/**
	 * Constructor.
	 *
	 * @param string               $caseId        The case.
	 * @param string               $sessionKey    The `sessions[]` entry.
	 * @param string               $scheduledDate ISO-8601 start.
	 * @param string               $chairpersonId Who chairs the session.
	 * @param array<string, mixed> $plan          The `invitees` (each {role, name?, channel?}) and extra fields (location, videoCallUrl, ...).
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $sessionKey,
		public readonly string $scheduledDate,
		public readonly string $chairpersonId,
		public readonly array $plan,
	) {
	}//end __construct()
}//end class
