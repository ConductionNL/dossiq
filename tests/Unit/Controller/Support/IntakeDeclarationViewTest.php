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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\IntakeDeclarationView;
use OCA\Dossiq\Controller\Support\IntakeFormDeclarations;
use OCA\Dossiq\Controller\Support\IntakeRoutingDeclarations;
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
 * Tests the intake declaration of a case type, the form half and the routing half.
 */
final class IntakeDeclarationViewTest extends TestCase {

	/**
	 * The view over a resolver that answers the given case type.
	 *
	 * @param array<string, mixed>        $caseType       What the resolver answers.
	 * @param CaseClassificationInterface $classification The classification reader.
	 *
	 * @return IntakeDeclarationView
	 */
	private function view(array $caseType, CaseClassificationInterface $classification): IntakeDeclarationView {
		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		$resolver->method('effectiveCaseType')->willReturn($caseType);

		return new IntakeDeclarationView(
			caseTypeResolver: $resolver,
			form: new IntakeFormDeclarations(
				requirements: $this->createMock(originalClassName: IntakeRequirementsInterface::class),
				classification: $classification,
				schemes: $this->createMock(originalClassName: ClassificationSchemesInterface::class),
			),
			routing: new IntakeRoutingDeclarations(
				narrowing: $this->createMock(originalClassName: AssigneeNarrowingInterface::class),
				duplicates: $this->createMock(originalClassName: DuplicatePolicyInterface::class),
				refusal: $this->createMock(originalClassName: RefusalOutcomeInterface::class),
			),
		);
	}//end view()

	/**
	 * A case type the resolver does not know has no declaration, and nothing else is asked.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseTypeHasNoDeclaration(): void {
		$classification = $this->createMock(originalClassName: CaseClassificationInterface::class);
		$classification->expects($this->never())->method('declarationFor');

		self::assertNull(
			actual: $this->view(caseType: [], classification: $classification)
				->declarationOf(caseTypeId: 'unknown', user: $this->createMock(originalClassName: IUser::class))
		);
	}//end testAnUnknownCaseTypeHasNoDeclaration()

	/**
	 * A known case type answers the case type, then the form half, then the routing half, in that order.
	 *
	 * @return void
	 */
	public function testTheDeclarationKeepsItsKeysInOrder(): void {
		$classification = $this->createMock(originalClassName: CaseClassificationInterface::class);
		$classification->method('declarationFor')->willReturn(['scheme' => '']);

		$declaration = $this->view(caseType: ['id' => 'ct-1'], classification: $classification)
			->declarationOf(caseTypeId: 'ct-1', user: $this->createMock(originalClassName: IUser::class));

		self::assertSame(
			expected: [
				'caseType',
				'intakeRequirements',
				'classification',
				'classificationValues',
				'schemeResolves',
				'assigneeNarrowing',
				'narrowsNothing',
				'refusalDestination',
				'canRefuse',
				'duplicatePolicy',
			],
			actual: array_keys($declaration ?? [])
		);
	}//end testTheDeclarationKeepsItsKeysInOrder()
}//end class
