<?php

/**
 * Dossiq IntakeDeclarationView
 *
 * What a case type declares for intake, read by the same readers the write enforces.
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
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\AssigneeNarrowingInterface;
use OCA\Dossiq\Kernel\Contracts\CaseClassificationInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ClassificationSchemesInterface;
use OCA\Dossiq\Kernel\Contracts\DuplicatePolicyInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeRequirementsInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCP\IUser;

/**
 * The intake declaration of one case type.
 *
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeDeclarationView {

	/**
	 * Constructor.
	 *
	 * @param CaseTypeResolverInterface      $caseTypeResolver The effective case type.
	 * @param IntakeRequirementsInterface    $requirements     What must be answered, and when.
	 * @param CaseClassificationInterface    $classification   The facets and the access rule.
	 * @param ClassificationSchemesInterface $schemes          The schemes this instance knows.
	 * @param AssigneeNarrowingInterface     $narrowing        Who may hold the case.
	 * @param DuplicatePolicyInterface       $duplicates       What this case type does about a case that already exists.
	 * @param RefusalOutcomeInterface        $refusal          Refusal as an outcome of routing.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly CaseTypeResolverInterface $caseTypeResolver,
		private readonly IntakeRequirementsInterface $requirements,
		private readonly CaseClassificationInterface $classification,
		private readonly ClassificationSchemesInterface $schemes,
		private readonly AssigneeNarrowingInterface $narrowing,
		private readonly DuplicatePolicyInterface $duplicates,
		private readonly RefusalOutcomeInterface $refusal,
	) {
	}//end __construct()

	/**
	 * The declaration of a case type for the caller, or null when the case type is unknown.
	 *
	 * @param string $caseTypeId The case type.
	 * @param IUser  $user       The caller, for the duplicate policy.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/semantic-case-intake/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function declarationOf(string $caseTypeId, IUser $user): ?array {
		$caseType = $this->caseTypeResolver->effectiveCaseType(caseTypeId: $caseTypeId);
		if ($caseType === []) {
			return null;
		}

		$classification = $this->classification->declarationFor(caseType: $caseType);

		return [
			'caseType' => $caseTypeId,
			'intakeRequirements' => $this->requirements->declarationFor(caseType: $caseType),
			'classification' => $classification,
			'classificationValues' => $this->schemes->valuesOf(scheme: $classification['scheme']),
			'schemeResolves' => $this->schemes->resolves(scheme: $classification['scheme']),
			'assigneeNarrowing' => $this->narrowing->declarationFor(caseType: $caseType),
			'narrowsNothing' => $this->narrowing->narrowsNothing(caseType: $caseType),
			'refusalDestination' => $this->refusal->destinationFor(caseType: $caseType),
			'canRefuse' => $this->refusal->canRefuse(caseType: $caseType),
			'duplicatePolicy' => $this->duplicates->declarationFor(caseType: $caseType, user: $user),
		];
	}//end declarationOf()
}//end class
