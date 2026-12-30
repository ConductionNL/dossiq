<?php

/**
 * `GET /api/cases/{caseId}/settlements` answers a reader of the case and
 * refuses anyone else before the settlements are read.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-page/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\SettlementController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Money\SettlementOverview;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The read behind the case page's settlement card.
 */
#[CoversClass(\OCA\Dossiq\Controller\SettlementController::class)]
class SettlementControllerTest extends TestCase {

	/** @var SettlementOverview&MockObject */
	private SettlementOverview $overview;

	/** @var CaseAccessQuestionInterface&MockObject */
	private CaseAccessQuestionInterface $caseAccess;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	protected function setUp(): void {
		$this->overview   = $this->createMock(SettlementOverview::class);
		$this->caseAccess = $this->createMock(CaseAccessQuestionInterface::class);
		$this->session    = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
	}//end setUp()

	/**
	 * A reader of the case gets the settlements.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheSettlements(): void {
		$settlements = ['empty' => false, 'settlements' => [['id' => 'settlement-1', 'status' => 'determined']]];
		$this->caseAccess->method('allowsRead')->with('case-1', $this->anything())->willReturn(true);
		$this->overview->expects($this->once())->method('forCase')->with('case-1')->willReturn($settlements);

		$response = $this->controller()->forCase(caseId: ' case-1 ');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($settlements, $response->getData());
	}//end testAReaderGetsTheSettlements()

	/**
	 * Someone who may not read the case is refused and nothing is read.
	 *
	 * @return void
	 */
	public function testANonReaderIsRefusedBeforeAnythingIsRead(): void {
		$this->caseAccess->method('allowsRead')->willReturn(false);
		$this->overview->expects($this->never())->method('forCase');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->forCase(caseId: 'case-1')->getStatus());
	}//end testANonReaderIsRefusedBeforeAnythingIsRead()

	/**
	 * Without a signed-in user the read is refused.
	 *
	 * @return void
	 */
	public function testWithoutAUserTheReadIsRefused(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->overview->expects($this->never())->method('forCase');

		$controller = new SettlementController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			overview: $this->overview,
			userSession: $session,
			caseAccess: $this->caseAccess,
		);

		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->forCase(caseId: 'case-1')->getStatus());
	}//end testWithoutAUserTheReadIsRefused()

	/**
	 * A failing read answers 503 with a sentence.
	 *
	 * @return void
	 */
	public function testAFailingReadAnswersUnavailable(): void {
		$this->caseAccess->method('allowsRead')->willReturn(true);
		$this->overview->method('forCase')->willThrowException(new RuntimeException('down'));

		$response = $this->controller()->forCase(caseId: 'case-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame('The settlement could not be read. Try again later.', $response->getData()['message']);
	}//end testAFailingReadAnswersUnavailable()

	/**
	 * A reader of the case gets its grant chain; anyone else is refused before it is read.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheGrantChainAndANonReaderIsRefused(): void {
		$chain = ['empty' => false, 'executions' => [['id' => 'execution-1', 'interimReports' => [], 'settlements' => []]]];
		$this->caseAccess->method('allowsRead')->willReturnCallback(
			fn (string $caseId): bool => $caseId === 'case-1'
		);
		$this->overview->expects($this->once())->method('chainForCase')->with('case-1')->willReturn($chain);

		$response = $this->controller()->grantChain(caseId: ' case-1 ');
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $chain, actual: $response->getData());

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->grantChain(caseId: 'case-2')->getStatus());
	}//end testAReaderGetsTheGrantChainAndANonReaderIsRefused()

	/**
	 * A failing read of the grant chain answers unavailable with its own sentence.
	 *
	 * @return void
	 */
	public function testAFailingGrantChainReadAnswersUnavailable(): void {
		$this->caseAccess->method('allowsRead')->willReturn(true);
		$this->overview->method('chainForCase')->willThrowException(new RuntimeException('down'));

		$response = $this->controller()->grantChain(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The grants of this case could not be read. Try again later.', actual: $response->getData()['message']);
	}//end testAFailingGrantChainReadAnswersUnavailable()

	/**
	 * A reader of the case gets its interim reports and recoveries; anyone
	 * else is refused before they are read, and a failing read answers
	 * unavailable with its own sentence.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	public function testAReaderGetsTheGrantAccountabilityAndANonReaderIsRefused(): void {
		$accountability = ['empty' => false, 'interimReports' => [['id' => 'report-1']], 'recoveries' => []];
		$this->caseAccess->method('allowsRead')->willReturnCallback(
			fn (string $caseId): bool => $caseId !== 'case-2'
		);
		$this->overview->method('accountabilityForCase')->willReturnCallback(
			function (string $caseId) use ($accountability): array {
				if ($caseId === 'case-down') {
					throw new RuntimeException('down');
				}

				$this->assertSame(expected: 'case-1', actual: $caseId);
				return $accountability;
			}
		);

		$response = $this->controller()->accountability(caseId: ' case-1 ');
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $accountability, actual: $response->getData());

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->accountability(caseId: 'case-2')->getStatus());

		$failed = $this->controller()->accountability(caseId: 'case-down');
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $failed->getStatus());
		$this->assertSame(expected: 'The accountability of this grant could not be read. Try again later.', actual: $failed->getData()['message']);
	}//end testAReaderGetsTheGrantAccountabilityAndANonReaderIsRefused()

	/**
	 * The controller over the doubles.
	 *
	 * @return SettlementController
	 */
	private function controller(): SettlementController {
		return new SettlementController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			overview: $this->overview,
			userSession: $this->session,
			caseAccess: $this->caseAccess,
		);
	}//end controller()
}//end class
