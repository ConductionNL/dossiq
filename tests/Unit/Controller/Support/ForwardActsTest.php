<?php

/**
 * Unit tests for ForwardActs.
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
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests the forward and move acts of an intake log entry.
 */
final class ForwardActsTest extends TestCase {

	/**
	 * The case access guard the entries ask, when a test sets one.
	 *
	 * @var CaseAccessQuestionInterface|null
	 */
	private ?CaseAccessQuestionInterface $caseAccessGuard = null;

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
			caseAccessGuard: $this->caseAccessGuard ?? $this->createMock(originalClassName: CaseAccessQuestionInterface::class),
		);
	}//end entries()

	/**
	 * A forward or a move that did not happen is a 400 and records nothing on the entry.
	 *
	 * @return void
	 */
	public function testAFailedForwardOrMoveRecordsNothing(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->expects($this->never())->method('amend');
		$bounce = $this->createMock(originalClassName: BounceActionInterface::class);
		$bounce->method('bounce')->willReturn(['sent' => false, 'entryId' => '']);
		$move = $this->createMock(originalClassName: MoveActionInterface::class);
		$move->method('move')->willReturn(['moved' => false, 'entryId' => '']);
		$acts = new ForwardActs(entries: $this->entries(log: $log), bounce: $bounce, move: $move);

		$bounced = $acts->bounceEntry(entry: [], forward: ['entryId' => 'e-1', 'address' => 'a@example.org', 'reason' => 'elsewhere']);
		$moved = $acts->moveEntry(entry: [], filing: ['entryId' => 'e-1', 'target' => 'Archief', 'note' => '']);

		self::assertSame(
			expected: [[Http::STATUS_BAD_REQUEST, 'bounce_failed'], [Http::STATUS_BAD_REQUEST, 'move_failed']],
			actual: [[$bounced->getStatus(), $bounced->getData()['message']], [$moved->getStatus(), $moved->getData()['message']]]
		);
	}//end testAFailedForwardOrMoveRecordsNothing()
}//end class
