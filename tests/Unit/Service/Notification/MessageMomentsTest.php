<?php

/**
 * MessageMoments: which message moments one case save reached.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\Notification\MessageMoments;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The moments a save reached, each with its occurrence.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\MessageMoments::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class MessageMomentsTest extends TestCase {

	/**
	 * The moments of a save, with `st-final` the only final status.
	 *
	 * @param array<string, mixed> $after  The case after.
	 * @param array<string, mixed> $before The case before.
	 *
	 * @return array<int, array{moment: string, occurrence: string}>
	 */
	private function reached(array $after, array $before): array {
		return (new MessageMoments())->reached(after: $after, before: $before, isFinal: static fn (string $id): bool => $id === 'st-final');
	}//end reached()

	/**
	 * A status change is reached once per status entry.
	 *
	 * @return void
	 */
	public function testAStatusChangeIsReachedWithItsEntry(): void {
		$this->assertSame(
			[['moment' => 'status-changed', 'occurrence' => 'st-2@2026-12-04T10:00:00Z']],
			$this->reached(after: ['status' => 'st-2', 'currentStatusEnteredAt' => '2026-12-04T10:00:00Z'], before: ['status' => 'st-1'])
		);
		$this->assertSame(
			[['moment' => 'status-changed', 'occurrence' => 'st-2']],
			$this->reached(after: ['status' => ['id' => 'st-2']], before: ['status' => 'st-1'])
		);
	}//end testAStatusChangeIsReachedWithItsEntry()

	/**
	 * A save that leaves the status alone, a create and a save without a status reach nothing.
	 *
	 * @return void
	 */
	public function testNoChangeReachesNothing(): void {
		$this->assertSame([], $this->reached(after: ['status' => 'st-1', 'title' => 'b'], before: ['status' => 'st-1', 'title' => 'a']));
		$this->assertSame([], $this->reached(after: ['status' => 'st-2'], before: []));
		$this->assertSame([], $this->reached(after: ['status' => ''], before: ['status' => 'st-1']));
	}//end testNoChangeReachesNothing()

	/**
	 * Moving onto a final status also closes the case.
	 *
	 * @return void
	 */
	public function testAFinalStatusClosesTheCase(): void {
		$this->assertSame(
			[['moment' => 'status-changed', 'occurrence' => 'st-final'], ['moment' => 'case-closed', 'occurrence' => '']],
			$this->reached(after: ['status' => 'st-final'], before: ['status' => 'st-2'])
		);
	}//end testAFinalStatusClosesTheCase()

	/**
	 * Each decision new on the case is a decision moment of its own.
	 *
	 * @return void
	 */
	public function testEveryNewDecisionIsReached(): void {
		$this->assertSame(
			[['moment' => 'decision-made', 'occurrence' => 'd-2'], ['moment' => 'decision-made', 'occurrence' => 'd-3']],
			$this->reached(after: ['status' => 'st-1', 'decisions' => ['d-1', ['id' => 'd-2'], 'd-3']], before: ['status' => 'st-1', 'decisions' => ['d-1']])
		);
		$this->assertSame([], $this->reached(after: ['decisions' => ['d-1']], before: ['decisions' => ['d-1']]));
	}//end testEveryNewDecisionIsReached()

	/**
	 * The moments with their own statutory letter are never read here.
	 *
	 * @return void
	 */
	public function testTheStatutoryLetterMomentsAreLeftToTheirOwnPath(): void {
		$this->assertSame(['case-received', 'information-requested', 'term-extended'], MessageMoments::SENT_BY_THEIR_OWN_LETTER);
	}//end testTheStatutoryLetterMomentsAreLeftToTheirOwnPath()
}//end class
