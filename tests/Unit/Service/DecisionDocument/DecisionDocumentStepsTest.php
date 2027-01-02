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
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRun;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\DecisionMoves;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps
 *
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses
 * @uses \OCA\Dossiq\Exception\RefusedException
 * @uses \OCA\Dossiq\Exception\InvalidTransitionException
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRun
 */
class DecisionDocumentStepsTest extends TestCase {

	/**
	 * The steps over these doubles, with a declared lifecycle that is not asked.
	 *
	 * @param MandaatVerifier           $kinds     The kinds.
	 * @param DecisionDocumentLifecycle $lifecycle The core.
	 *
	 * @return DecisionDocumentSteps
	 */
	private function steps(MandaatVerifier $kinds, DecisionDocumentLifecycle $lifecycle): DecisionDocumentSteps {
		return new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle, moves: $this->createMock(DecisionMoves::class));
	}//end steps()

	/**
	 * The core's grant is written back as `mandateGranted`, with the status the kind stores.
	 *
	 * @return void
	 */
	public function testTheCoresGrantIsWrittenBackWithTheStoredStatus(): void {
		$stored = ['id' => 'dec-1', 'caseId' => 'case-1', 'currentStatus' => 'draft', 'legalRemediesClause' => 'Bezwaar binnen zes weken.'];
		$definition = new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS);

		$kinds = $this->createMock(MandaatVerifier::class);
		$kinds->expects($this->once())->method('definitionFor')->with(decision: $stored)->willReturn($definition);
		$lifecycle = $this->createMock(DecisionDocumentLifecycle::class);
		$lifecycle->expects($this->once())->method('transition')
			->with('approved', $this->callback(fn (DecisionDocumentMove $move): bool => $move->definition == $definition && $move->document == ($stored + ['remedyClause' => 'Bezwaar binnen zes weken.']) && $move->actor === 'alice'))
			->willReturn(
				[
					'currentStatus' => 'approved-mandate',
					'approvedBy' => 'alice',
					'approvedAt' => '2026-12-08T09:00:00+00:00',
					'approvedAct' => 'act-1',
					'approvedUnder' => 'deleg-1',
				]
			);

		$approved = ($this->steps(kinds: $kinds, lifecycle: $lifecycle))->approve(decision: $stored, approvedBy: 'alice');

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
		$kinds = $this->createMock(MandaatVerifier::class);
		$kinds->method('definitionFor')->willReturn(new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS));
		$lifecycle = $this->createMock(DecisionDocumentLifecycle::class);
		$lifecycle->method('transition')->willThrowException(
			new RefusedException(
				rule: 'decision-authority-refused',
				sentence: 'You do not hold the mandate for this decision.',
				status: RefusedException::STATUS_FORBIDDEN
			)
		);

		$this->expectException(exception: RefusedException::class);
		($this->steps(kinds: $kinds, lifecycle: $lifecycle))->approve(decision: ['caseId' => 'case-1'], approvedBy: 'mallory');
	}//end testARefusalOfTheCoreStandsAndNothingIsAnswered()

	/**
	 * A send the declared lifecycle allows asks the core, keeps the status it names, and logs that status.
	 *
	 * @return void
	 */
	public function testASendIsAskedOfTheCoreAndLoggedUnderItsStatus(): void {
		$run = new DecisionDocumentSendRun(decisionId: 'dec-1', actor: 'anna');
		$run->decision = ['id' => 'dec-1', 'caseId' => 'case-1', 'currentStatus' => 'signed'];
		$run->current = 'signed';
		$definition = new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS);

		$kinds = $this->createMock(MandaatVerifier::class);
		$kinds->expects($this->once())->method('definitionFor')->with(decision: $run->decision)->willReturn($definition);
		$lifecycle = $this->createMock(DecisionDocumentLifecycle::class);
		$lifecycle->expects($this->once())->method('transition')
			->with('sent', $this->callback(fn (DecisionDocumentMove $move): bool => $move->definition == $definition && $move->document == $run->decision && $move->actor === 'anna'))
			->willReturn(['currentStatus' => 'sent', 'sentAt' => '2026-12-08T09:00:00+00:00']);
		$moves = $this->createMock(DecisionMoves::class);
		$moves->expects($this->once())->method('allowsMove')->with(decisionId: 'dec-1', nextStatus: 'sent')->willReturn(true);
		$moves->expects($this->once())->method('logTransition')
			->with('dec-1', 'signed', 'sent', ['actor' => 'anna', 'actorType' => 'employee', 'trigger' => 'manual']);

		$steps = new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle, moves: $moves);
		$steps->prepareSend(run: $run);
		$this->assertSame(expected: 'sent', actual: $run->sentStatus);
		$steps->logSent(run: $run);
	}//end testASendIsAskedOfTheCoreAndLoggedUnderItsStatus()

	/**
	 * A send the declared lifecycle refuses is an invalid transition, and the core is not asked.
	 *
	 * @return void
	 */
	public function testASendTheDeclaredLifecycleRefusesNeverReachesTheCore(): void {
		$run = new DecisionDocumentSendRun(decisionId: 'dec-1', actor: 'anna');
		$kinds = $this->createMock(MandaatVerifier::class);
		$kinds->expects($this->never())->method('definitionFor');
		$lifecycle = $this->createMock(DecisionDocumentLifecycle::class);
		$lifecycle->expects($this->never())->method('transition');
		$moves = $this->createMock(DecisionMoves::class);
		$moves->method('allowsMove')->willReturn(false);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'invalid_transition');
		(new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle, moves: $moves))->prepareSend(run: $run);
	}//end testASendTheDeclaredLifecycleRefusesNeverReachesTheCore()
	/**
	 * Archiving is asked of the core as the system's own move and logged as automatic.
	 *
	 * @return void
	 */
	public function testAnArchiveIsTheSystemsOwnMove(): void {
		$decision = ['id' => 'dec-1', 'currentStatus' => 'sent'];
		$definition = new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS);
		$kinds = $this->createMock(MandaatVerifier::class);
		$kinds->method('definitionFor')->willReturn($definition);
		$lifecycle = $this->createMock(DecisionDocumentLifecycle::class);
		$lifecycle->expects($this->once())->method('transition')
			->with('archived', $this->callback(fn (DecisionDocumentMove $move): bool => $move->definition == $definition && $move->document == $decision && $move->actor === DecisionDocumentSteps::SYSTEM))
			->willReturn(['currentStatus' => 'archived']);
		$moves = $this->createMock(DecisionMoves::class);
		$moves->method('allowsMove')->with(decisionId: 'dec-1', nextStatus: 'archived')->willReturn(true);
		$moves->expects($this->once())->method('logTransition')
			->with('dec-1', 'sent', 'archived', ['actor' => 'systeem', 'actorType' => 'systeem', 'trigger' => 'automatic']);

		$steps = new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle, moves: $moves);
		$this->assertSame(expected: 'archived', actual: $steps->prepareArchive(decisionId: 'dec-1', decision: $decision));
		$steps->logArchived(decisionId: 'dec-1', from: 'sent', stored: 'archived');
	}//end testAnArchiveIsTheSystemsOwnMove()

	/**
	 * A concluded signature answers the core's status, or null when the move is refused.
	 *
	 * @return void
	 */
	public function testASignatureAnswersTheStatusOrNullOnARefusal(): void {
		$kinds = $this->createMock(MandaatVerifier::class);
		$kinds->method('definitionFor')->willReturn(new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS));
		$lifecycle = $this->createMock(DecisionDocumentLifecycle::class);
		$lifecycle->expects($this->once())->method('transition')
			->with('signed', $this->callback(fn (DecisionDocumentMove $move): bool => $move->document == ['id' => 'dec-1'] && $move->actor === 'bob'))
			->willReturn(['currentStatus' => 'signed']);
		$moves = $this->createMock(DecisionMoves::class);
		$moves->method('allowsMove')->willReturnCallback(static fn (string $decisionId): bool => $decisionId === 'dec-1');

		$steps = new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle, moves: $moves);

		$this->assertSame(expected: 'signed', actual: $steps->signedStatus(decisionId: 'dec-1', decision: ['id' => 'dec-1'], signatory: 'bob'));
		$this->assertNull(actual: $steps->signedStatus(decisionId: 'dec-2', decision: ['id' => 'dec-2'], signatory: 'bob'));
	}//end testASignatureAnswersTheStatusOrNullOnARefusal()
}//end class
