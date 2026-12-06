<?php

/**
 * Dossiq IntakeRoutingDeclarations
 *
 * Where a case of a case type may go: who may hold it, where a refusal sends it, and what a duplicate does.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\AssigneeNarrowingInterface;
use OCA\Dossiq\Kernel\Contracts\DuplicatePolicyInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCP\IUser;

/**
 * The routing half of a case type's intake declaration.
 *
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeRoutingDeclarations {

	/**
	 * Constructor.
	 *
	 * @param AssigneeNarrowingInterface $narrowing  Who may hold the case.
	 * @param DuplicatePolicyInterface   $duplicates What this case type does about a case that already exists.
	 * @param RefusalOutcomeInterface    $refusal    Refusal as an outcome of routing.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly AssigneeNarrowingInterface $narrowing,
		private readonly DuplicatePolicyInterface $duplicates,
		private readonly RefusalOutcomeInterface $refusal,
	) {
	}//end __construct()

	/**
	 * The narrowing, the refusal destination and the duplicate policy for the caller.
	 *
	 * @param array<string, mixed> $caseType The effective case type.
	 * @param IUser                $user     The caller, for the duplicate policy.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/semantic-case-intake/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function routingFor(array $caseType, IUser $user): array {
		return [
			'assigneeNarrowing' => $this->narrowing->declarationFor(caseType: $caseType),
			'narrowsNothing' => $this->narrowing->narrowsNothing(caseType: $caseType),
			'refusalDestination' => $this->refusal->destinationFor(caseType: $caseType),
			'canRefuse' => $this->refusal->canRefuse(caseType: $caseType),
			'duplicatePolicy' => $this->duplicates->declarationFor(caseType: $caseType, user: $user),
		];
	}//end routingFor()
}//end class
