<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What ending a case writes: the refusal, the held status, the journal entry
 * and the status move.
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Lifecycle\EndingWrite;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Lifecycle\EndingWrite
 */
class EndingWriteTest extends TestCase {

	/**
	 * An ending.
	 *
	 * @param array<string, mixed> $over Fields to override.
	 *
	 * @return array<string, mixed> The ending.
	 */
	private function ending(array $over = []): array {
		return ($over + [
			'caseId' => 'c1',
			'act' => 'finish',
			'reason' => 'done',
			'resultTypeId' => 'rt1',
			'skippedPhases' => ['p2'],
			'status' => 'ended',
			'from' => 'open',
		]);
	}//end ending()

	/**
	 * Under edges, a case without status cannot be ended.
	 *
	 * @return void
	 */
	public function testRefusesACaseWithoutStatusUnderEdges(): void {
		$this->expectException(RefusedException::class);
		(new EndingWrite(true))->refuseWithoutStatus($this->ending(['from' => '']));
	}//end testRefusesACaseWithoutStatusUnderEdges()

	/**
	 * Without edges, or with a status, nothing is refused.
	 *
	 * @return void
	 */
	public function testDoesNotRefuseOtherwise(): void {
		(new EndingWrite(false))->refuseWithoutStatus($this->ending(['from' => '']));
		(new EndingWrite(true))->refuseWithoutStatus($this->ending());
		$this->addToAssertionCount(1);
	}//end testDoesNotRefuseOtherwise()

	/**
	 * Off the edges only under edges, with a from status that differs from the target.
	 *
	 * @return void
	 */
	public function testOffTheEdges(): void {
		$this->assertTrue((new EndingWrite(true))->offTheEdges($this->ending()));
		$this->assertFalse((new EndingWrite(false))->offTheEdges($this->ending()));
		$this->assertFalse((new EndingWrite(true))->offTheEdges($this->ending(['from' => ''])));
		$this->assertFalse((new EndingWrite(true))->offTheEdges($this->ending(['from' => 'ended'])));
	}//end testOffTheEdges()

	/**
	 * The status is held at the from status only when off the edges.
	 *
	 * @return void
	 */
	public function testHeldStatus(): void {
		$this->assertSame('open', (new EndingWrite(true))->heldStatus(['status' => 'x'], $this->ending())['status']);
		$this->assertSame('x', (new EndingWrite(false))->heldStatus(['status' => 'x'], $this->ending())['status']);
	}//end testHeldStatus()

	/**
	 * The journal entry carries the act and flags a finish as a decision.
	 *
	 * @return void
	 */
	public function testJournalEntry(): void {
		$entry = (new EndingWrite(true))->journalEntry($this->ending());
		$this->assertSame(['type' => 'finish', 'reason' => 'done', 'resultType' => 'rt1', 'skippedPhases' => ['p2'], 'besluit' => true], $entry);
		$this->assertFalse((new EndingWrite(true))->journalEntry($this->ending(['act' => 'cancel']))['besluit']);
	}//end testJournalEntry()

	/**
	 * The status move labels the act.
	 *
	 * @return void
	 */
	public function testStatusMove(): void {
		$this->assertSame(
			['caseId' => 'c1', 'toStatus' => 'ended', 'fromStatus' => 'open', 'label' => 'Finish', 'comment' => 'done'],
			(new EndingWrite(true))->statusMove($this->ending())
		);
	}//end testStatusMove()
}//end class
