<?php

/**
 * OpenWorkQueryListener tests.
 *
 * Pins the three answers to integriq's open-work query: a count from the
 * leaver handover preview, read as the background service account; silence
 * when the count cannot be made, so integriq keeps saying `unknown`; and
 * nothing at all for an event that is not integriq's.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-a-leavers-open-work-is-counted-for-integriqs-directory-sync-req-hand-08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\LeaverHandoverServiceInterface;
use OCA\Dossiq\Listener\OpenWorkQueryListener;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Integriq\Event\OpenWorkQueryEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\OpenWorkQueryListener::class)]
class OpenWorkQueryListenerTest extends TestCase {

	/**
	 * A service account double that runs the operation, or throws.
	 *
	 * @param bool $available Whether the account can be used.
	 *
	 * @return BackgroundServiceAccount
	 */
	private function account(bool $available = true): BackgroundServiceAccount {
		$account = $this->createMock(BackgroundServiceAccount::class);
		if ($available === true) {
			$account->expects(self::once())->method('runAs')->willReturnCallback(static fn (callable $op): mixed => $op());
			return $account;
		}

		$account->method('runAs')->willThrowException(new RuntimeException('no background service account'));
		return $account;
	}//end account()

	/**
	 * The leaver's open work is answered under dossiq's app id, as the preview's total.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#a-leavers-open-work-is-reported-by-count
	 *
	 * @return void
	 */
	public function testAnswersThePreviewTotalAsTheServiceAccount(): void {
		$handover = $this->createMock(LeaverHandoverServiceInterface::class);
		$handover->expects(self::once())->method('preview')->with('jan')
			->willReturn(['counts' => ['cases' => 2, 'coordinatorCases' => 1, 'tasks' => 3, 'drafts' => 4, 'total' => 6]]);
		$handover->expects(self::never())->method('execute');

		$event = new OpenWorkQueryEvent(userId: ' jan ');
		(new OpenWorkQueryListener($handover, $this->account(), new NullLogger()))->handle($event);

		self::assertSame(['dossiq' => 6], $event->getAnswers());
	}//end testAnswersThePreviewTotalAsTheServiceAccount()

	/**
	 * No service account, no answer: integriq keeps reporting unknown.
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#a-count-that-cannot-be-made-stays-unknown
	 *
	 * @return void
	 */
	public function testStaysSilentWhenTheCountCannotBeMade(): void {
		$handover = $this->createMock(LeaverHandoverServiceInterface::class);

		$event = new OpenWorkQueryEvent(userId: 'jan');
		(new OpenWorkQueryListener($handover, $this->account(available: false), new NullLogger()))->handle($event);

		self::assertSame([], $event->getAnswers());
	}//end testStaysSilentWhenTheCountCannotBeMade()

	/**
	 * A blank account and a foreign event are both ignored.
	 *
	 * @return void
	 */
	public function testIgnoresABlankAccountAndOtherEvents(): void {
		$handover = $this->createMock(LeaverHandoverServiceInterface::class);
		$handover->expects(self::never())->method('preview');
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->expects(self::never())->method('runAs');
		$listener = new OpenWorkQueryListener($handover, $account, new NullLogger());

		$blank = new OpenWorkQueryEvent(userId: '  ');
		$listener->handle($blank);
		$listener->handle(new Event());

		self::assertSame([], $blank->getAnswers());
	}//end testIgnoresABlankAccountAndOtherEvents()
}//end class
