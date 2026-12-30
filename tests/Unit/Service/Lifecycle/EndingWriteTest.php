<?php

/**
 * Dossiq EndingWriteTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Lifecycle\EndingWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What an ending writes, under the edges lifecycle or not.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(EndingWrite::class)]
#[UsesClass(RefusedException::class)]
class EndingWriteTest extends TestCase {

	/**
	 * An ending.
	 *
	 * @param string $from   The status the case stands on.
	 * @param string $status The status the ending lands on.
	 *
	 * @return array<string, mixed>
	 */
	private function ending(string $from, string $status): array {
		return [
			'act' => 'finish',
			'reason' => 'done',
			'resultTypeId' => 'rt-1',
			'skippedPhases' => ['p2'],
			'caseId' => 'c-1',
			'from' => $from,
			'status' => $status,
		];
	}//end ending()

	/**
	 * Under the edges a case without a status is refused with a sentence.
	 *
	 * @return void
	 */
	public function testRefusesWithoutStatusUnderEdges(): void {
		try {
			(new EndingWrite(underEdges: true))->refuseWithoutStatus(ending: $this->ending(from: '', status: 'done'));
			$this->fail(message: 'expected a refusal');
		} catch (RefusedException $refused) {
			$this->assertSame(expected: 'case-has-no-status', actual: $refused->getRule());
			$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $refused->getStatus());
		}
	}//end testRefusesWithoutStatusUnderEdges()

	/**
	 * A status, or no edges lifecycle, is not refused.
	 *
	 * @return void
	 */
	public function testDoesNotRefuseOtherwise(): void {
		(new EndingWrite(underEdges: true))->refuseWithoutStatus(ending: $this->ending(from: 'open', status: 'done'));
		(new EndingWrite(underEdges: false))->refuseWithoutStatus(ending: $this->ending(from: '', status: 'done'));
		$this->addToAssertionCount(count: 1);
	}//end testDoesNotRefuseOtherwise()

	/**
	 * Off the edges only when under edges, standing on a status and landing elsewhere.
	 *
	 * @return void
	 */
	public function testOffTheEdges(): void {
		$under = new EndingWrite(underEdges: true);
		$this->assertTrue(condition: $under->offTheEdges(ending: $this->ending(from: 'open', status: 'done')));
		$this->assertFalse(condition: $under->offTheEdges(ending: $this->ending(from: 'open', status: 'open')));
		$this->assertFalse(condition: $under->offTheEdges(ending: $this->ending(from: '', status: 'done')));
		$this->assertFalse(condition: (new EndingWrite(underEdges: false))->offTheEdges(ending: $this->ending(from: 'open', status: 'done')));
	}//end testOffTheEdges()

	/**
	 * The saved case keeps its status when the ending is off the edges.
	 *
	 * @return void
	 */
	public function testHeldStatus(): void {
		$case = ['status' => 'done', 'title' => 'T'];
		$off  = $this->ending(from: 'open', status: 'done');
		$held = (new EndingWrite(underEdges: true))->heldStatus(case: $case, ending: $off);
		$this->assertSame(expected: ['status' => 'open', 'title' => 'T'], actual: $held);
		$this->assertSame(expected: $case, actual: (new EndingWrite(underEdges: false))->heldStatus(case: $case, ending: $off));
	}//end testHeldStatus()

	/**
	 * The journal entry and the status move carry the ending's fields.
	 *
	 * @return void
	 */
	public function testJournalEntryAndStatusMove(): void {
		$write = new EndingWrite(underEdges: true);
		$this->assertSame(
			expected: ['type' => 'finish', 'reason' => 'done', 'resultType' => 'rt-1', 'skippedPhases' => ['p2'], 'besluit' => true],
			actual: $write->journalEntry(ending: $this->ending(from: 'open', status: 'done'))
		);

		$stop = $this->ending(from: 'open', status: 'done');
		$stop['act'] = 'cancel';
		$this->assertFalse(condition: $write->journalEntry(ending: $stop)['besluit']);
		$this->assertSame(
			expected: ['caseId' => 'c-1', 'toStatus' => 'done', 'fromStatus' => 'open', 'label' => 'Cancel', 'comment' => 'done'],
			actual: $write->statusMove(ending: $stop)
		);
	}//end testJournalEntryAndStatusMove()
}//end class
