<?php

/**
 * Unit tests for DecisionDocumentSteps: a stored decision is approved (and sent) through the
 * decision-document lifecycle with its case type's kind, its remedy clause
 * counts as the core's, and the grant the core answers is written back as the
 * decision's `mandateGranted` with the status the kind stores.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps
 *
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses
 * @uses \OCA\Dossiq\Exception\RefusedException
 */
class DecisionDocumentStepsTest extends TestCase {

	/**
	 * The core's grant is written back as `mandateGranted`, with the status the kind stores.
	 *
	 * @return void
	 */
	public function testTheCoresGrantIsWrittenBackWithTheStoredStatus(): void {
		$stored = ['id' => 'dec-1', 'caseId' => 'case-1', 'currentStatus' => 'draft', 'legalRemediesClause' => 'Bezwaar binnen zes weken.'];
		$definition = new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS);

		$kinds = $this->createMock(originalClassName: MandaatVerifier::class);
		$kinds->expects($this->once())->method('definitionFor')->with(decision: $stored)->willReturn($definition);
		$lifecycle = $this->createMock(originalClassName: DecisionDocumentLifecycle::class);
		$lifecycle->expects($this->once())->method('transition')
			->with($definition, $stored + ['remedyClause' => 'Bezwaar binnen zes weken.'], 'approved', 'alice')
			->willReturn(
				[
					'currentStatus' => 'approved-mandate',
					'approvedBy' => 'alice',
					'approvedAt' => '2026-12-08T09:00:00+00:00',
					'approvedAct' => 'act-1',
					'approvedUnder' => 'deleg-1',
				]
			);

		$approved = (new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle))->approve(decision: $stored, approvedBy: 'alice');

		$this->assertSame(expected: 'approved-mandate', actual: $approved['currentStatus']);
		$this->assertSame(
			expected: ['mandateSchemeId' => 'deleg-1', 'mandateLevel' => 'act-1', 'approvedBy' => 'alice', 'approvedDate' => '2026-12-08T09:00:00+00:00'],
			actual: $approved['mandateGranted']
		);
		$this->assertArrayNotHasKey(key: 'remedyClause', array: $approved, message: 'The core\'s remedy field is read, never written onto the decision.');
		$this->assertSame(expected: 'Bezwaar binnen zes weken.', actual: $approved['legalRemediesClause']);
	}//end testTheCoresGrantIsWrittenBackWithTheStoredStatus()

	/**
	 * A refusal of the core stands.
	 *
	 * @return void
	 */
	public function testARefusalOfTheCoreStandsAndNothingIsAnswered(): void {
		$kinds = $this->createMock(originalClassName: MandaatVerifier::class);
		$kinds->method('definitionFor')->willReturn(new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS));
		$lifecycle = $this->createMock(originalClassName: DecisionDocumentLifecycle::class);
		$lifecycle->method('transition')->willThrowException(
			new RefusedException(
				rule: 'decision-authority-refused',
				sentence: 'You do not hold the mandate for this decision.',
				status: RefusedException::STATUS_FORBIDDEN
			)
		);

		$this->expectException(exception: RefusedException::class);
		(new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle))->approve(decision: ['caseId' => 'case-1'], approvedBy: 'mallory');
	}//end testARefusalOfTheCoreStandsAndNothingIsAnswered()

	/**
	 * Sending asks the core for the move to `sent` and answers the status it names.
	 *
	 * @return void
	 */
	public function testTheSentStatusIsAskedOfTheCore(): void {
		$stored = ['id' => 'dec-1', 'caseId' => 'case-1', 'currentStatus' => 'signed'];
		$definition = new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS);

		$kinds = $this->createMock(originalClassName: MandaatVerifier::class);
		$kinds->expects($this->once())->method('definitionFor')->with(decision: $stored)->willReturn($definition);
		$lifecycle = $this->createMock(originalClassName: DecisionDocumentLifecycle::class);
		$lifecycle->expects($this->once())->method('transition')
			->with($definition, $stored, 'sent', 'anna')
			->willReturn(['currentStatus' => 'sent', 'sentAt' => '2026-12-08T09:00:00+00:00']);

		$this->assertSame(
			expected: 'sent',
			actual: (new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle))->sentStatus(decision: $stored, actor: 'anna')
		);
	}//end testTheSentStatusIsAskedOfTheCore()
}//end class
