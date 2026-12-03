<?php

/**
 * `GET /api/cases/{caseId}/payment-schedule` answers a reader of the case and
 * refuses anyone else before the schedule is read.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PaymentScheduleController;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\Money\PaymentScheduleOverview;
use OCA\Dossiq\Service\Money\PaymentScheduleRaiser;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-SUB-CASE-01, the read behind the case page's schedule.
 *
 * @covers \OCA\Dossiq\Controller\PaymentScheduleController
 */
class PaymentScheduleControllerTest extends TestCase {

	/** @var PaymentScheduleOverview&MockObject */
	private PaymentScheduleOverview $overview;

	/** @var PaymentScheduleRaiser&MockObject */
	private PaymentScheduleRaiser $raiser;

	/** @var CaseAccessGuard&MockObject */
	private CaseAccessGuard $caseAccess;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	protected function setUp(): void {
		$this->overview   = $this->createMock(originalClassName: PaymentScheduleOverview::class);
		$this->caseAccess = $this->createMock(originalClassName: CaseAccessGuard::class);
		$this->raiser     = $this->createMock(originalClassName: PaymentScheduleRaiser::class);
		$this->session    = $this->createMock(originalClassName: IUserSession::class);
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
	}//end setUp()

	/**
	 * A reader of the case gets the schedule.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheSchedule(): void {
		$schedule = ['instalments' => [['label' => '1e voorschot', 'state' => 'paid']], 'totals' => ['total' => 4800.0]];
		$this->caseAccess->method('hasCaseReadAccess')->with('case-1', $this->anything())->willReturn(true);
		$this->overview->expects($this->once())->method('forCase')->with('case-1', $this->anything())->willReturn($schedule);

		$response = $this->controller()->forCase(caseId: ' case-1 ');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $schedule, actual: $response->getData());
	}//end testAReaderGetsTheSchedule()

	/**
	 * Someone who may not read the case is refused and nothing is read.
	 *
	 * @return void
	 */
	public function testANonReaderIsRefusedBeforeAnythingIsRead(): void {
		$this->caseAccess->method('hasCaseReadAccess')->willReturn(false);
		$this->overview->expects($this->never())->method('forCase');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->forCase(caseId: 'case-1')->getStatus());
	}//end testANonReaderIsRefusedBeforeAnythingIsRead()

	/**
	 * Without a signed-in user the read is refused.
	 *
	 * @return void
	 */
	public function testWithoutAUserTheReadIsRefused(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->overview->expects($this->never())->method('forCase');

		$controller = new PaymentScheduleController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			overview: $this->overview,
			userSession: $session,
			caseAccess: $this->caseAccess,
			raiser: $this->raiser,
		);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->forCase(caseId: 'case-1')->getStatus());
	}//end testWithoutAUserTheReadIsRefused()

	/**
	 * A failing read answers 503 with a sentence.
	 *
	 * @return void
	 */
	public function testAFailingReadAnswersUnavailable(): void {
		$this->caseAccess->method('hasCaseReadAccess')->willReturn(true);
		$this->overview->method('forCase')->willThrowException(new RuntimeException('down'));

		$response = $this->controller()->forCase(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The payment schedule could not be read. Try again later.', actual: $response->getData()['message']);
	}//end testAFailingReadAnswersUnavailable()

	/**
	 * Paying an advance raises the next open instalment and answers it.
	 *
	 * @return void
	 */
	public function testPayingAnAdvanceRaisesTheNextInstalment(): void {
		$raised = [
			'decisionId' => 'd-1', 'instalment' => 2, 'label' => '2e voorschot',
			'amountCents' => 120000, 'plannedOn' => '2026-12-15', 'payableId' => 'pay-2',
		];
		$this->caseAccess->method('hasCaseMutationAccess')->with('case-1', $this->anything())->willReturn(true);
		$this->raiser->expects($this->once())->method('advanceNext')->with('case-1', $this->anything())->willReturn($raised);

		$response = $this->controller()->advance(caseId: ' case-1 ');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: $raised, actual: $response->getData());
	}//end testPayingAnAdvanceRaisesTheNextInstalment()

	/**
	 * Someone who may not change the case pays nothing.
	 *
	 * @return void
	 */
	public function testAnAdvanceIsRefusedToSomeoneWhoMayNotChangeTheCase(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(false);
		$this->raiser->expects($this->never())->method('advanceNext');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->advance(caseId: 'case-1')->getStatus());
	}//end testAnAdvanceIsRefusedToSomeoneWhoMayNotChangeTheCase()

	/**
	 * A case with no open instalment answers 409.
	 *
	 * @return void
	 */
	public function testACaseWithNothingLeftToPayAnswersConflict(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->raiser->method('advanceNext')->willReturn(null);

		$response = $this->controller()->advance(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: 'This case has no instalment left to pay in advance.', actual: $response->getData()['message']);
	}//end testACaseWithNothingLeftToPayAnswersConflict()

	/**
	 * Finance refusing answers 503.
	 *
	 * @return void
	 */
	public function testARefusedAdvanceAnswersUnavailable(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->raiser->method('advanceNext')->willThrowException(new RuntimeException('finance down'));

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $this->controller()->advance(caseId: 'case-1')->getStatus());
	}//end testARefusedAdvanceAnswersUnavailable()

	/**
	 * The controller over the doubles.
	 *
	 * @return PaymentScheduleController
	 */
	private function controller(): PaymentScheduleController {
		return new PaymentScheduleController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			overview: $this->overview,
			userSession: $this->session,
			caseAccess: $this->caseAccess,
			raiser: $this->raiser,
		);
	}//end controller()
}//end class
