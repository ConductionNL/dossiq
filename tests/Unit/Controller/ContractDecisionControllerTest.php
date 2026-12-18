<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ContractDecisionController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Contract\ContractDecisionRequester;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The endpoint that asks decidiq for a contract's renewal or termination.
 */
#[CoversClass(ContractDecisionController::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class ContractDecisionControllerTest extends TestCase {

	/**
	 * The requester.
	 *
	 * @var ContractDecisionRequester&MockObject
	 */
	private ContractDecisionRequester&MockObject $requester;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->requester = $this->createMock(ContractDecisionRequester::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * An anonymous caller is 401 and nothing is asked.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsUnauthorized(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->requester->expects($this->never())->method('request');

		$response = $this->controller()->request(id: 'c-1', kind: 'renewal');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'not-signed-in'], $response->getData());
	}//end testAnAnonymousCallerIsUnauthorized()

	/**
	 * A request decidiq took is 201 with the contract and the decision, and is logged.
	 *
	 * @return void
	 */
	public function testATakenRequestIsCreated(): void {
		$this->signIn(uid: 'anna');
		$answer = ['contract' => ['status' => 'renewal-decision'], 'decisionRef' => 'dec-1'];
		$this->requester->expects($this->once())->method('request')
			->with('c-1', 'renewal', 'anna')
			->willReturn($answer);
		$this->logger->expects($this->once())->method('info')->with(
			$this->stringContains('asked decidiq for a decision'),
			['contract' => 'c-1', 'kind' => 'renewal', 'decisionRef' => 'dec-1']
		);

		$response = $this->controller()->request(id: 'c-1', kind: 'renewal');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($answer, $response->getData());
	}//end testATakenRequestIsCreated()

	/**
	 * A refusal answers with its own status and rule.
	 *
	 * @return void
	 */
	public function testARefusalAnswersWithItsStatusAndRule(): void {
		$this->signIn(uid: 'anna');
		$this->requester->method('request')->willThrowException(
			new RefusedException(
				rule: 'contract-decision-not-allowed',
				sentence: 'You may not change this contract.',
				status: RefusedException::STATUS_FORBIDDEN
			)
		);

		$response = $this->controller()->request(id: 'c-1', kind: 'termination');

		$this->assertSame(RefusedException::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('contract-decision-not-allowed', $response->getData()['error']);
	}//end testARefusalAnswersWithItsStatusAndRule()

	/**
	 * Sign a user in.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * The controller over this test's doubles.
	 *
	 * @return ContractDecisionController The controller.
	 */
	private function controller(): ContractDecisionController {
		return new ContractDecisionController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			requester: $this->requester,
			userSession: $this->userSession,
			logger: $this->logger
		);
	}//end controller()
}//end class
