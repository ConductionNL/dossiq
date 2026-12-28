<?php

/**
 * WorkQueueSourcesController failure test.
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
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\WorkQueueSourcesController;
use OCA\Dossiq\Kernel\Contracts\QueueSourceStatusInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A source status that cannot be read.
 */
#[CoversClass(\OCA\Dossiq\Controller\WorkQueueSourcesController::class)]
class WorkQueueSourcesControllerCoverageTest extends TestCase {

	/**
	 * A failing read is logged and answered with a 500.
	 *
	 * @return void
	 */
	public function testFailingReadIs500(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$status = $this->createMock(originalClassName: QueueSourceStatusInterface::class);
		$status->expects($this->once())->method('forReader')->with('jan')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Queue source status could not be read', ['error' => 'down']);

		$controller = new WorkQueueSourcesController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			logger: $logger,
			status: $status,
		);
		$response = $controller->index();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Internal error'], actual: $response->getData());
	}//end testFailingReadIs500()
}//end class
