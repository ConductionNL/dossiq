<?php

/**
 * AiAuditExportController coverage tests
 *
 * The export cap at MAX_EXPORT_ROWS across pages, and a failing audit
 * service turned into a logged 500.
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
 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#2.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AiAuditExportController;
use OCA\Dossiq\Kernel\Contracts\AiAuditServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for the paging cap and failure path of AiAuditExportController::export().
 */
#[CoversClass(\OCA\Dossiq\Controller\AiAuditExportController::class)]
class AiAuditExportControllerCoverageTest extends TestCase {

	/**
	 * A controller for an auditor, over the given audit service and logger.
	 *
	 * @param AiAuditServiceInterface $auditService The audit service.
	 * @param LoggerInterface         $logger       The logger.
	 *
	 * @return AiAuditExportController
	 */
	private function controller(AiAuditServiceInterface $auditService, LoggerInterface $logger): AiAuditExportController {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('auditor-1');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(fn ($uid, $group) => $group === 'auditors');
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($key === 'format' ? 'json' : $default)
		);

		return new AiAuditExportController(
			appName: 'dossiq',
			request: $request,
			userSession: $session,
			groupManager: $groups,
			auditService: $auditService,
			logger: $logger,
		);
	}//end controller()

	/**
	 * Pages of 200 rows plus an oversized last page are capped at 10000 entries.
	 *
	 * @return void
	 */
	public function testExportIsCappedAtTheMaximumRows(): void {
		$offsets = [];
		$auditService = $this->createMock(originalClassName: AiAuditServiceInterface::class);
		$auditService->method('listAuditEntries')->willReturnCallback(
			static function (array $filters, int $limit, int $offset) use (&$offsets): array {
				$offsets[] = $offset;
				// The 50th page returns more than a page, overshooting the cap.
				$size = ($offset === 9800) ? 300 : $limit;
				$rows = [];
				for ($i = 0; $i < $size; $i++) {
					$rows[] = ['id' => 'e' . ($offset + $i)];
				}

				return ['entries' => $rows];
			}
		);

		$response = $this->controller(auditService: $auditService, logger: $this->createMock(originalClassName: LoggerInterface::class))->export();

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$data = $response->getData();
		$this->assertSame(expected: 10000, actual: $data['count']);
		$this->assertCount(expectedCount: 10000, haystack: $data['entries']);
		$this->assertSame(expected: 'e9999', actual: $data['entries'][9999]['id']);
		$this->assertCount(expectedCount: 50, haystack: $offsets);
		$this->assertSame(expected: 9800, actual: end($offsets));
	}//end testExportIsCappedAtTheMaximumRows()

	/**
	 * A failing audit service is logged and answered with a generic 500.
	 *
	 * @return void
	 */
	public function testExportFailureIsALogged500(): void {
		$auditService = $this->createMock(originalClassName: AiAuditServiceInterface::class);
		$auditService->method('listAuditEntries')->willThrowException(new RuntimeException('register down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: AI audit export failed',
			['exception' => 'register down']
		);

		$response = $this->controller(auditService: $auditService, logger: $logger)->export();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Export failed'], actual: $response->getData());
	}//end testExportFailureIsALogged500()
}//end class
