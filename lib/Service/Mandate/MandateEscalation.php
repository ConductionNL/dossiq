<?php

/**
 * One decision to escalate: the case, the kind of decision, why, and the amount if any.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

/**
 * One decision to escalate: the case, the kind of decision, why, and the amount if any.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class MandateEscalation {
	/**
	 * Constructor.
	 *
	 * @param string   $caseId       The case
	 * @param string   $decisionType The kind of decision
	 * @param string   $reason       Why, shown on the task
	 * @param int|null $amountCents  The amount in euro cents, or null
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $decisionType,
		public readonly string $reason,
		public readonly ?int $amountCents = null,
	) {
	}//end __construct()
}//end class
