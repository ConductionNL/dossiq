<?php

/**
 * Unit tests for ManualFilingActs.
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
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\CaseReadRefusal;
use OCA\Dossiq\Controller\Support\IntakeEntries;
use OCA\Dossiq\Controller\Support\IntakeRoleGate;
use OCA\Dossiq\Controller\Support\ManualFilingActs;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\IntakePolicyInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests what refuses a filing by hand.
 */
final class ManualFilingActsTest extends TestCase {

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

		return new IntakeEntries(log: $log, roleGate: new IntakeRoleGate(userSession: $session, policy: $policy));
	}//end entries()

	/**
	 * A filing needs a case and a reason, and a case the caller may not read is a 403.
	 *
	 * @return void
	 */
	public function testAFilingNeedsACaseAReasonAndReadAccess(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$guard->method('hasCaseReadAccess')->willReturn(false);
		$acts = new ManualFilingActs(
			entries: $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class)),
			intake: $this->createMock(originalClassName: InboundMailIntakeInterface::class),
			time: $this->createMock(originalClassName: ITimeFactory::class),
			caseRead: new CaseReadRefusal(userSession: $session, caseAccessGuard: $guard),
		);

		self::assertSame(expected: ['message' => 'case_required'], actual: $acts->requireFiling(caseId: ' ', reason: 'r')?->getData());
		self::assertSame(expected: ['message' => 'reason_required'], actual: $acts->requireFiling(caseId: 'c-1', reason: '')?->getData());
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $acts->requireFiling(caseId: 'c-1', reason: 'r')?->getStatus());
	}//end testAFilingNeedsACaseAReasonAndReadAccess()
}//end class
