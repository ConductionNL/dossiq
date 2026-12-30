<?php

/**
 * Tests for AdviceObligations.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\AdviceObligations;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationStatusRules;
use OCA\Dossiq\Service\Obligations\ObligationService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The obligation of a mandatory advice request, and taking a refused one back.
 */
#[CoversClass(\OCA\Dossiq\Service\Consultation\AdviceObligations::class)]
#[CoversClass(\OCA\Dossiq\Service\Consultation\ConsultationRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceObligationSettlement::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationStatusRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph::class)]
class AdviceObligationsTest extends TestCase {

	/**
	 * The repository double.
	 *
	 * @var ConsultationRepository&MockObject
	 */
	private ConsultationRepository $repository;

	/**
	 * The obligations double.
	 *
	 * @var ObligationService&MockObject
	 */
	private ObligationService $obligations;

	/**
	 * The unit under test, over the doubles.
	 *
	 * @return AdviceObligations
	 */
	private function subject(): AdviceObligations {
		$records = new ConsultationRecords(
			repository: $this->repository,
			dependencyGraph: new ConsultationDependencyGraph(repository: $this->repository),
			obligations: $this->obligations,
		);

		return $records->adviceObligations(rules: new ConsultationStatusRules());
	}//end subject()

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repository  = $this->createMock(ConsultationRepository::class);
		$this->obligations = $this->createMock(ObligationService::class);
	}//end setUp()

	/**
	 * A mandatory request places its obligation with the blocks the case type declares.
	 *
	 * @return void
	 */
	public function testAMandatoryRequestPlacesItsObligationWithDeclaredBlocks(): void {
		$this->repository->method('declaredObligationBlocks')->willReturn(['status-decide']);
		$this->obligations->expects($this->once())->method('place')
			->with($this->callback(static fn (array $o): bool => $o['source'] === 'con-1' && $o['case'] === 'case-1' && $o['blocks'] === ['status-decide']));

		$this->subject()->place(consultationId: 'con-1', data: ['mandatory' => true, 'parentCase' => 'case-1']);
	}//end testAMandatoryRequestPlacesItsObligationWithDeclaredBlocks()

	/**
	 * An optional request places nothing, and no declared blocks leaves the key out.
	 *
	 * @return void
	 */
	public function testAnOptionalRequestPlacesNothingAndNoBlocksLeavesTheKeyOut(): void {
		$this->repository->method('declaredObligationBlocks')->willReturn([]);
		$this->obligations->expects($this->once())->method('place')
			->with($this->callback(static fn (array $o): bool => array_key_exists('blocks', $o) === false));

		$this->subject()->place(consultationId: 'con-2', data: ['mandatory' => false, 'parentCase' => 'case-1']);
		$this->subject()->place(consultationId: 'con-3', data: ['mandatory' => true, 'parentCase' => 'case-1']);
	}//end testAnOptionalRequestPlacesNothingAndNoBlocksLeavesTheKeyOut()

	/**
	 * A refused request that is deleted again places no obligation; one that stays places it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testARefusedRequestIsTakenBackOrTheCaseIsHeld(): void {
		$this->repository->method('withdrawRefused')->willReturnMap([['gone', true], ['kept', false]]);
		$this->repository->method('declaredObligationBlocks')->willReturn([]);
		$this->obligations->expects($this->once())->method('place')
			->with($this->callback(static fn (array $o): bool => $o['source'] === 'kept'));

		$this->subject()->withdrawOrHold(consultationId: 'gone', data: ['mandatory' => true, 'parentCase' => 'case-1']);
		$this->subject()->withdrawOrHold(consultationId: 'kept', data: ['mandatory' => true, 'parentCase' => 'case-1']);
	}//end testARefusedRequestIsTakenBackOrTheCaseIsHeld()
}//end class
