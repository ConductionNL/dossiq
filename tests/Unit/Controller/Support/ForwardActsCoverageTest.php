<?php

/**
 * Coverage of ForwardActs: a forward and a move that happened are recorded on their entry.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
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
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ForwardActs;
use OCA\Dossiq\Controller\Support\IntakeEntries;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Kernel\Contracts\BounceActionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\IntakePolicyInterface;
use OCA\Dossiq\Kernel\Contracts\MoveActionInterface;
use OCA\Dossiq\Service\Email\InboundMessage;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A sent forward and a confirmed move are logged on the entry with who did it.
 *
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\ForwardActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeEntries::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\IntakeRoleGate::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessage::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\InboundMessageRow::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\MailAddress::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SessionUid::class)]
final class ForwardActsCoverageTest extends TestCase {

	/**
	 * The entry the acts work on.
	 *
	 * @var array<string, mixed>
	 */
	private const ENTRY = [
		'accountId' => 3,
		'mailbox' => 'INBOX',
		'uid' => 42,
		'subject' => 'Vraag',
		'spfResult' => 'pass',
		'dkimResult' => 'fail',
		'dmarcResult' => 'none',
		'threadingResult' => 'new',
	];

	/**
	 * The results the entry recorded.
	 *
	 * @var array<string, string>
	 */
	private const RESULTS = ['spf' => 'pass', 'dkim' => 'fail', 'dmarc' => 'none', 'threading' => 'new'];

	/**
	 * A sent forward records the bare address, the caller and the reason, and answers the bounce's entry.
	 *
	 * @return void
	 */
	public function testASentForwardIsRecordedOnTheEntry(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->once())->method('amend')->with(
			'e-1',
			[
				'outcome' => IntakeLogInterface::OUTCOME_FORWARDED,
				'forwardedTo' => 'clerk@example.org',
				'forwardedBy' => 'intaker',
				'forwardedReason' => 'elsewhere',
			]
		)->willReturn(true);
		$bounce = $this->createMock(originalClassName: BounceActionInterface::class);
		$bounce->expects($this->once())->method('bounce')->with(
			$this->isInstanceOf(InboundMessage::class),
			'Clerk <Clerk@Example.org>',
			'elsewhere',
			'intaker',
			self::RESULTS
		)->willReturn(['sent' => true, 'entryId' => 'e-2']);
		$acts = new ForwardActs(
			entries: $this->entries(log: $log),
			bounce: $bounce,
			move: $this->createMock(originalClassName: MoveActionInterface::class)
		);

		$response = $acts->bounceEntry(
			entry: self::ENTRY,
			forward: ['entryId' => 'e-1', 'address' => 'Clerk <Clerk@Example.org>', 'reason' => 'elsewhere']
		);

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['sent' => true, 'entryId' => 'e-2'], actual: $response->getData());
	}//end testASentForwardIsRecordedOnTheEntry()

	/**
	 * A confirmed move records the folder and the caller, and answers the move's entry.
	 *
	 * @return void
	 */
	public function testAConfirmedMoveIsRecordedOnTheEntry(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->once())->method('amend')->with(
			'e-1',
			[
				'outcome' => IntakeLogInterface::OUTCOME_MOVED,
				'movedTo' => 'Archief',
				'movedBy' => 'intaker',
			]
		)->willReturn(true);
		$move = $this->createMock(originalClassName: MoveActionInterface::class);
		$move->expects($this->once())->method('move')->with(
			$this->isInstanceOf(InboundMessage::class),
			'Archief',
			'done',
			'intaker',
			self::RESULTS
		)->willReturn(['moved' => true, 'entryId' => 'e-3']);
		$acts = new ForwardActs(
			entries: $this->entries(log: $log),
			bounce: $this->createMock(originalClassName: BounceActionInterface::class),
			move: $move
		);

		$response = $acts->moveEntry(entry: self::ENTRY, filing: ['entryId' => 'e-1', 'target' => 'Archief', 'note' => 'done']);

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['moved' => true, 'entryId' => 'e-3'], actual: $response->getData());
	}//end testAConfirmedMoveIsRecordedOnTheEntry()

	/**
	 * Log entries over a log double, with a caller "intaker" who holds the intake role.
	 *
	 * @param IntakeLogInterface $log The log.
	 *
	 * @return IntakeEntries
	 */
	private function entries(IntakeLogInterface $log): IntakeEntries {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('intaker');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createMock(originalClassName: IntakePolicyInterface::class);
		$policy->method('mayRunIntake')->willReturn(true);

		return new IntakeEntries(
			log: $log,
			roleGate: new IntakeRoleGate(userSession: $session, policy: $policy),
			userSession: $session,
			caseAccessGuard: $this->createMock(originalClassName: CaseAccessQuestionInterface::class),
		);
	}//end entries()
}//end class
