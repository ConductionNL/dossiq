<?php

/**
 * Dossiq IncidentReport
 *
 * What one incident report says: when it happened, what happened, who reported it and who works it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-case-holds-several-dated-incidents-req-cm-53
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

/**
 * What one incident report says, apart from the case it is on.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-case-holds-several-dated-incidents-req-cm-53
 */
final class IncidentReport {
	/**
	 * Constructor.
	 *
	 * @param string $eventDate   When it happened, in ISO 8601.
	 * @param string $description What happened.
	 * @param string $reporter    Who reported it.
	 * @param string $assignee    Who will work it, or an empty string.
	 */
	public function __construct(
		public readonly string $eventDate,
		public readonly string $description,
		public readonly string $reporter = '',
		public readonly string $assignee = '',
	) {
	}//end __construct()
}//end class
