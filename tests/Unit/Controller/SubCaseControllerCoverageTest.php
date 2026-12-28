<?php

/**
 * SubCaseController list, counts and unlink guard tests.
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
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\SubCaseController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\SubCaseServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The sub-case list is guarded on read, counts take an array of ids, and unlink needs handle access.
 */
#[CoversClass(\OCA\Dossiq\Controller\SubCaseController::class)]
class SubCaseControllerCoverageTest extends TestCase {

	/**
	 * The sub-case service.
	 *
	 * @var SubCaseServiceInterface&MockObject
	 */
	private SubCaseServiceInterface $service;

	/**
	 * The per-case guard.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface $guard;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(originalClassName: SubCaseServiceInterface::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);
	}//end setUp()

	/**
	 * The controller for a signed-in user, or a signed-out one.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return SubCaseController
	 */
	private function controller(bool $signedIn = true): SubCaseController {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new SubCaseController(
			request: $this->request,
			subCaseService: $this->service,
			userSession: $session,
			caseAccessGuard: $this->guard
		);
	}//end controller()

	/**
	 * A readable parent lists its sub-cases.
	 *
	 * @return void
	 */
	public function testAReadableParentListsItsSubCases(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$this->service->expects($this->once())
			->method('listSubCases')
			->with('parent-1')
			->willReturn([['id' => 'child-1']]);

		$response = $this->controller()->list(caseId: 'parent-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => [['id' => 'child-1']]], actual: $response->getData());
	}//end testAReadableParentListsItsSubCases()

	/**
	 * The list is refused when signed out or not allowed to read, and nothing is listed.
	 *
	 * @return void
	 */
	public function testTheListIsRefusedWithoutReadAccess(): void {
		$this->guard->method('allowsRead')->willReturn(false);
		$this->service->expects($this->never())->method('listSubCases');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(signedIn: false)->list(caseId: 'p')->getStatus());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->list(caseId: 'p')->getStatus());
	}//end testTheListIsRefusedWithoutReadAccess()

	/**
	 * Ids given as an array are trimmed and blanks dropped before counting.
	 *
	 * @return void
	 */
	public function testCountsAcceptAnArrayOfIds(): void {
		$this->request->method('getParam')->with('ids', '')->willReturn([' a ', '', 'b']);
		$this->service->expects($this->once())
			->method('getSubCaseCounts')
			->with(['a', 'b'])
			->willReturn(['a' => 2, 'b' => 0]);

		$response = $this->controller()->counts();

		$this->assertSame(expected: ['counts' => ['a' => 2, 'b' => 0]], actual: $response->getData());
	}//end testCountsAcceptAnArrayOfIds()

	/**
	 * Unlinking without handle access is forbidden and unlinks nothing.
	 *
	 * @return void
	 */
	public function testUnlinkWithoutHandleAccessIsForbidden(): void {
		$this->guard->expects($this->once())->method('allowsHandle')->with('parent-1')->willReturn(false);
		$this->service->expects($this->never())->method('unlinkSubCases');

		$response = $this->controller()->unlink(caseId: 'parent-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'forbidden'], actual: $response->getData());
	}//end testUnlinkWithoutHandleAccessIsForbidden()
}//end class
