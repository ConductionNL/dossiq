<?php

/**
 * Dossiq ConsultationReportControllerTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ConsultationReportController;
use OCA\Dossiq\Kernel\Contracts\AdviceRequestBoardInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationReportsInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The due-soon list, the bottleneck report, the Dashboard board and the department inbox.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */
#[CoversClass(ConsultationReportController::class)]
class ConsultationReportControllerTest extends TestCase {

	/**
	 * The reports.
	 *
	 * @var ConsultationReportsInterface&MockObject
	 */
	private ConsultationReportsInterface&MockObject $reports;

	/**
	 * The access guard.
	 *
	 * @var ConsultationAccessGuardInterface&MockObject
	 */
	private ConsultationAccessGuardInterface&MockObject $guard;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The board.
	 *
	 * @var AdviceRequestBoardInterface&MockObject
	 */
	private AdviceRequestBoardInterface&MockObject $board;

	/**
	 * The reader filter the guard hands out.
	 *
	 * @var callable
	 */
	private $filter;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reports = $this->createMock(ConsultationReportsInterface::class);
		$this->guard   = $this->createMock(ConsultationAccessGuardInterface::class);
		$this->request = $this->createMock(IRequest::class);
		$this->board   = $this->createMock(AdviceRequestBoardInterface::class);
		$this->filter  = static fn (array $row): bool => true;
		$this->guard->method('readableFilter')->willReturn($this->filter);
	}//end setUp()

	/**
	 * A signed-out caller gets the guard's refusal from every action, and nothing is read.
	 *
	 * @return void
	 */
	public function testEveryActionReturnsTheGuardsRefusal(): void {
		$refusal = new JSONResponse(['message' => 'no'], Http::STATUS_UNAUTHORIZED);
		$this->guard->method('requireUser')->willReturn($refusal);
		$this->guard->method('requireCoordinator')->willReturn($refusal);
		$this->reports->expects($this->never())->method('getDueSoonConsultations');
		$this->reports->expects($this->never())->method('getBottlenecks');
		$this->board->expects($this->never())->method('board');
		$this->board->expects($this->never())->method('inbox');

		$controller = $this->controller(user: $this->createMock(IUser::class));
		self::assertSame(expected: $refusal, actual: $controller->dueSoon());
		self::assertSame(expected: $refusal, actual: $controller->bottlenecks());
		self::assertSame(expected: $refusal, actual: $controller->board());
		self::assertSame(expected: $refusal, actual: $controller->inbox());
	}//end testEveryActionReturnsTheGuardsRefusal()

	/**
	 * The due-soon list is read through the reader filter.
	 *
	 * @return void
	 */
	public function testDueSoonReadsThroughTheReaderFilter(): void {
		$this->guard->method('requireUser')->willReturn(null);
		$this->reports->expects($this->once())->method('getDueSoonConsultations')->with($this->filter)
			->willReturn(['results' => [['id' => 'a']], 'warningOffsetDays' => 5]);

		$response = $this->controller(user: null)->dueSoon();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['results' => [['id' => 'a']], 'warningOffsetDays' => 5], actual: $response->getData());
	}//end testDueSoonReadsThroughTheReaderFilter()

	/**
	 * A coordinator reads the bottleneck report.
	 *
	 * @return void
	 */
	public function testACoordinatorReadsTheBottlenecks(): void {
		$this->guard->method('requireCoordinator')->willReturn(null);
		$this->reports->method('getBottlenecks')->willReturn(['threshold' => 0.5, 'windowDays' => 30, 'bodies' => []]);

		self::assertSame(
			expected: ['threshold' => 0.5, 'windowDays' => 30, 'bodies' => []],
			actual: $this->controller(user: null)->bottlenecks()->getData()
		);
	}//end testACoordinatorReadsTheBottlenecks()

	/**
	 * Without a user in the session, or without a board, the board and inbox answer unauthenticated.
	 *
	 * @return void
	 */
	public function testTheBoardAndInboxNeedAUserAndABoard(): void {
		$this->guard->method('requireUser')->willReturn(null);
		$this->board->expects($this->never())->method('board');
		$this->board->expects($this->never())->method('inbox');

		$controllers = [
			$this->controller(user: null),
			new ConsultationReportController(appName: 'dossiq', request: $this->request, reports: $this->reports, accessGuard: $this->guard),
			new ConsultationReportController(
				appName: 'dossiq',
				request: $this->request,
				reports: $this->reports,
				accessGuard: $this->guard,
				userSession: $this->session(user: $this->createMock(IUser::class))
			),
		];
		foreach ($controllers as $controller) {
			foreach ([$controller->board(), $controller->inbox()] as $response) {
				self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
				self::assertSame(expected: ['message' => 'unauthenticated'], actual: $response->getData());
			}
		}
	}//end testTheBoardAndInboxNeedAUserAndABoard()

	/**
	 * The board is asked for the signed-in reader, through the filter, with the coordinator figures when the guard admits a coordinator.
	 *
	 * @return void
	 */
	public function testTheBoardIsAskedForTheReaderAsCoordinator(): void {
		$user = $this->createMock(IUser::class);
		$this->guard->method('requireUser')->willReturn(null);
		$this->guard->method('requireCoordinator')->willReturn(null);
		$this->board->expects($this->once())->method('board')->with($user, $this->filter, true)->willReturn(['open' => 3]);

		self::assertSame(expected: ['open' => 3], actual: $this->controller(user: $user)->board()->getData());
	}//end testTheBoardIsAskedForTheReaderAsCoordinator()

	/**
	 * A reader the coordinator check refuses gets the board without the coordinator figures.
	 *
	 * @return void
	 */
	public function testTheBoardOfAPlainReader(): void {
		$user = $this->createMock(IUser::class);
		$this->guard->method('requireUser')->willReturn(null);
		$this->guard->method('requireCoordinator')->willReturn(new JSONResponse([], Http::STATUS_FORBIDDEN));
		$this->board->expects($this->once())->method('board')->with($user, $this->filter, false)->willReturn(['open' => 1]);

		self::assertSame(expected: ['open' => 1], actual: $this->controller(user: $user)->board()->getData());
	}//end testTheBoardOfAPlainReader()

	/**
	 * The inbox passes search, status, order, page and limit from the request.
	 *
	 * @return void
	 */
	public function testTheInboxPassesTheRequestQuery(): void {
		$user = $this->createMock(IUser::class);
		$this->guard->method('requireUser')->willReturn(null);
		$this->request->method('getParam')->willReturnMap(
			[
				['_order', null, ['subject' => 'desc']],
				['_search', '', 'brand'],
				['status', '', 'open'],
				['_page', 1, '2'],
				['_limit', 20, '50'],
			]
		);
		$this->board->expects($this->once())->method('inbox')->with(
			$user,
			$this->filter,
			[
				'search'         => 'brand',
				'status'         => 'open',
				'orderField'     => 'subject',
				'orderDirection' => 'desc',
				'page'           => 2,
				'limit'          => 50,
			]
		)->willReturn(['total' => 0]);

		self::assertSame(expected: ['total' => 0], actual: $this->controller(user: $user)->inbox()->getData());
	}//end testTheInboxPassesTheRequestQuery()

	/**
	 * Without an order the inbox asks for no field, ascending, on the first page of twenty.
	 *
	 * @return void
	 */
	public function testTheInboxDefaults(): void {
		$user = $this->createMock(IUser::class);
		$this->guard->method('requireUser')->willReturn(null);
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => $default);
		$this->board->expects($this->once())->method('inbox')->with(
			$user,
			$this->filter,
			['search' => '', 'status' => '', 'orderField' => '', 'orderDirection' => 'asc', 'page' => 1, 'limit' => 20]
		)->willReturn([]);

		$this->controller(user: $user)->inbox();
	}//end testTheInboxDefaults()

	/**
	 * The controller under test with a board and a session holding the given user.
	 *
	 * @param IUser|null $user The signed-in user.
	 *
	 * @return ConsultationReportController
	 */
	private function controller(?IUser $user): ConsultationReportController {
		return new ConsultationReportController(
			appName: 'dossiq',
			request: $this->request,
			reports: $this->reports,
			accessGuard: $this->guard,
			userSession: $this->session(user: $user),
			board: $this->board
		);
	}//end controller()

	/**
	 * A session holding the given user.
	 *
	 * @param IUser|null $user The user.
	 *
	 * @return IUserSession
	 */
	private function session(?IUser $user): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()
}//end class
