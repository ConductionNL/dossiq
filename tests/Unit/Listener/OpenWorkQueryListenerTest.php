<?php

/**
 * OpenWorkQueryListener unit tests.
 *
 * #3226: integriq asks how much open work a leaving account still holds.
 * dossiq answers with the leaver handover's total, read as the background
 * account, and does not answer at all when it could not count.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-everything-a-leaver-holds-moves-in-one-act-req-hand-07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\LeaverHandoverServiceInterface;
use OCA\Dossiq\Listener\OpenWorkQueryListener;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Integriq\Event\OpenWorkQueryEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Listener\OpenWorkQueryListener
 */
class OpenWorkQueryListenerTest extends TestCase {

	/**
	 * Build the listener over a handover preview.
	 *
	 * @param array<string, mixed>|null $preview The preview, or null when counting fails.
	 * @param array<int, string>        $asked   Receives every account the preview is asked about.
	 *
	 * @return OpenWorkQueryListener The listener.
	 */
	private function listener(?array $preview, array &$asked = []): OpenWorkQueryListener {
		$handover = $this->createMock(originalClassName: LeaverHandoverServiceInterface::class);
		$handover->method('preview')->willReturnCallback(
			static function (string $fromUser) use ($preview, &$asked): array {
				$asked[] = $fromUser;
				if ($preview === null) {
					throw new RuntimeException(message: 'store down');
				}

				return $preview;
			}
		);

		$account = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$account->method('runAs')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return new OpenWorkQueryListener(
			handover: $handover,
			serviceAccount: $account,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end listener()

	/**
	 * The answer is the handover's total: cases, coordinator seats and tasks.
	 *
	 * @return void
	 */
	public function testAnswersWithTheHandoversTotal(): void {
		$asked = [];
		$event = new OpenWorkQueryEvent(userId: ' jan ');
		$preview = ['counts' => ['cases' => 3, 'coordinatorCases' => 1, 'tasks' => 4, 'drafts' => 2, 'total' => 8]];
		$this->listener(preview: $preview, asked: $asked)->handle(event: $event);

		$this->assertSame(expected: ['dossiq' => 8], actual: $event->getAnswers());
		$this->assertSame(expected: ['jan'], actual: $asked);
	}//end testAnswersWithTheHandoversTotal()

	/**
	 * Holding nothing is an answer too: zero, not silence.
	 *
	 * @return void
	 */
	public function testAnswersZeroWhenTheAccountHoldsNothing(): void {
		$event = new OpenWorkQueryEvent(userId: 'piet');
		$this->listener(preview: ['counts' => ['total' => 0]])->handle(event: $event);

		$this->assertSame(expected: ['dossiq' => 0], actual: $event->getAnswers());
	}//end testAnswersZeroWhenTheAccountHoldsNothing()

	/**
	 * A count that could not be made is not answered, so integriq says unknown.
	 *
	 * @return void
	 */
	public function testDoesNotAnswerWhenItCouldNotCount(): void {
		$event = new OpenWorkQueryEvent(userId: 'jan');
		$this->listener(preview: null)->handle(event: $event);

		$this->assertSame(expected: [], actual: $event->getAnswers());
	}//end testDoesNotAnswerWhenItCouldNotCount()

	/**
	 * Other events and an empty account are ignored.
	 *
	 * @return void
	 */
	public function testIgnoresOtherEventsAndAnEmptyAccount(): void {
		$asked = [];
		$this->listener(preview: ['counts' => ['total' => 5]], asked: $asked)->handle(event: new Event());
		$empty = new OpenWorkQueryEvent(userId: '  ');
		$this->listener(preview: ['counts' => ['total' => 5]], asked: $asked)->handle(event: $empty);

		$this->assertSame(expected: [], actual: $asked);
		$this->assertSame(expected: [], actual: $empty->getAnswers());
	}//end testIgnoresOtherEventsAndAnEmptyAccount()
}//end class
