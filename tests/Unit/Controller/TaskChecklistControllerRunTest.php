<?php

/**
 * One checklist run of a case: by its task uuid, by the older report it was carried over from, never another case's.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\TaskChecklistController;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Inspection\InspectionRunService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * GET /api/cases/{id}/checklist-results/{runId}.
 *
 * @covers \OCA\Dossiq\Controller\TaskChecklistController
 *
 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
 */
final class TaskChecklistControllerRunTest extends TestCase {

	/**
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * @var CaseAccessQuestion&MockObject
	 */
	private CaseAccessQuestion $caseAccessGuard;

	/**
	 * @var InspectionRunService&MockObject
	 */
	private InspectionRunService $runs;

	private TaskChecklistController $controller;

	/**
	 * A signed-in inspector and the case's two runs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->userSession = $this->createMock(IUserSession::class);
		$this->caseAccessGuard = $this->createMock(CaseAccessQuestion::class);
		$this->runs = $this->createMock(InspectionRunService::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jamal');
		$this->userSession->method('getUser')->willReturn($user);

		$this->runs->method('runsForCase')->willReturn([
			['id' => 'task-1', 'remarks' => 'Bijgebouw zonder vergunning', 'legacyRef' => 'inspectieRapport/rapport-9'],
			['id' => 'task-2', 'remarks' => 'In orde', 'legacyRef' => ''],
		]);

		$this->controller = new TaskChecklistController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			userSession: $this->userSession,
			logger: $this->createMock(LoggerInterface::class),
			caseAccessGuard: $this->caseAccessGuard,
			runs: $this->runs,
		);
	}//end setUp()

	/**
	 * A run is found by its task uuid.
	 *
	 * @return void
	 */
	public function testARunIsFoundByItsTaskUuid(): void {
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);

		$response = $this->controller->run(id: 'case-1', runId: 'task-2');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('In orde', $response->getData()['remarks']);
	}//end testARunIsFoundByItsTaskUuid()

	/**
	 * An advice that still names the older inspection report reads the run it was carried onto.
	 *
	 * @return void
	 */
	public function testARunIsFoundByTheOlderReportItWasCarriedFrom(): void {
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);

		$response = $this->controller->run(id: 'case-1', runId: 'rapport-9');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('task-1', $response->getData()['id']);
	}//end testARunIsFoundByTheOlderReportItWasCarriedFrom()

	/**
	 * A run that is not this case's, or no id at all, answers 404.
	 *
	 * @return void
	 */
	public function testAnUnknownRunAnswers404(): void {
		$this->caseAccessGuard->method('allowsRead')->willReturn(true);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->run(id: 'case-1', runId: 'task-elsewhere')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->run(id: 'case-1', runId: ' ')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->run(id: 'case-1', runId: 'inspectieRapport')->getStatus());
	}//end testAnUnknownRunAnswers404()

	/**
	 * A caller without read on the case is refused before any run is read.
	 *
	 * @return void
	 */
	public function testACallerWithoutCaseAccessIsRefusedFirst(): void {
		$this->caseAccessGuard->method('allowsRead')->willReturn(false);
		$this->runs->expects($this->never())->method('runsForCase');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->run(id: 'case-1', runId: 'task-1')->getStatus());
	}//end testACallerWithoutCaseAccessIsRefusedFirst()
}//end class
