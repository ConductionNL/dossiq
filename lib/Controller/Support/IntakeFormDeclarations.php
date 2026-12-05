<?php

/**
 * Dossiq IntakeFormDeclarations
 *
 * What a case type asks for before a case of it can exist: the answers and the classification.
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

use OCA\Dossiq\Kernel\Contracts\CaseClassificationInterface;
use OCA\Dossiq\Kernel\Contracts\ClassificationSchemesInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeRequirementsInterface;

/**
 * The form half of a case type's intake declaration.
 *
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeFormDeclarations {

	/**
	 * Constructor.
	 *
	 * @param IntakeRequirementsInterface    $requirements   What must be answered, and when.
	 * @param CaseClassificationInterface    $classification The facets and the access rule.
	 * @param ClassificationSchemesInterface $schemes        The schemes this instance knows.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IntakeRequirementsInterface $requirements,
		private readonly CaseClassificationInterface $classification,
		private readonly ClassificationSchemesInterface $schemes,
	) {
	}//end __construct()

	/**
	 * What the form must ask, and the classification values it offers.
	 *
	 * @param array<string, mixed> $caseType The effective case type.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/semantic-case-intake/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function formFor(array $caseType): array {
		$classification = $this->classification->declarationFor(caseType: $caseType);

		return [
			'intakeRequirements' => $this->requirements->declarationFor(caseType: $caseType),
			'classification' => $classification,
			'classificationValues' => $this->schemes->valuesOf(scheme: $classification['scheme']),
			'schemeResolves' => $this->schemes->resolves(scheme: $classification['scheme']),
		];
	}//end formFor()
}//end class
