<?php

/**
 * DsoController status transition coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DsoController;
use OCA\Dossiq\Controller\Support\CooperationRequestActions;
use OCA\Dossiq\Controller\Support\SignedInCaller;
use OCA\Dossiq\Controller\Support\GuardedCaseActions;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A request whose raw body the test sets.
 */
interface DsoTransitionBodyRequest extends IRequest {

	/**
	 * The raw request body.
	 *
	 * @return string
	 */
	public function getContent();
}//end interface

/**
 * A valid status moves a case the user may change, and a case they may not reach is not found.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\SignedInCaller::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\KeepsReadableCaseRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\RequestBodyFields::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\JsonRequestBody::class)]
#[CoversClass(\OCA\Dossiq\Controller\DsoController::class)]
class DsoControllerTransitionCoverageTest extends TestCase {

	/**
	 * The guarded case actions.
	 *
	 * @var GuardedCaseActions&MockObject
	 */
	private GuardedCaseActions $cases;

	/**
	 * The controller for user `anna`, with `{"newStatus":"granted"}` as the body.
	 *
	 * @return DsoController
	 */
	private function controller(): DsoController {
		$request = $this->createMock(originalClassName: DsoTransitionBodyRequest::class);
		$request->method('getContent')->willReturn('{"newStatus":"granted"}');
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->cases = $this->createMock(originalClassName: GuardedCaseActions::class);

		return new DsoController(
			appName: 'dossiq',
			request: $request,
			cases: $this->cases,
			samenwerking: $this->createMock(originalClassName: CooperationRequestActions::class),
			caller: new SignedInCaller(userSession: $session),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * A case the user may change is moved and the transition's answer returned.
	 *
	 * @return void
	 */
	public function testAMutableCaseIsTransitioned(): void {
		$controller = $this->controller();
		$this->cases->method('mutableCase')->willReturn(['id' => 'case-1']);
		$this->cases->expects($this->once())->method('transition')
			->with('case-1', ['newStatus' => 'granted'], 'anna')
			->willReturn(['id' => 'case-1', 'dsoStatus' => 'granted']);

		$response = $controller->transitionStatus(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'case-1', 'dsoStatus' => 'granted'], actual: $response->getData());
	}//end testAMutableCaseIsTransitioned()

	/**
	 * A case the user cannot reach is not found and not transitioned.
	 *
	 * @return void
	 */
	public function testAnUnreachableCaseIsNotFound(): void {
		$controller = $this->controller();
		$this->cases->method('mutableCase')->willReturn(null);
		$this->cases->expects($this->never())->method('transition');

		$response = $controller->transitionStatus(caseId: 'case-9');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Case not found'], actual: $response->getData());
	}//end testAnUnreachableCaseIsNotFound()
}//end class
