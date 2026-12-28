<?php

/**
 * TaskChecklistController anonymous and legacy-path tests.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\TaskChecklistController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\InspectionRunServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers what TaskChecklistControllerTest leaves out.
 */
#[CoversClass(\OCA\Dossiq\Controller\TaskChecklistController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ChecklistRunFailure::class)]
class TaskChecklistControllerCoverageTest extends TestCase {

	/**
	 * The inspection runs.
	 *
	 * @var InspectionRunServiceInterface&MockObject
	 */
	private InspectionRunServiceInterface&MockObject $runs;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runs = $this->createMock(originalClassName: InspectionRunServiceInterface::class);
	}//end setUp()

	/**
	 * The controller for a signed-in handler, or an anonymous caller.
	 *
	 * @param boolean              $signedIn Whether a user is signed in.
	 * @param array<string, mixed> $params   The request parameters.
	 *
	 * @return TaskChecklistController
	 */
	private function controller(bool $signedIn, array $params = []): TaskChecklistController {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('inspecteur');
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);
		$guard->method('allowsHandle')->willReturn(true);

		return new TaskChecklistController(
			appName: 'dossiq',
			request: $request,
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			caseAccessGuard: $guard,
			runs: $this->runs,
		);
	}//end controller()

	/**
	 * An anonymous submit is forbidden before anything runs.
	 *
	 * @return void
	 */
	public function testAnonymousSubmitIsForbidden(): void {
		$this->runs->expects($this->never())->method('submit');
		$this->expectException(exception: OCSForbiddenException::class);

		$this->controller(signedIn: false)->submit(id: 'case-1');
	}//end testAnonymousSubmitIsForbidden()

	/**
	 * An anonymous run list is forbidden before anything is read.
	 *
	 * @return void
	 */
	public function testAnonymousRunsAreForbidden(): void {
		$this->runs->expects($this->never())->method('runsForCase');
		$this->expectException(exception: OCSForbiddenException::class);

		$this->controller(signedIn: false)->runs(id: 'case-1');
	}//end testAnonymousRunsAreForbidden()

	/**
	 * The legacy paths answer what submit() and runs() answer.
	 *
	 * @return void
	 */
	public function testLegacyPathsDelegate(): void {
		$this->runs->expects($this->once())->method('submit')
			->with('case-1', 'cl-1', ['checklistId' => 'cl-1'], 'inspecteur')->willReturn(['id' => 'run-1']);
		$this->runs->expects($this->once())->method('runsForCase')->with('case-1', 'inspecteur')->willReturn([['id' => 'run-1']]);
		$controller = $this->controller(signedIn: true, params: ['checklistId' => 'cl-1']);

		$submitted = $controller->submitLegacyPath(id: 'case-1');
		$listed = $controller->runsLegacyPath(id: 'case-1');

		$this->assertSame(expected: [Http::STATUS_CREATED, ['id' => 'run-1']], actual: [$submitted->getStatus(), $submitted->getData()]);
		$this->assertSame(expected: [Http::STATUS_OK, [['id' => 'run-1']]], actual: [$listed->getStatus(), $listed->getData()]);
	}//end testLegacyPathsDelegate()
}//end class
