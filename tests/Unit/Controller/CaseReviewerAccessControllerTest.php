<?php

/**
 * Case Reviewer Access Controller Test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-existing-records-are-reconciled-by-an-administrator-req-cra-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseReviewerAccessController;
use OCA\Dossiq\Service\Access\CaseRecordGrantsBackfill;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Controller\CaseReviewerAccessController::class)]
class CaseReviewerAccessControllerTest extends TestCase {

	private CaseRecordGrantsBackfill&MockObject $backfill;

	/**
	 * The controller, signed in as the user.
	 *
	 * @param string $uid The caller.
	 *
	 * @return CaseReviewerAccessController
	 */
	private function controller(string $uid): CaseReviewerAccessController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $id): bool => $id === 'admin');

		return new CaseReviewerAccessController(request: $this->createMock(IRequest::class), backfill: $this->backfill, userSession: $session, groupManager: $groups);
	}//end controller()

	protected function setUp(): void {
		$this->backfill = $this->createMock(CaseRecordGrantsBackfill::class);
	}//end setUp()

	public function testANonAdminIsRefusedAndNothingRuns(): void {
		$this->backfill->expects($this->never())->method('run');

		$response = $this->controller(uid: 'coordinator')->reconcile();

		self::assertSame(403, $response->getStatus());
		self::assertSame(['error' => 'administrator-only'], $response->getData());
	}//end testANonAdminIsRefusedAndNothingRuns()

	public function testItAnswersTheSummedCounts(): void {
		$sum = ['status' => 'reconciled', 'actor' => 'admin', 'cases' => 2, 'granted' => 5, 'revoked' => 0, 'refused' => 0, 'failed' => [], 'unfinished' => []];
		$this->backfill->method('runAsCaller')->willReturn($sum);

		$response = $this->controller(uid: 'admin')->reconcile();

		self::assertSame(200, $response->getStatus());
		self::assertSame($sum, $response->getData());
	}//end testItAnswersTheSummedCounts()

	public function testAWalkThatDidNotFinishSaysSo(): void {
		$sum = ['status' => 'incomplete', 'actor' => 'admin', 'cases' => 3, 'granted' => 4, 'revoked' => 0, 'refused' => 1, 'failed' => ['case-2'], 'unfinished' => []];
		$this->backfill->method('runAsCaller')->willReturn($sum);

		$data = $this->controller(uid: 'admin')->reconcile()->getData();

		self::assertSame('incomplete', $data['status']);
		self::assertSame(['case-2'], $data['failed']);
	}//end testAWalkThatDidNotFinishSaysSo()

	public function testUnavailableIsNotASuccess(): void {
		$this->backfill->method('runAsCaller')->willReturn(['status' => 'unavailable', 'cases' => 0, 'granted' => 0, 'revoked' => 0, 'refused' => 0, 'failed' => []]);

		self::assertSame(503, $this->controller(uid: 'admin')->reconcile()->getStatus());
	}//end testUnavailableIsNotASuccess()
}//end class
