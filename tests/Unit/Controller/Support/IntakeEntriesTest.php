<?php

/**
 * Unit tests for IntakeEntries.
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

use OCA\Dossiq\Controller\Support\IntakeEntries;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\IntakePolicyInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests reading an intake log entry for an intake worker.
 */
final class IntakeEntriesTest extends TestCase {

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
	 * A log that cannot answer finds no entry, and a workable read of it is a 404.
	 *
	 * @return void
	 */
	public function testAFailingLogFindsNothing(): void {
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->method('find')->willThrowException(new RuntimeException('down'));
		$entries = $this->entries(log: $log);

		self::assertNull(actual: $entries->entryOrNull(entryId: 'e-1'));
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $entries->requireWorkable(entryId: 'e-1')->getStatus());
	}//end testAFailingLogFindsNothing()

	/**
	 * The authentication results of an entry are read, missing ones as empty.
	 *
	 * @return void
	 */
	public function testTheResultsOfAnEntryAreRead(): void {
		$entries = $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class));

		self::assertSame(
			expected: ['spf' => 'pass', 'dkim' => '', 'dmarc' => '', 'threading' => ''],
			actual: $entries->resultsOf(entry: ['spfResult' => 'pass'])
		);
		self::assertSame(expected: 'intaker', actual: $entries->callerId());
	}//end testTheResultsOfAnEntryAreRead()
}//end class
