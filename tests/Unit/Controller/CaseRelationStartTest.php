<?php

/**
 * Tests for CaseRelationController::start(), the escalation to a case of another type.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseRelationController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFlowActionsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationDetailsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RelatedCaseStarterInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Escalating a case: a write on the case it starts from, refused before anything is written.
 */
class CaseRelationStartTest extends TestCase {

	private RelatedCaseStarterInterface&MockObject $starter;

	private CaseAccessGuardInterface&MockObject $guard;

	private ?IUser $user;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->starter = $this->createMock(RelatedCaseStarterInterface::class);
		$this->guard = $this->createMock(CaseAccessGuardInterface::class);
		$this->user = $this->createMock(IUser::class);
	}//end setUp()

	/**
	 * The controller, with the request answering caseType and title.
	 *
	 * @return CaseRelationController The controller under test.
	 */
	private function controller(): CaseRelationController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ([
				'caseType' => 'type-onderzoek',
				'title' => 'Intern onderzoek',
			][$key] ?? $default)
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user);

		return new CaseRelationController(
			request: $request,
			caseRelationService: $this->createMock(CaseRelationServiceInterface::class),
			userSession: $session,
			caseAccessGuard: $this->guard,
			caseRelationDetails: $this->createMock(CaseRelationDetailsInterface::class),
			flowActions: $this->createMock(CaseFlowActionsInterface::class),
			starter: $this->starter,
		);
	}//end controller()

	/**
	 * A reader who may not change the case cannot escalate it, and nothing is written.
	 *
	 * @return void
	 */
	public function testOnlyACallerWhoMayChangeTheCaseEscalatesIt(): void {
		$this->guard->method('hasCaseReadAccess')->willReturn(true);
		$this->guard->method('hasCaseMutationAccess')->willReturn(false);
		$this->starter->expects($this->never())->method('start');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->start(caseId: 'case-1')->getStatus());
	}//end testOnlyACallerWhoMayChangeTheCaseEscalatesIt()

	/**
	 * Without a session the answer is 401.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheAnswerIsUnauthorised(): void {
		$this->user = null;
		$this->starter->expects($this->never())->method('start');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->start(caseId: 'case-1')->getStatus());
	}//end testWithoutASessionTheAnswerIsUnauthorised()

	/**
	 * The chosen type and title reach the starter, and the new case is answered with 201.
	 *
	 * @return void
	 */
	public function testTheNewCaseIsAnswered(): void {
		$this->guard->method('hasCaseMutationAccess')->willReturn(true);
		$this->starter->expects($this->once())->method('start')
			->with('case-1', 'type-onderzoek', 'Intern onderzoek')
			->willReturn(['id' => 'case-9', 'linked' => true]);

		$response = $this->controller()->start(caseId: 'case-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['id' => 'case-9', 'linked' => true], $response->getData());
	}//end testTheNewCaseIsAnswered()

	/**
	 * An unknown case type is a 404 naming its reason.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseTypeIsNotFound(): void {
		$this->guard->method('hasCaseMutationAccess')->willReturn(true);
		$this->starter->method('start')->willThrowException(new RuntimeException('case_type_not_found'));

		$response = $this->controller()->start(caseId: 'case-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('case_type_not_found', $response->getData()['reason']);
	}//end testAnUnknownCaseTypeIsNotFound()
}//end class
