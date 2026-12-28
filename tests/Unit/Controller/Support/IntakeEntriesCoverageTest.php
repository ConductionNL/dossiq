<?php

/**
 * IntakeEntries gate, found-entry and case-reader tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\IntakeEntries;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\IntakePolicyInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeRoleGate::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessage::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessageRow::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\IntakeEntries::class)]
class IntakeEntriesCoverageTest extends TestCase {

	/**
	 * The entries over the given log, policy answer and signed-in state.
	 *
	 * @param IntakeLogInterface               $log      The log.
	 * @param bool                             $mayRun   Whether the caller may run intake.
	 * @param bool                             $signedIn Whether somebody is signed in.
	 * @param CaseAccessQuestionInterface|null $guard    The case guard.
	 *
	 * @return IntakeEntries The entries.
	 */
	private function entries(IntakeLogInterface $log, bool $mayRun, bool $signedIn = true, ?CaseAccessQuestionInterface $guard = null): IntakeEntries {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
			// OCP\IUser::getUID() declares no return type on every supported server, so an unstubbed mock answers null.
			$user->method('getUID')->willReturn('handler');
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createMock(originalClassName: IntakePolicyInterface::class);
		$policy->method('mayRunIntake')->willReturn($mayRun);

		return new IntakeEntries(
			log: $log,
			roleGate: new IntakeRoleGate(userSession: $session, policy: $policy),
			userSession: $session,
			caseAccessGuard: ($guard ?? $this->createMock(originalClassName: CaseAccessQuestionInterface::class)),
		);
	}//end entries()

	/**
	 * A caller the gate refuses gets the refusal and the log is not read.
	 *
	 * @return void
	 */
	public function testRefusedCallerReadsNothing(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->never())->method('find');

		$answer = $this->entries(log: $log, mayRun: false)->requireWorkable(entryId: 'e-1');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $answer);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $answer->getStatus());
	}//end testRefusedCallerReadsNothing()

	/**
	 * A found entry is answered as it is.
	 *
	 * @return void
	 */
	public function testFoundEntryIsAnswered(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->once())->method('find')->with('e-1')->willReturn(['id' => 'e-1', 'subject' => 'Aanvraag']);

		$this->assertSame(
			expected: ['id' => 'e-1', 'subject' => 'Aanvraag'],
			actual: $this->entries(log: $log, mayRun: true)->requireWorkable(entryId: 'e-1')
		);
	}//end testFoundEntryIsAnswered()

	/**
	 * Without a session a case cannot be read.
	 *
	 * @return void
	 */
	public function testCaseReaderNeedsASession(): void {
		$answer = $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class), mayRun: true, signedIn: false)
			->requireCaseReader(caseId: 'c-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $answer?->getStatus());
	}//end testCaseReaderNeedsASession()

	/**
	 * A reader of the case passes.
	 *
	 * @return void
	 */
	public function testCaseReaderPasses(): void {
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->expects($this->once())->method('allowsRead')->willReturn(true);

		$this->assertNull(
			actual: $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class), mayRun: true, guard: $guard)
				->requireCaseReader(caseId: 'c-1')
		);
	}//end testCaseReaderPasses()

	/**
	 * An entry without the original source is the bare message from its row.
	 *
	 * @return void
	 */
	public function testMessageWithoutOriginal(): void {
		$message = $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class), mayRun: true)
			->messageOf(entry: ['accountId' => 3, 'mailbox' => 'INBOX', 'uid' => 12, 'subject' => 'Aanvraag', 'sender' => 'a@b.nl']);

		$this->assertSame(expected: 3, actual: $message->accountId);
		$this->assertSame(expected: 'INBOX', actual: $message->mailbox);
		$this->assertSame(expected: 12, actual: $message->uid);
		$this->assertSame(expected: 'Aanvraag', actual: $message->subject);
		$this->assertSame(expected: 'a@b.nl', actual: $message->from);
		$this->assertSame(expected: '', actual: $message->source);
	}//end testMessageWithoutOriginal()

	/**
	 * An entry that kept the original source answers the message with that source.
	 *
	 * @return void
	 */
	public function testMessageWithOriginal(): void {
		$source = "Subject: Aanvraag\r\nFrom: a@b.nl\r\n\r\nGraag een vergunning.";
		$message = $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class), mayRun: true)
			->messageOf(entry: ['accountId' => 3, 'mailbox' => 'INBOX', 'uid' => 12, 'subject' => 'Aanvraag', 'sender' => 'a@b.nl', 'original' => $source]);

		$this->assertSame(expected: $source, actual: $message->source);
		$this->assertSame(expected: 12, actual: $message->uid);
	}//end testMessageWithOriginal()
}//end class
