<?php

/**
 * GET /api/lhs/recommendations/{id}/violation answers only a reader of the advice's case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ViolationFactsController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Enforcement\ViolationFacts;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Controller\ViolationFactsController::class)]
class ViolationFactsControllerTest extends TestCase {

	/**
	 * The facts reader.
	 *
	 * @var ViolationFacts&MockObject
	 */
	private ViolationFacts&MockObject $facts;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The case access question.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface&MockObject $access;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->facts = $this->createMock(ViolationFacts::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->access = $this->createMock(CaseAccessQuestionInterface::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return ViolationFactsController
	 */
	private function controller(): ViolationFactsController {
		return new ViolationFactsController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			facts: $this->facts,
			userSession: $this->session,
			caseAccess: $this->access,
		);
	}//end controller()

	/**
	 * No user: 401, nothing read.
	 *
	 * @return void
	 */
	public function testWithoutAUserItIsUnauthorised(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->facts->expects($this->never())->method('caseOf');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->show(id: 'adv-1')->getStatus());
	}//end testWithoutAUserItIsUnauthorised()

	/**
	 * Scenario "A reader of another case learns nothing": 404, the facts are never read.
	 *
	 * @return void
	 */
	public function testACaseTheCallerMayNotReadAnswersNotFound(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->facts->method('caseOf')->willReturn('enf');
		$this->access->method('allowsRead')->willReturn(false);
		$this->facts->expects($this->never())->method('forRecommendation');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->show(id: 'adv-1')->getStatus());
	}//end testACaseTheCallerMayNotReadAnswersNotFound()

	/**
	 * An unknown advice answers 404 as well.
	 *
	 * @return void
	 */
	public function testAnUnknownAdviceAnswersNotFound(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->facts->method('caseOf')->willReturn(null);
		$this->access->expects($this->never())->method('allowsRead');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->show(id: 'nope')->getStatus());
	}//end testAnUnknownAdviceAnswersNotFound()

	/**
	 * A reader of the case gets the facts.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheFacts(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('reader');
		$this->session->method('getUser')->willReturn($user);
		$this->facts->method('caseOf')->willReturn('enf');
		$this->access->method('allowsRead')->with('enf', $this->anything())->willReturn(true);
		$this->facts->expects($this->once())->method('forRecommendation')->with('adv-1', 'reader')->willReturn(['remarks' => 'Shed', 'legalisation' => 'pending']);

		$response = $this->controller()->show(id: 'adv-1');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['remarks' => 'Shed', 'legalisation' => 'pending'], $response->getData());
	}//end testAReaderGetsTheFacts()
}//end class
