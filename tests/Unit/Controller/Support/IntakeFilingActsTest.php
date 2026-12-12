<?php

/**
 * Unit tests for IntakeFilingActs.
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
use OCA\Dossiq\Controller\Support\IntakeFilingActs;
use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\IntakePolicyInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests the release, the junk corrections and what refuses a filing by hand.
 */
final class IntakeFilingActsTest extends TestCase {

	/**
	 * The case access guard the entries ask, when a test sets one.
	 *
	 * @var CaseAccessQuestionInterface|null
	 */
	private ?CaseAccessQuestionInterface $caseAccessGuard = null;

	/**
	 * Log entries over a log double, with a caller "intaker" who holds the intake role.
	 *
	 * @param IntakeLogInterface $log    The log.
	 * @param bool               $mayRun Whether the caller holds the intake role.
	 *
	 * @return IntakeEntries
	 */
	private function entries(IntakeLogInterface $log, bool $mayRun = true): IntakeEntries {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('intaker');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createMock(originalClassName: IntakePolicyInterface::class);
		$policy->method('mayRunIntake')->willReturn($mayRun);

		return new IntakeEntries(
			log: $log,
			roleGate: new IntakeRoleGate(userSession: $session, policy: $policy),
			userSession: $session,
			caseAccessGuard: $this->caseAccessGuard ?? $this->createMock(originalClassName: CaseAccessQuestionInterface::class),
		);
	}//end entries()

	/**
	 * Only a quarantined message is released, and a message corrected to junk is quarantined by its corrector.
	 *
	 * @return void
	 */
	public function testOnlyQuarantineReleasesAndJunkIsQuarantined(): void {
		$changes = [];
		$log = $this->createMock(originalClassName: IntakeLogInterface::class);
		$log->method('amend')->willReturnCallback(
			static function (string $entryId, array $change) use (&$changes): bool {
				$changes[] = $change;
				return true;
			}
		);
		$intake = $this->createMock(originalClassName: InboundMailIntakeInterface::class);
		$intake->expects($this->never())->method('fileOnCase');
		$acts = new IntakeFilingActs(entries: $this->entries(log: $log), intake: $intake, time: $this->createMock(originalClassName: ITimeFactory::class));

		self::assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $acts->release(entryId: 'e-1', entry: ['outcome' => IntakeLogInterface::OUTCOME_CASE])->getStatus()
		);
		self::assertSame(expected: ['junk' => true], actual: $acts->markJunk(entryId: 'e-1')->getData());
		self::assertSame(
			expected: [['outcome' => IntakeLogInterface::OUTCOME_QUARANTINED, 'junkRule' => 'corrected-by-intaker', 'reason' => 'Marked as junk by hand.']],
			actual: $changes
		);
	}//end testOnlyQuarantineReleasesAndJunkIsQuarantined()

	/**
	 * A filing needs a case and a reason, and a case the caller may not read is a 403.
	 *
	 * @return void
	 */
	public function testAFilingNeedsACaseAReasonAndReadAccess(): void {
		$this->caseAccessGuard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->caseAccessGuard->method('allowsRead')->willReturn(false);
		$acts = new IntakeFilingActs(
			entries: $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class)),
			intake: $this->createMock(originalClassName: InboundMailIntakeInterface::class),
			time: $this->createMock(originalClassName: ITimeFactory::class),
		);

		self::assertSame(expected: ['message' => 'case_required'], actual: $acts->requireFiling(caseId: ' ', reason: 'r')?->getData());
		self::assertSame(expected: ['message' => 'reason_required'], actual: $acts->requireFiling(caseId: 'c-1', reason: '')?->getData());
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $acts->requireFiling(caseId: 'c-1', reason: 'r')?->getStatus());
	}//end testAFilingNeedsACaseAReasonAndReadAccess()

	/**
	 * A caller without the intake role is refused before the case or the reason is looked at.
	 *
	 * @return void
	 */
	public function testAFilingNeedsTheIntakeRoleFirst(): void {
		$this->caseAccessGuard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->caseAccessGuard->expects($this->never())->method('allowsRead');
		$acts = new IntakeFilingActs(
			entries: $this->entries(log: $this->createMock(originalClassName: IntakeLogInterface::class), mayRun: false),
			intake: $this->createMock(originalClassName: InboundMailIntakeInterface::class),
			time: $this->createMock(originalClassName: ITimeFactory::class),
		);

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $acts->requireFiling(caseId: '', reason: '')?->getStatus());
	}//end testAFilingNeedsTheIntakeRoleFirst()
}//end class
