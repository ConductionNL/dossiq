<?php

/**
 * CaseRelatedFactsController Test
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseRelatedFactsController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\CaseRelatedFacts;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The session check, the read guard, the answer and the failure.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseRelatedFactsController::class)]
final class CaseRelatedFactsControllerTest extends TestCase {
	/**
	 * The session double.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The guard double.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface&MockObject $guard;

	/**
	 * The service double.
	 *
	 * @var CaseRelatedFacts&MockObject
	 */
	private CaseRelatedFacts&MockObject $service;

	/**
	 * The logger double.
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
		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->service = $this->createMock(originalClassName: CaseRelatedFacts::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return CaseRelatedFactsController
	 */
	private function controller(): CaseRelatedFactsController {
		return new CaseRelatedFactsController(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $this->session,
			guard: $this->guard,
			facts: $this->service,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * A signed-in user.
	 *
	 * @return IUser
	 */
	private function signedIn(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->session->method('getUser')->willReturn($user);

		return $user;
	}//end signedIn()

	/**
	 * Nobody signed in answers 401 and asks the guard nothing.
	 *
	 * @return void
	 */
	public function testNoSessionAnswers401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->guard->expects($this->never())->method('allowsRead');
		$this->service->expects($this->never())->method('describe');

		$response = $this->controller()->index(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'unauthenticated'], actual: $response->getData());
	}//end testNoSessionAnswers401()

	/**
	 * A user who may not read the case answers 403 and reads nothing.
	 *
	 * @return void
	 */
	public function testANonReaderAnswers403(): void {
		$user = $this->signedIn();
		$this->guard->expects($this->once())->method('allowsRead')->with(caseId: 'case-1', user: $user)->willReturn(false);
		$this->service->expects($this->never())->method('describe');

		$response = $this->controller()->index(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['ok' => false, 'reason' => 'access_denied'], actual: $response->getData());
	}//end testANonReaderAnswers403()

	/**
	 * A reader gets what the service describes for the case.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheDescription(): void {
		$this->signedIn();
		$this->guard->method('allowsRead')->willReturn(true);
		$this->service->expects($this->once())->method('describe')->with(caseId: 'case-1')->willReturn([['label' => 'Klacht', 'value' => 'x']]);

		$response = $this->controller()->index(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => [['label' => 'Klacht', 'value' => 'x']]], actual: $response->getData());
	}//end testAReaderGetsTheDescription()

	/**
	 * A failing service answers 503 with a static reason, and logs the case.
	 *
	 * @return void
	 */
	public function testAFailingServiceAnswers503(): void {
		$this->signedIn();
		$this->guard->method('allowsRead')->willReturn(true);
		$this->service->method('describe')->willThrowException(new RuntimeException('db-01 down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'CaseRelatedFacts: the facts could not be read',
			['caseId' => 'case-1', 'exception' => 'db-01 down'],
		);

		$response = $this->controller()->index(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['ok' => false, 'reason' => 'facts_unavailable'], actual: $response->getData());
	}//end testAFailingServiceAnswers503()
}//end class
