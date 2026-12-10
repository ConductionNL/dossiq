<?php

/**
 * Unit tests for CaseMoveStamp.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use OCA\Dossiq\Lifecycle\CaseMoveStamp;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * CaseMoveStamp writes a moving case's closing fields and declared stamps onto the payload.
 */
class CaseMoveStampTest extends TestCase {

	private CaseMoveLedger&MockObject $ledger;

	private CaseDeclarations&MockObject $declarations;

	protected function setUp(): void {
		$this->ledger = $this->createMock(CaseMoveLedger::class);
		$this->declarations = $this->createMock(CaseDeclarations::class);
	}

	private function context(array $after, array $before): LifecycleActionContext {
		return new LifecycleActionContext(objectData: $after, previousData: $before, parameters: [], actionName: CaseMoveStamp::class);
	}

	/**
	 * A move to another status is closed by the ledger and then stamped, with the chosen result type.
	 */
	public function testMoveIsClosedThenStamped(): void {
		$after = ['id' => 'case-1', 'status' => 'st-afgehandeld', 'resultType' => 'rt-verleend'];
		$this->ledger->expects($this->once())->method('close')
			->with(['id' => 'case-1', 'status' => 'st-afgehandeld'], 'case-1', 'st-afgehandeld', 'rt-verleend')
			->willReturn(['id' => 'case-1', 'status' => 'st-afgehandeld', 'endDate' => '2026-12-06']);
		$this->declarations->expects($this->once())->method('stamp')
			->with(['id' => 'case-1', 'status' => 'st-afgehandeld', 'endDate' => '2026-12-06'], 'st-afgehandeld')
			->willReturnCallback(static fn (array $case): array => $case + ['stamped' => true]);

		$saved = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
			->execute(context: $this->context(after: $after, before: ['id' => 'case-1', 'status' => 'st-behandeling']));

		$this->assertSame(['id' => 'case-1', 'status' => 'st-afgehandeld', 'endDate' => '2026-12-06', 'stamped' => true], $saved);
	}

	/**
	 * Without a result type the ledger gets null, and the case id is read from the stored object's @self.
	 */
	public function testNoResultTypeAndIdFromStoredObject(): void {
		$this->ledger->expects($this->once())->method('close')
			->with(['status' => 'st-behandeling'], 'case-7', 'st-behandeling', null)
			->willReturnArgument(0);
		$this->declarations->method('stamp')->willReturnArgument(0);

		(new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
			->execute(context: $this->context(after: ['status' => 'st-behandeling', 'resultType' => ''], before: ['@self' => ['id' => 'case-7'], 'status' => 'st-ontvangen']));
	}

	/**
	 * A save that does not change the status is not stamped, and the result type input is never stored.
	 */
	public function testUnchangedStatusIsLeftAlone(): void {
		$this->ledger->expects($this->never())->method('close');
		$this->declarations->expects($this->never())->method('stamp');

		$saved = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
			->execute(context: $this->context(after: ['id' => 'case-1', 'status' => 'st-ontvangen', 'resultType' => 'rt-x', 'title' => 'Dakkapel'], before: ['id' => 'case-1', 'status' => 'st-ontvangen']));

		$this->assertSame(['id' => 'case-1', 'status' => 'st-ontvangen', 'title' => 'Dakkapel'], $saved);
	}

	/**
	 * stamp() closes then stamps with what the engine hands it, the same as the save path.
	 */
	public function testStampClosesThenStampsWithTheGivenFields(): void {
		$this->ledger->expects($this->once())->method('close')
			->with(['status' => 'st-afgehandeld'], 'case-9', 'st-afgehandeld', 'rt-toegekend')
			->willReturn(['status' => 'st-afgehandeld', 'result' => 'rt-toegekend']);
		$this->declarations->expects($this->once())->method('stamp')
			->with(['status' => 'st-afgehandeld', 'result' => 'rt-toegekend'], 'st-afgehandeld')
			->willReturn(['status' => 'st-afgehandeld', 'result' => 'rt-toegekend', 'stamped' => true]);

		$saved = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
			->stamp(case: ['status' => 'st-afgehandeld'], caseId: 'case-9', toStatus: 'st-afgehandeld', resultTypeId: 'rt-toegekend');

		$this->assertTrue($saved['stamped']);
	}

	/**
	 * The move's comment is kept for the status record and never stored on the case.
	 */
	public function testCommentIsKeptForTheRecordAndNotStored(): void {
		$this->ledger->method('close')->willReturnArgument(0);
		$this->declarations->method('stamp')->willReturnArgument(0);
		$notes = new CaseMoveNotes();

		$saved = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations, notes: $notes))
			->execute(context: $this->context(after: ['id' => 'case-1', 'status' => 'st-behandeling', 'moveComment' => 'Dossier is compleet'], before: ['id' => 'case-1', 'status' => 'st-ontvangen']));

		$this->assertSame(['id' => 'case-1', 'status' => 'st-behandeling'], $saved);
		$this->assertSame('Dossier is compleet', $notes->take(caseId: 'case-1'));
		$this->assertNull($notes->take(caseId: 'case-1'));
	}

	/**
	 * A save that does not move the case keeps no comment, and still never stores it.
	 */
	public function testNoMoveKeepsNoComment(): void {
		$notes = new CaseMoveNotes();

		$saved = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations, notes: $notes))
			->execute(context: $this->context(after: ['id' => 'case-1', 'status' => 'st-ontvangen', 'moveComment' => 'x'], before: ['id' => 'case-1', 'status' => 'st-ontvangen']));

		$this->assertSame(['id' => 'case-1', 'status' => 'st-ontvangen'], $saved);
		$this->assertNull($notes->take(caseId: 'case-1'));
	}

	/**
	 * A closing move the ledger refuses stops the save as a hook, so OpenRegister answers its status and reason.
	 */
	public function testARefusedCloseStopsTheSaveWithItsStatus(): void {
		$this->ledger->method('close')->willThrowException(new RefusedException(
			rule: 'result-type-required',
			sentence: 'Pick a result before closing this case.',
			status: RefusedException::STATUS_UNPROCESSABLE,
		));

		try {
			(new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
				->execute(context: $this->context(after: ['id' => 'case-1', 'status' => 'st-afgehandeld'], before: ['id' => 'case-1', 'status' => 'st-behandeling']));
			$this->fail('The refused close was not stopped');
		} catch (HookStoppedException $stopped) {
			$this->assertSame('Pick a result before closing this case.', $stopped->getMessage());
			$this->assertSame(['code' => 'result-type-required', 'status' => 422], $stopped->getErrors());
		}
	}
	/**
	 * A case an ending act already closed with its result moves off the edges without being asked for the result again.
	 */
	public function testAnEndedCaseKeepsItsResultOnTheOffEdgeMove(): void {
		$this->ledger->expects($this->never())->method('close');
		$this->declarations->expects($this->once())->method('stamp')->willReturnArgument(0);

		$before = ['id' => 'case-1', 'status' => 'st-ontvangen', 'endingAct' => 'finish', 'result' => 'res-1', 'endDate' => '2026-12-08'];
		$after = ['status' => 'st-afgehandeld'] + $before;

		$saved = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
			->execute(context: $this->context(after: $after, before: $before));

		$this->assertSame('st-afgehandeld', $saved['status']);
		$this->assertSame('res-1', $saved['result']);
	}

	/**
	 * A case closed by hand with its end date and result moves off the edges without being asked for the result again.
	 */
	public function testACaseClosedByHandKeepsItsResultOnTheOffEdgeMove(): void {
		$this->ledger->expects($this->never())->method('close');
		$this->declarations->expects($this->once())->method('stamp')->willReturnArgument(0);

		$before = ['id' => 'case-1', 'status' => 'st-behandeling', 'result' => 'res-1', 'endDate' => '2026-12-10'];
		$after = ['status' => 'st-afgehandeld'] + $before;

		$saved = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
			->execute(context: $this->context(after: $after, before: $before));

		$this->assertSame('res-1', $saved['result']);
		$this->assertSame('2026-12-10', $saved['endDate']);
	}

	/**
	 * A result without an end date is not an ending: the closing move still asks the ledger.
	 */
	public function testAResultWithoutAnEndDateIsStillClosed(): void {
		$this->ledger->expects($this->once())->method('close')->willReturnArgument(0);
		$this->declarations->method('stamp')->willReturnArgument(0);

		$before = ['id' => 'case-1', 'status' => 'st-behandeling', 'result' => 'res-1'];

		(new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))
			->execute(context: $this->context(after: ['status' => 'st-afgehandeld'] + $before, before: $before));
	}
}
