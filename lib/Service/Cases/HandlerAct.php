<?php

/**
 * Dossiq HandlerAct
 *
 * The case, the caller and the step an act the handler decides on is allowed at.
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
 * @spec openspec/specs/case-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCP\IUser;

/**
 * The case, the caller and the step an act the handler decides on is allowed at.
 *
 * @spec openspec/specs/case-access-control/spec.md
 */
final class HandlerAct {
	/**
	 * Constructor.
	 *
	 * @param string             $caseId    The case UUID.
	 * @param IUser              $user      The caller.
	 * @param string             $stepField The case field that says the act's step is reached.
	 * @param array<int, string> $stepIn    The values of that field the act is allowed at.
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly IUser $user,
		public readonly string $stepField,
		public readonly array $stepIn,
	) {
	}//end __construct()
}//end class
