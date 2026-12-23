<?php

/**
 * The grant accountability routes: a reader of the case reads, a handler of
 * the case acts, and every refusal comes before anything runs.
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

use DomainException;
use InvalidArgumentException;
use OCA\Dossiq\Controller\GrantAccountabilityController;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\Money\GrantAccountabilityActions;
use OCA\Dossiq\Service\Money\GrantAccountabilityOverview;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-SUB-CASE-01, the routes behind the grant cards and header actions.
 *
 * @covers \OCA\Dossiq\Controller\GrantAccountabilityController
 */
class GrantAccountabilityControllerTest extends TestCase {

	/** @var GrantAccountabilityOverview&MockObject */
	private GrantAccountabilityOverview $overview;

	/** @var GrantAccountabilityActions&MockObject */
	private GrantAccountabilityActions $actions;

	/** @var CaseAccessGuard&MockObject */
	private CaseAccessGuard $caseAccess;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	/**
	 * The request body.
	 *
	 * @var array<string, mixed>
	 */
	private array $body = [];

	protected function setUp(): void {
		$this->overview   = $this->createMock(GrantAccountabilityOverview::class);
		$this->actions    = $this->createMock(GrantAccountabilityActions::class);
		$this->caseAccess = $this->createMock(CaseAccessGuard::class);
		$this->session    = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
	}//end setUp()

	/**
	 * A reader who may not change the case reads the grant with every step closed.
	 *
	 * @return void
	 */
	public function testAReaderReadsWithTheStepsClosed(): void {
		$this->caseAccess->method('hasCaseReadAccess')->willReturn(true);
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(false);
		$this->overview->method('forCase')->willReturn(['empty' => false, 'canRecordInterimReport' => true, 'canAssessInterimReport' => true, 'canSettle' => true]);

		$response = $this->controller()->forCase(caseId: ' case-1 ');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['empty' => false, 'canRecordInterimReport' => false, 'canAssessInterimReport' => false, 'canSettle' => false], $response->getData());
	}//end testAReaderReadsWithTheStepsClosed()

	/**
	 * A handler keeps the steps open; an unreadable case is 403 before any read; a failed read is 503.
	 *
	 * @return void
	 */
	public function testReadAccessIsCheckedFirst(): void {
		$this->caseAccess->method('hasCaseReadAccess')->willReturnOnConsecutiveCalls(true, false, true);
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->overview->expects($this->exactly(2))->method('forCase')->willReturnOnConsecutiveCalls(
			['canSettle' => true],
			$this->throwException(new RuntimeException('down'))
		);

		$this->assertSame(['canSettle' => true], $this->controller()->forCase(caseId: 'case-1')->getData());
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->forCase(caseId: 'case-1')->getStatus());
		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller()->forCase(caseId: 'case-1')->getStatus());
	}//end testReadAccessIsCheckedFirst()

	/**
	 * A user who may not change the case is refused every act before it runs.
	 *
	 * @return void
	 */
	public function testActsNeedMutationAccess(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(false);
		$this->actions->expects($this->never())->method($this->anything());
		$this->body = ['periodEnd' => '2026-06-30', 'outcome' => 'approved', 'actualCost' => '35000'];

		$controller = $this->controller();
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->recordInterimReport(caseId: 'case-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->assessInterimReport(caseId: 'case-1')->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->settle(caseId: 'case-1')->getStatus());
	}//end testActsNeedMutationAccess()

	/**
	 * The acts pass the body on and answer their result.
	 *
	 * @return void
	 */
	public function testActsPassTheBodyOn(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->body = ['periodEnd' => '2026-06-30', 'progress' => 'Six held', 'outcome' => 'approved', 'explanation' => 'voldoende', 'approvedAmount' => '12000', 'actualCost' => '35000'];
		$this->actions->expects($this->once())->method('recordInterimReport')->with('case-1', '2026-06-30', 'Six held')->willReturn(['id' => 'report-1']);
		$this->actions->expects($this->once())->method('assessInterimReport')->with('case-1', 'approved', 'voldoende', 12000.0)->willReturn(['status' => 'approved']);
		$this->actions->expects($this->once())->method('settle')->with('case-1', 35000.0)->willReturn(['determination' => [], 'terugvordering' => null]);

		$controller = $this->controller();
		$recorded   = $controller->recordInterimReport(caseId: 'case-1');
		$this->assertSame(Http::STATUS_CREATED, $recorded->getStatus());
		$this->assertSame(['id' => 'report-1'], $recorded->getData());
		$this->assertSame(['status' => 'approved'], $controller->assessInterimReport(caseId: 'case-1')->getData());
		$this->assertSame(Http::STATUS_OK, $controller->settle(caseId: 'case-1')->getStatus());
	}//end testActsPassTheBodyOn()

	/**
	 * Refusals map to 400 and 409, a failed save to 503, and settling without costs to 400.
	 *
	 * @return void
	 */
	public function testRefusalsMapToTheirStatus(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->actions->method('recordInterimReport')->willThrowException(new InvalidArgumentException('Give the last day the report covers.'));
		$this->actions->method('assessInterimReport')->willThrowException(new DomainException('No interim report on this case waits for an assessment.'));
		$this->actions->method('settle')->willThrowException(new OCSBadRequestException('Kon vaststelling niet vaststellen'));

		$controller = $this->controller();
		$recorded   = $controller->recordInterimReport(caseId: 'case-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $recorded->getStatus());
		$this->assertSame(['message' => 'Give the last day the report covers.'], $recorded->getData());
		$this->assertSame(Http::STATUS_CONFLICT, $controller->assessInterimReport(caseId: 'case-1')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->settle(caseId: 'case-1')->getStatus());

		$this->body = ['actualCost' => '35000'];
		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller()->settle(caseId: 'case-1')->getStatus());
	}//end testRefusalsMapToTheirStatus()

	/**
	 * The controller over the mocks, reading the current body.
	 *
	 * @return GrantAccountabilityController
	 */
	private function controller(): GrantAccountabilityController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => $this->body[$key] ?? $default);

		return new GrantAccountabilityController(
			appName: 'dossiq',
			request: $request,
			overview: $this->overview,
			actions: $this->actions,
			userSession: $this->session,
			caseAccess: $this->caseAccess,
		);
	}//end controller()
}//end class
