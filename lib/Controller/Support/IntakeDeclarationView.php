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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCP\IUser;

/**
 * The intake declaration of one case type.
 *
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeDeclarationView {

	/**
	 * Constructor.
	 *
	 * @param CaseTypeResolverInterface $caseTypeResolver The effective case type.
	 * @param IntakeFormDeclarations    $form             What the form must ask.
	 * @param IntakeRoutingDeclarations $routing          Where the case may go.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly CaseTypeResolverInterface $caseTypeResolver,
		private readonly IntakeFormDeclarations $form,
		private readonly IntakeRoutingDeclarations $routing,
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function declarationOf(string $caseTypeId, IUser $user): ?array {
		$caseType = $this->caseTypeResolver->effectiveCaseType(caseTypeId: $caseTypeId);
		if ($caseType === []) {
			return null;
		}

		return ['caseType' => $caseTypeId] + $this->form->formFor(caseType: $caseType) + $this->routing->routingFor(caseType: $caseType, user: $user);
	}//end declarationOf()
}//end class
