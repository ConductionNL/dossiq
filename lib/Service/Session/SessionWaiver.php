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
 * A session a party waives: the case, the declared session, who records it, why and any extra fields.
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
 */
final class SessionWaiver {
	/**
	 * Constructor.
	 *
	 * @param string               $caseId        The case.
	 * @param string               $sessionKey    The `sessions[]` entry.
	 * @param string               $chairpersonId Who records the waiver for the session.
	 * @param string               $reason        Why it was waived.
	 * @param array<string, mixed> $payload       Extra fields (invitees, ...).
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $sessionKey,
		public readonly string $chairpersonId,
		public readonly string $reason,
		public readonly array $payload = [],
	) {
	}//end __construct()
}//end class
