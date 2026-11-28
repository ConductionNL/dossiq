<?php

/**
 * Unit tests for IntakeDeclarationView.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\IntakeDeclarationView;
use OCA\Dossiq\Kernel\Contracts\AssigneeNarrowingInterface;
use OCA\Dossiq\Kernel\Contracts\CaseClassificationInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ClassificationSchemesInterface;
use OCA\Dossiq\Kernel\Contracts\DuplicatePolicyInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeRequirementsInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Tests the intake declaration of a case type.
 */
final class IntakeDeclarationViewTest extends TestCase {

	/**
	 * A case type the resolver does not know has no declaration, and nothing else is asked.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseTypeHasNoDeclaration(): void {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->willReturn([]);
		$classification = $this->createMock(originalClassName: CaseClassificationInterface::class);
		$classification->expects($this->never())->method('declarationFor');

		$view = new IntakeDeclarationView(
			caseTypeResolver: $resolver,
			requirements: $this->createMock(originalClassName: IntakeRequirementsInterface::class),
			classification: $classification,
			schemes: $this->createMock(originalClassName: ClassificationSchemesInterface::class),
			narrowing: $this->createMock(originalClassName: AssigneeNarrowingInterface::class),
			duplicates: $this->createMock(originalClassName: DuplicatePolicyInterface::class),
			refusal: $this->createMock(originalClassName: RefusalOutcomeInterface::class),
		);

		self::assertNull(actual: $view->declarationOf(caseTypeId: 'unknown', user: $this->createMock(originalClassName: IUser::class)));
	}//end testAnUnknownCaseTypeHasNoDeclaration()
}//end class
