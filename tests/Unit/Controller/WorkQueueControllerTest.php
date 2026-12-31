<?php

/**
 * WorkQueueController Unit Tests
 *
 * Tests for the Dossiq WorkQueueController exposing the intelligent
 * work-queue endpoints (personal queue + coordinator workload).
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
 *
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\Support\WorkloadScope;
use OCA\Dossiq\Controller\WorkQueueController;
use OCA\Dossiq\Service\Substitution\CoveredWork;
use OCA\Dossiq\Service\Team\PrimaryTeamService;
use OCA\Dossiq\Service\WorkQueueService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Controller\WorkQueueController::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\WorkloadScope::class)]
class WorkQueueControllerTest extends TestCase {

	/**
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * @var IUserSession|MockObject
	 */
	private IUserSession $userSession;

	/**
	 * @var IGroupManager|MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * @var WorkQueueService|MockObject
	 */
	private WorkQueueService $workQueueService;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @var IUserManager|MockObject
	 */
	private IUserManager $userManager;

	/**
	 * @var CoveredWork|MockObject
	 */
	private CoveredWork $coveredWork;

	/**
	 * @var PrimaryTeamService|MockObject
	 */
	private PrimaryTeamService $teams;

	private WorkQueueController $controller;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->workQueueService = $this->createMock(WorkQueueService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->coveredWork = $this->createMock(CoveredWork::class);
		$this->teams = $this->createMock(PrimaryTeamService::class);

		$this->controller = new WorkQueueController(
			$this->request,
			$this->userSession,
			$this->workQueueService,
			$this->logger,
			$this->coveredWork,
			new WorkloadScope(
				groupManager: $this->groupManager,
				userManager: $this->userManager,
				teams: $this->teams,
				logger: $this->logger,
			),
		);
	}//end setUp()

	/**
	 * @param string $uid The user id.
	 *
	 * @return IUser|MockObject
	 */
	private function mockUser(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end mockUser()

	/**
	 * @return void
	 */
	public function testIndexReturns401WhenNotAuthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->index();

		self::assertSame(401, $response->getStatus());
		self::assertArrayHasKey('error', $response->getData());
	}//end testIndexReturns401WhenNotAuthenticated()

	/**
	 * Asked for covered work, the queue takes the cases the caller covers and counts them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
	 */
	public function testIndexWithCoveringAddsTheCoveredCases(): void {
		$user = $this->mockUser('pieter');
		$this->userSession->method('getUser')->willReturn($user);

		$covered = [['id' => 'cov-1', 'coveredFor' => ['absentee' => 'anouk', 'name' => 'Anouk Bakker', 'until' => '']]];
		$this->coveredWork->expects($this->once())->method('casesFor')->with($user)->willReturn($covered);
		$queue = [
			['id' => 'cov-1', 'itemType' => 'case', 'coveredFor' => $covered[0]['coveredFor']],
			['id' => 'own-1', 'itemType' => 'case', 'coveredFor' => null],
		];
		$this->workQueueService->expects($this->once())
			->method('computeQueue')
			->with('pieter', null, $covered)
			->willReturn($queue);

		$data = $this->controller->index(covering: '1')->getData();

		self::assertSame($queue, $data['items']);
		self::assertSame(1, $data['coveredCount']);
	}//end testIndexWithCoveringAddsTheCoveredCases()

	/**
	 * Without the toggle nobody else's work is read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
	 */
	public function testIndexWithoutCoveringReadsNoCoveredWork(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser('pieter'));
		$this->coveredWork->expects($this->never())->method('casesFor');
		$this->workQueueService->method('computeQueue')->with('pieter', null, [])->willReturn([]);

		self::assertSame(0, $this->controller->index()->getData()['coveredCount']);
	}//end testIndexWithoutCoveringReadsNoCoveredWork()

	/**
	 * @return void
	 */
	public function testIndexReturnsScopedQueueForAuthenticatedUser(): void {
		$user = $this->mockUser('jan');
		$this->userSession->method('getUser')->willReturn($user);

		$fixture = [['id' => 'case-1', 'itemType' => 'case', 'deadlineTier' => 'overdue', 'score' => 1005.0]];
		$this->workQueueService->expects($this->once())
			->method('computeQueue')
			->with('jan')
			->willReturn($fixture);

		$response = $this->controller->index();

		self::assertSame(200, $response->getStatus());
		$data = $response->getData();
		self::assertSame($fixture, $data['items']);
		self::assertArrayHasKey('computedAt', $data);
	}//end testIndexReturnsScopedQueueForAuthenticatedUser()

	/**
	 * With rows=ids a case row is answered as its id; tier, score and a task's reference stay.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	public function testIndexWithRowsIdsAnswersEachCaseAsItsId(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser(uid: 'jan'));
		$caseRow = ['id' => 'case-1', 'title' => 'Dijk', 'description' => str_repeat(string: 'x', times: 500)];
		$this->workQueueService->method('computeQueue')->willReturn(
			[
				['id' => 'case-1', 'itemType' => 'case', 'deadlineTier' => 'overdue', 'score' => 1005.0, 'case' => $caseRow],
				['id' => 'task-1', 'itemType' => 'task', 'score' => 20.0, 'case' => 'case-9'],
				['id' => 'case-2', 'itemType' => 'case', 'score' => 3.0, 'case' => ['title' => 'No id']],
			]
		);

		$items = $this->controller->index(rows: 'ids')->getData()['items'];

		$expected = ['id' => 'case-1', 'itemType' => 'case', 'deadlineTier' => 'overdue', 'score' => 1005.0, 'case' => ['id' => 'case-1']];
		self::assertSame(expected: $expected, actual: $items[0]);
		self::assertSame(expected: 'case-9', actual: $items[1]['case']);
		self::assertSame(expected: ['id' => 'case-2'], actual: $items[2]['case']);
	}//end testIndexWithRowsIdsAnswersEachCaseAsItsId()

	/**
	 * Without rows=ids the case rows are answered whole, as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	public function testIndexWithoutRowsKeepsTheWholeCaseRows(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser(uid: 'jan'));
		$queue = [['id' => 'case-1', 'itemType' => 'case', 'case' => ['id' => 'case-1', 'title' => 'Dijk']]];
		$this->workQueueService->method('computeQueue')->willReturn($queue);

		self::assertSame(expected: $queue, actual: $this->controller->index(rows: 'all')->getData()['items']);
	}//end testIndexWithoutRowsKeepsTheWholeCaseRows()

	/**
	 * @return void
	 */
	public function testIndexReturns500WhenServiceThrows(): void {
		$user = $this->mockUser('jan');
		$this->userSession->method('getUser')->willReturn($user);
		$this->workQueueService->method('computeQueue')->willThrowException(new \RuntimeException('boom'));

		$response = $this->controller->index();

		self::assertSame(500, $response->getStatus());
	}//end testIndexReturns500WhenServiceThrows()

	/**
	 * @return void
	 */
	public function testWorkloadReturns401WhenNotAuthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->workload();

		self::assertSame(401, $response->getStatus());
	}//end testWorkloadReturns401WhenNotAuthenticated()

	/**
	 * @return void
	 */
	public function testWorkloadReturns403ForNonCoordinator(): void {
		$user = $this->mockUser('jan');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with('jan')->willReturn(false);
		$this->teams->method('teamsOf')->willReturn([]);

		$this->workQueueService->expects($this->never())->method('computeTeamWorkload');

		$response = $this->controller->workload();

		self::assertSame(403, $response->getStatus());
	}//end testWorkloadReturns403ForNonCoordinator()

	/**
	 * A reader whose teams cannot be read is not let in on a team: 403 unless a coordinator.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md#requirement-coordinator-workload-endpoint-mvp
	 *
	 * @return void
	 */
	public function testWorkloadReturns403WhenTheTeamsCannotBeReadForANonCoordinator(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser(uid: 'jan'));
		$this->groupManager->method('isAdmin')->with('jan')->willReturn(false);
		$this->teams->method('teamsOf')->willThrowException(new \RuntimeException('teams offline'));
		$this->workQueueService->expects($this->never())->method('computeTeamWorkload');

		self::assertSame(expected: 403, actual: $this->controller->workload()->getStatus());
	}//end testWorkloadReturns403WhenTheTeamsCannotBeReadForANonCoordinator()

	/**
	 * A team member who is no coordinator sees the workload of their own team's people only.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md#requirement-coordinator-workload-endpoint-mvp
	 *
	 * @return void
	 */
	public function testWorkloadShowsATeamMemberTheirOwnTeam(): void {
		$this->userSession->method('getUser')->willReturn($this->mockUser(uid: 'pieter'));
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->teams->method('teamsOf')->willReturn([['groupId' => 'team-a', 'name' => 'Team A']]);
		$this->groupManager->method('displayNamesInGroup')->with('team-a')->willReturn(
			['anouk' => 'Anouk Bakker', 'pieter' => 'Pieter Jansen']
		);
		$this->workQueueService->method('computeTeamWorkload')->willReturn([
			'handlers' => [
				['handler' => 'outsider', 'openCaseCount' => 12],
				['handler' => 'pieter', 'openCaseCount' => 3],
			],
			'unassigned' => ['openCaseCount' => 0, 'overdueCount' => 0],
		]);
		$this->userManager->method('getDisplayName')->willReturnArgument(0);

		$response = $this->controller->workload();

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['pieter', 'anouk'], actual: array_column($response->getData()['handlers'], 'handler'));
		self::assertSame(expected: [3, 0], actual: array_column($response->getData()['handlers'], 'openCaseCount'));
	}//end testWorkloadShowsATeamMemberTheirOwnTeam()

	/**
	 * @return void
	 */
	public function testWorkloadReturns200ForCoordinator(): void {
		$user = $this->mockUser('admin-alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with('admin-alice')->willReturn(true);

		$fixture = [['handler' => 'jan', 'openCaseCount' => 4], ['handler' => 'gone', 'openCaseCount' => 1]];
		$this->workQueueService->expects($this->once())
			->method('computeTeamWorkload')
			->willReturn(['handlers' => $fixture, 'unassigned' => ['openCaseCount' => 2, 'overdueCount' => 1]]);
		$this->userManager->method('getDisplayName')->willReturnMap([['jan', 'Jan de Vries'], ['gone', null]]);

		$response = $this->controller->workload();

		self::assertSame(200, $response->getStatus());
		self::assertSame(
			[
				['handler' => 'jan', 'openCaseCount' => 4, 'displayName' => 'Jan de Vries'],
				['handler' => 'gone', 'openCaseCount' => 1, 'displayName' => 'gone'],
			],
			$response->getData()['handlers']
		);
		self::assertSame(['openCaseCount' => 2, 'overdueCount' => 1], $response->getData()['unassigned']);
	}//end testWorkloadReturns200ForCoordinator()

	/**
	 * The workload names the people of the reader's teams only, a free one with 0.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md#requirement-coordinator-workload-endpoint-mvp
	 *
	 * @return void
	 */
	public function testWorkloadKeepsTheMembersOfTheReadersTeams(): void {
		$user = $this->mockUser('pieter');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with('pieter')->willReturn(true);
		$this->teams->method('teamsOf')->willReturn([['groupId' => 'team-a', 'name' => 'Team A']]);
		$this->groupManager->method('displayNamesInGroup')->with('team-a')->willReturn(
			['anouk' => 'Anouk Bakker', 'pieter' => 'Pieter Jansen', 'tim' => 'Tim Mulder']
		);
		$this->workQueueService->method('computeTeamWorkload')->willReturn([
			'handlers' => [
				['handler' => 'beheerder', 'openCaseCount' => 10],
				['handler' => 'anouk', 'openCaseCount' => 9],
				['handler' => 'pieter', 'openCaseCount' => 7],
			],
			'unassigned' => ['openCaseCount' => 0, 'overdueCount' => 0],
		]);
		$this->userManager->method('getDisplayName')->willReturnArgument(0);

		$handlers = $this->controller->workload()->getData()['handlers'];

		self::assertSame(['anouk', 'pieter', 'tim'], array_column($handlers, 'handler'));
		self::assertSame([9, 7, 0], array_column($handlers, 'openCaseCount'));
	}//end testWorkloadKeepsTheMembersOfTheReadersTeams()

	/**
	 * @return void
	 */
	public function testWorkloadReturns500WhenServiceThrows(): void {
		$user = $this->mockUser('admin-alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->workQueueService->method('computeTeamWorkload')->willThrowException(new \RuntimeException('boom'));

		$response = $this->controller->workload();

		self::assertSame(500, $response->getStatus());
	}//end testWorkloadReturns500WhenServiceThrows()
}//end class
