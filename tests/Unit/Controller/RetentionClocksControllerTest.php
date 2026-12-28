<?php

/**
 * RetentionClocksController wire contract, and the retired recycle routes.
 *
 * The clocks read was the last gesture of the deleted side of a case that
 * still reads a live case. The lens, the restore, the destruction preview and
 * the destroy left with `cases-are-archival-no-delete` task 4.1, once no
 * instance held a soft-deleted case; the routes table is asserted here so
 * none of them comes back unnoticed.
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

use OCA\Dossiq\Controller\RetentionClocksController;
use OCA\Dossiq\Controller\Support\CaseAccessRefusal;
use OCA\Dossiq\Controller\Support\LiveCaseRetentionClocks;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Recycle\CaseRecycleService;
use OCA\Dossiq\Service\Recycle\RetentionClocks;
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
 * The two retention clocks of a live case, and the absence of the recycle routes.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-cases-are-archival-no-delete/tasks.md#task-4-1
 */
#[CoversClass(\OCA\Dossiq\Controller\RetentionClocksController::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\LiveCaseRetentionClocks::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseAccessRefusal::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\FoldedApiRoute::class)]
class RetentionClocksControllerTest extends TestCase {

	/**
	 * Reads the live case.
	 *
	 * @var CaseRecycleService&MockObject
	 */
	private CaseRecycleService $recycle;

	/**
	 * The two clocks.
	 *
	 * @var RetentionClocks&MockObject
	 */
	private RetentionClocks $clocks;

	/**
	 * The per-case guard, consulted on the clocks read.
	 *
	 * @var CaseAccessQuestion&MockObject
	 */
	private CaseAccessQuestion $guard;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * Wire a signed-in user by default.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->recycle = $this->createMock(originalClassName: CaseRecycleService::class);
		$this->clocks = $this->createMock(originalClassName: RetentionClocks::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestion::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$this->userSession->method('getUser')->willReturn($user);
	}//end setUp()

	/**
	 * Build the retention clocks controller under test.
	 *
	 * @return RetentionClocksController
	 */
	private function controller(): RetentionClocksController {
		return new RetentionClocksController(
			request: $this->createMock(originalClassName: IRequest::class),
			access: new CaseAccessRefusal(userSession: $this->userSession, guard: $this->guard),
			clocks: new LiveCaseRetentionClocks(recycle: $this->recycle, clocks: $this->clocks),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end controller()

	/**
	 * REQ-CRW-03: a reader the guard refuses reaches neither the case nor the clocks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheClocksReadIsGuarded(): void {
		$this->guard->method('allowsRead')->willReturn(false);
		$this->recycle->expects($this->never())->method('liveCase');
		$this->clocks->expects($this->never())->method('clocksFor');

		$response = $this->controller()->clocks(caseId: 'case-9');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testTheClocksReadIsGuarded()

	/**
	 * REQ-CRW-03: a permitted reader gets both clocks, labelled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheClocksReadAnswersBothDates(): void {
		$this->guard->method('allowsRead')->willReturn(true);
		$this->recycle->method('liveCase')->willReturn(['identifier' => 'ZAAK-2026-0009']);
		$this->clocks->method('clocksFor')->willReturn(
			[
				'lawfulPurpose' => ['date' => '2024-01-31', 'label' => 'Lawful purpose ends'],
				'archive' => ['date' => '2034-01-31', 'label' => 'Archive action due'],
				'disagree' => true,
			]
		);

		$data = $this->controller()->clocks(caseId: 'case-9')->getData();

		$this->assertSame(expected: '2024-01-31', actual: $data['lawfulPurpose']['date']);
		$this->assertSame(expected: '2034-01-31', actual: $data['archive']['date']);
		$this->assertTrue(condition: $data['disagree']);
	}//end testTheClocksReadAnswersBothDates()

	/**
	 * An anonymous caller reaches no service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnAnonymousCallerReachesNothing(): void {
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->userSession->method('getUser')->willReturn(null);
		$this->recycle->expects($this->never())->method('liveCase');
		$this->clocks->expects($this->never())->method('clocksFor');

		$response = $this->controller()->clocks(caseId: 'case-9');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testAnAnonymousCallerReachesNothing()

	/**
	 * REQ-CM-90: no route restores, destroys or lists a deleted case any more.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-cases-are-archival-no-delete/tasks.md#task-4-1
	 */
	public function testTheRecycleRoutesAreGone(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$names = array_column(array: ($routes['routes'] ?? []), column_key: 'name');
		$urls = array_column(array: ($routes['routes'] ?? []), column_key: 'url');

		$this->assertSame(expected: [], actual: preg_grep(pattern: '/^caseRecycle#/', array: $names));
		foreach (['/api/cases/deleted', '/api/case/{caseId}/restore', '/api/case/{caseId}/destruction-preview', '/api/case/{caseId}/destroy'] as $url) {
			$this->assertNotContains(needle: $url, haystack: $urls);
		}

		$this->assertContains(needle: 'retentionClocks#clocks', haystack: $names);
		$this->assertFileDoesNotExist(filename: __DIR__ . '/../../../lib/Controller/CaseRecycleController.php');
	}//end testTheRecycleRoutesAreGone()
}//end class
