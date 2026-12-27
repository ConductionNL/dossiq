<?php

/**
 * PlannedActionController next() coverage tests.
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
 * @spec openspec/specs/task-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PlannedActionController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\PlannedActionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The next planned action of a case, behind the per-case guard.
 */
#[CoversClass(\OCA\Dossiq\Controller\PlannedActionController::class)]
class PlannedActionControllerCoverageTest extends TestCase {

	/**
	 * The planned actions.
	 *
	 * @var PlannedActionServiceInterface&MockObject
	 */
	private PlannedActionServiceInterface $plannedActions;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	/**
	 * The access question.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $guard;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->plannedActions = $this->createMock(originalClassName: PlannedActionServiceInterface::class);
		$this->session        = $this->createMock(originalClassName: IUserSession::class);
		$this->guard          = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return PlannedActionController
	 */
	private function controller(): PlannedActionController {
		return new PlannedActionController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			plannedActions: $this->plannedActions,
			userSession: $this->session,
			caseAccessGuard: $this->guard
		);
	}//end controller()

	/**
	 * Without a user the answer is 401.
	 *
	 * @return void
	 */
	public function testUnauthenticatedGets401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->plannedActions->expects($this->never())->method('nextFor');

		$response = $this->controller()->next(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testUnauthenticatedGets401()

	/**
	 * A user who may not read the case gets 403 and no plan.
	 *
	 * @return void
	 */
	public function testUserWithoutReadAccessGets403(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->guard->expects($this->once())->method('allowsRead')->with('case-1', $user)->willReturn(false);
		$this->plannedActions->expects($this->never())->method('nextFor');

		$response = $this->controller()->next(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authorized'], actual: $response->getData());
	}//end testUserWithoutReadAccessGets403()

	/**
	 * A reader gets the case's next planned action.
	 *
	 * @return void
	 */
	public function testReaderGetsTheNextAction(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->guard->method('allowsRead')->willReturn(true);
		$this->plannedActions->method('nextFor')->with('case-1')->willReturn(['id' => 'pa-1', 'title' => 'Bel aanvrager']);

		$response = $this->controller()->next(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['next' => ['id' => 'pa-1', 'title' => 'Bel aanvrager']], actual: $response->getData());
	}//end testReaderGetsTheNextAction()
}//end class
