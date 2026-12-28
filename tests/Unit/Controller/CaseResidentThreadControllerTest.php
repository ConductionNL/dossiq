<?php

/**
 * The Contact tab's conversation endpoint.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseResidentThreadController;
use OCA\Dossiq\Portal\CaseResidentThread;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * GET /api/cases/{id}/resident-thread: `{results}` for a reader, 403 for anyone else.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseResidentThreadController::class)]
class CaseResidentThreadControllerTest extends TestCase {

	/**
	 * The controller over a thread that answers the given rows.
	 *
	 * @param array<int, array<string, mixed>>|null $rows What the thread answers.
	 *
	 * @return CaseResidentThreadController
	 */
	private function controllerAnswering(?array $rows): CaseResidentThreadController {
		$thread = $this->createMock(originalClassName: CaseResidentThread::class);
		$thread->expects($this->once())->method(constraint: 'forReader')->with('case-1')->willReturn(value: $rows);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->expects($this->any())->method(constraint: 't')->willReturnArgument(argumentIndex: 0);

		return new CaseResidentThreadController(
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $l10n,
			thread: $thread
		);
	}//end controllerAnswering()

	/**
	 * A reader of the case gets the thread under `results`.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheThread(): void {
		$rows = [['id' => 'm-1', 'direction' => 'inbound', 'notificationChannel' => 'webformulier']];

		$response = $this->controllerAnswering(rows: $rows)->thread(id: 'case-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => $rows], actual: $response->getData());
	}//end testAReaderGetsTheThread()

	/**
	 * Anyone who may not read the case is refused with 403.
	 *
	 * @return void
	 */
	public function testSomeoneWhoMayNotReadTheCaseIsRefused(): void {
		$response = $this->controllerAnswering(rows: null)->thread(id: 'case-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: 'no-case-access', actual: $response->getData()['error']);
	}//end testSomeoneWhoMayNotReadTheCaseIsRefused()
}//end class
