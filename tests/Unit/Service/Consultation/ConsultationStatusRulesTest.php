<?php

/**
 * Unit tests for ConsultationStatusRules.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\ConsultationStatusRules;
use OCA\Dossiq\Service\Obligations\ObligationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The status graph, the advice types, the blocking rule and the mirroring obligation.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Consultation\ConsultationStatusRules::class)]
class ConsultationStatusRulesTest extends TestCase {

	/**
	 * Every move the graph declares passes; a move it does not declare is refused.
	 *
	 * @return void
	 */
	public function testTheGraphAllowsOnlyItsDeclaredMoves(): void {
		$rules = new ConsultationStatusRules();

		$rules->assertMove(current: 'open', newStatus: 'received');
		$rules->assertMove(current: 'received', newStatus: 'in_handling');
		$rules->assertMove(current: 'in_handling', newStatus: 'advice_given');
		$rules->assertMove(current: 'advice_given', newStatus: 'closed');
		$rules->assertMove(current: 'in_handling', newStatus: 'withdrawn');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Invalid status transition: withdrawn -> open');

		$rules->assertMove(current: 'withdrawn', newStatus: 'open');
	}//end testTheGraphAllowsOnlyItsDeclaredMoves()

	/**
	 * An absent or unknown stored status does not constrain the move.
	 *
	 * @return void
	 */
	public function testAnUnknownStoredStatusDoesNotConstrain(): void {
		$rules = new ConsultationStatusRules();

		$rules->assertMove(current: '', newStatus: 'closed');
		$rules->assertMove(current: 'legacy', newStatus: 'open');

		$this->addToAssertionCount(count: 2);
	}//end testAnUnknownStoredStatusDoesNotConstrain()

	/**
	 * A status that is not declared is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnknownStatusIsRefused(): void {
		$rules = new ConsultationStatusRules();
		$rules->assertKnownStatus(newStatus: 'withdrawn');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Invalid status: ongeldig');

		$rules->assertKnownStatus(newStatus: 'ongeldig');
	}//end testAnUnknownStatusIsRefused()

	/**
	 * A declared advice type is returned; an absent one is refused.
	 *
	 * @return void
	 */
	public function testTheAdviceTypeMustBeDeclared(): void {
		$rules = new ConsultationStatusRules();
		$this->assertSame(expected: 'positief_with_terms', actual: $rules->adviceOf(response: ['advice' => 'positief_with_terms']));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Invalid advice type: ');

		$rules->adviceOf(response: []);
	}//end testTheAdviceTypeMustBeDeclared()

	/**
	 * Only a mandatory request that is not answered, closed or withdrawn blocks.
	 *
	 * @return void
	 */
	public function testOnlyAnUnreleasedMandatoryRequestBlocks(): void {
		$rules = new ConsultationStatusRules();

		$this->assertTrue(condition: $rules->blocks(consultation: ['mandatory' => true, 'status' => 'in_handling']));
		$this->assertFalse(condition: $rules->blocks(consultation: ['mandatory' => true, 'status' => 'advice_given']));
		$this->assertFalse(condition: $rules->blocks(consultation: ['mandatory' => true, 'status' => 'closed']));
		$this->assertFalse(condition: $rules->blocks(consultation: ['mandatory' => 1, 'status' => 'open']));
	}//end testOnlyAnUnreleasedMandatoryRequestBlocks()

	/**
	 * A negative advice holds its case until a case worker acknowledges it, answered or closed alike.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function testAnUnacknowledgedNegativeAdviceStillBlocks(): void {
		$rules    = new ConsultationStatusRules();
		$negative = ['mandatory' => true, 'advice' => 'negative'];

		$this->assertTrue(condition: $rules->blocks(consultation: $negative + ['status' => 'advice_given']));
		$this->assertTrue(condition: $rules->blocks(consultation: $negative + ['status' => 'closed']));
		$this->assertTrue(condition: $rules->negativeAdviceAwaitsAcknowledgement(consultation: $negative + ['status' => 'advice_given']));

		$acknowledged = $negative + ['status' => 'advice_given', 'negativeAdviceAcknowledgedAt' => '2026-12-27T23:00:00+00:00'];
		$this->assertFalse(condition: $rules->blocks(consultation: $acknowledged));
		$this->assertFalse(condition: $rules->negativeAdviceAwaitsAcknowledgement(consultation: $acknowledged));

		$this->assertFalse(condition: $rules->blocks(consultation: $negative + ['status' => 'withdrawn']));
		$this->assertFalse(condition: $rules->blocks(consultation: ['advice' => 'negative', 'status' => 'advice_given']));
		$this->assertFalse(condition: $rules->blocks(consultation: ['mandatory' => true, 'advice' => 'positive', 'status' => 'advice_given']));
	}//end testAnUnacknowledgedNegativeAdviceStillBlocks()

	/**
	 * A mandatory request places an advice obligation with its due date; an optional one places none.
	 *
	 * @return void
	 */
	public function testAMandatoryRequestIsMirroredByAnObligation(): void {
		$rules = new ConsultationStatusRules();

		$this->assertNull(actual: $rules->mirroringObligation(consultationId: 'c1', data: ['parentCase' => 'case-1']));

		$this->assertSame(
			expected: [
				'case' => 'case-1',
				'kind' => ObligationService::KIND_ADVICE,
				'title' => 'Advice request',
				'placedOn' => '',
				'placedOnGroup' => 'Brandweer',
				'dueAt' => '2026-07-01',
				'source' => 'c1',
			],
			actual: $rules->mirroringObligation(
				consultationId: 'c1',
				data: [
					'mandatory' => true,
					'parentCase' => 'case-1',
					'adviceAuthority' => 'Brandweer',
					'latestResponseDate' => '2026-07-01T12:00:00+01:00',
				],
			),
		);
	}//end testAMandatoryRequestIsMirroredByAnObligation()

	/**
	 * An answer on an open or received request first walks the declared steps to in_handling;
	 * a finished request takes no answer; a status outside the graph is not constrained.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testAnAnswerWalksTheStepsBeforeIt(): void {
		$rules = new ConsultationStatusRules();

		$this->assertSame(expected: ['received', 'in_handling'], actual: $rules->stepsBeforeAnswer(current: 'open'));
		$this->assertSame(expected: ['in_handling'], actual: $rules->stepsBeforeAnswer(current: 'received'));
		$this->assertSame(expected: [], actual: $rules->stepsBeforeAnswer(current: 'in_handling'));
		$this->assertSame(expected: [], actual: $rules->stepsBeforeAnswer(current: ''));
		$this->assertSame(expected: [], actual: $rules->stepsBeforeAnswer(current: 'legacy'));

		foreach (['advice_given', 'closed', 'withdrawn'] as $finished) {
			try {
				$rules->stepsBeforeAnswer(current: $finished);
				$this->fail(message: $finished . ' took an answer');
			} catch (RuntimeException $refused) {
				$this->assertSame(expected: 'Consultation no longer takes an answer: ' . $finished, actual: $refused->getMessage());
			}
		}
	}//end testAnAnswerWalksTheStepsBeforeIt()

}//end class
