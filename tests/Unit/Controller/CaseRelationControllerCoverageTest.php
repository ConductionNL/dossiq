<?php

/**
 * CaseRelationController anonymous, planned and removal-refusal tests.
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

use OCA\Dossiq\Controller\CaseRelationController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFlowActionsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationDetailsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RelatedCaseStarterInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers what CaseRelationControllerTest leaves out.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseRelationController::class)]
class CaseRelationControllerCoverageTest extends TestCase {

	/**
	 * The relation service.
	 *
	 * @var CaseRelationServiceInterface&MockObject
	 */
	private CaseRelationServiceInterface&MockObject $relations;

	/**
	 * The relation details.
	 *
	 * @var CaseRelationDetailsInterface&MockObject
	 */
	private CaseRelationDetailsInterface&MockObject $details;

	/**
	 * The flow actions.
	 *
	 * @var CaseFlowActionsInterface&MockObject
	 */
	private CaseFlowActionsInterface&MockObject $flows;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->relations = $this->createMock(originalClassName: CaseRelationServiceInterface::class);
		$this->details = $this->createMock(originalClassName: CaseRelationDetailsInterface::class);
		$this->flows = $this->createMock(originalClassName: CaseFlowActionsInterface::class);
	}//end setUp()

	/**
	 * The controller for a caller who may read every case.
	 *
	 * @param boolean              $signedIn Whether a user is signed in.
	 * @param array<string, mixed> $params   The request parameters.
	 *
	 * @return CaseRelationController
	 */
	private function controller(bool $signedIn = true, array $params = []): CaseRelationController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);

		return new CaseRelationController(
			request: $request,
			caseRelationService: $this->relations,
			userSession: $session,
			caseAccessGuard: $guard,
			caseRelationDetails: $this->details,
			flowActions: $this->flows,
			starter: $this->createMock(originalClassName: RelatedCaseStarterInterface::class),
		);
	}//end controller()

	/**
	 * Anonymous list and destroy calls answer 401 without touching relations.
	 *
	 * @return void
	 */
	public function testAnonymousCallsAreUnauthorized(): void {
		$this->relations->expects($this->never())->method('listRelations');
		$this->relations->expects($this->never())->method('removeRelation');
		$controller = $this->controller(signedIn: false);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->list(caseId: 'c1')->getStatus());
		$this->assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $controller->destroy(caseId: 'c1', targetId: 'c2', natureRelationship: 'vervolg')->getStatus()
		);
	}//end testAnonymousCallsAreUnauthorized()

	/**
	 * Planned flows that cannot be read add nothing to the list.
	 *
	 * @return void
	 */
	public function testUnreadablePlannedFlowsAddNothing(): void {
		$this->details->method('describe')->willReturn([['id' => 'r1']]);
		$this->flows->method('planned')->with('c1')->willThrowException(new RuntimeException('engine down'));
		$this->details->expects($this->once())->method('plannedRows')->with([])->willReturn([]);

		$response = $this->controller(params: ['planned' => '1'])->list(caseId: 'c1');

		$this->assertSame(expected: ['results' => [['id' => 'r1']]], actual: $response->getData());
	}//end testUnreadablePlannedFlowsAddNothing()

	/**
	 * Notes reach the service as a string.
	 *
	 * @return void
	 */
	public function testNotesArePassedAsText(): void {
		$this->relations->expects($this->once())->method('addRelation')
			->with('c1', 'c2', 'vervolg', '42')
			->willReturn(['ok' => true]);

		$response = $this->controller(params: ['targetId' => 'c2', 'aardRelatie' => 'vervolg', 'notes' => 42])->create(caseId: 'c1');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
	}//end testNotesArePassedAsText()

	/**
	 * A refused removal answers the status of its reason, or 400 for an unknown one.
	 *
	 * @return void
	 */
	public function testARefusedRemovalAnswersItsReasonStatus(): void {
		$this->relations->method('removeRelation')->willReturnOnConsecutiveCalls(
			['ok' => false, 'reason' => 'case_not_found'],
			['ok' => false, 'reason' => 'something_else']
		);
		$controller = $this->controller();

		$notFound = $controller->destroy(caseId: 'c1', targetId: 'c2', natureRelationship: 'vervolg');
		$unknown = $controller->destroy(caseId: 'c1', targetId: 'c2', natureRelationship: 'vervolg');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $notFound->getStatus());
		$this->assertSame(expected: ['ok' => false, 'reason' => 'case_not_found'], actual: $notFound->getData());
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $unknown->getStatus());
	}//end testARefusedRemovalAnswersItsReasonStatus()
}//end class
