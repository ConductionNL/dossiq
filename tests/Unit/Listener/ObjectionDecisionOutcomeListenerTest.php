<?php

/**
 * The listener hands the decision app's conclusion to the recorder, read off the event.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\ObjectionDecisionOutcomeListener;
use OCA\Dossiq\Service\Objection\ConcludedObjectionDecision;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Reads schema, subject, decision and status; a bare event reads as blanks.
 */
final class ObjectionDecisionOutcomeListenerTest extends TestCase {

	/**
	 * A concluded event is read into the conclusion, the status in lower case.
	 *
	 * @return void
	 */
	public function testTheConclusionIsReadOffTheEvent(): void {
		$recorder = $this->createMock(ConcludedObjectionDecision::class);
		$recorder->expects($this->once())->method('record')->with(
			['schema' => 'dec', 'subjectId' => 'dec-1', 'decisionId' => 'ref-1', 'status' => 'approved']
		);

		$event = new class extends Event {
			/** @return string */
			public function getSubjectSchema(): string {
				return 'dec';
			}

			/** @return string */
			public function getSubjectId(): string {
				return ' dec-1 ';
			}

			/** @return string */
			public function getDecisionId(): string {
				return 'ref-1';
			}

			/** @return string */
			public function getStatus(): string {
				return 'APPROVED';
			}
		};

		(new ObjectionDecisionOutcomeListener(decisions: $recorder))->handle(event: $event);
	}//end testTheConclusionIsReadOffTheEvent()

	/**
	 * An event without the getters reads as blanks, which the recorder ignores.
	 *
	 * @return void
	 */
	public function testABareEventReadsAsBlanks(): void {
		$recorder = $this->createMock(ConcludedObjectionDecision::class);
		$recorder->expects($this->once())->method('record')->with(
			['schema' => '', 'subjectId' => '', 'decisionId' => '', 'status' => '']
		);

		(new ObjectionDecisionOutcomeListener(decisions: $recorder))->handle(event: new Event());
	}//end testABareEventReadsAsBlanks()
}//end class
