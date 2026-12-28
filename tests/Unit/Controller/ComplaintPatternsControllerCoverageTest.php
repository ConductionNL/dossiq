<?php

/**
 * ComplaintPatternsController failure test.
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
 * @spec openspec/specs/complaint-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ComplaintPatternsController;
use OCA\Dossiq\Kernel\Contracts\ComplaintPatternsInterface;
use OCA\Dossiq\Kernel\Contracts\ComplaintPatternsPdfInterface;
use OCA\Dossiq\Kernel\Contracts\ReportingAudienceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Patterns that cannot be read.
 */
#[CoversClass(\OCA\Dossiq\Controller\ComplaintPatternsController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ReportingAudienceGuard::class)]
#[UsesClass(\OCA\Dossiq\Service\Complaint\QuarterParam::class)]
#[UsesClass(\OCA\Dossiq\Service\Complaint\QuarterPeriod::class)]
class ComplaintPatternsControllerCoverageTest extends TestCase {

	/**
	 * A failing read is logged and answered with a 500, and no PDF is rendered.
	 *
	 * @return void
	 */
	public function testFailingReadIs500(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$audience = $this->createMock(originalClassName: ReportingAudienceInterface::class);
		$audience->method('isInProcessAnalysisAudience')->willReturn(true);
		$patterns = $this->createMock(originalClassName: ComplaintPatternsInterface::class);
		$patterns->expects($this->once())->method('forQuarter')->willThrowException(new RuntimeException('down'));
		$pdf = $this->createMock(originalClassName: ComplaintPatternsPdfInterface::class);
		$pdf->expects($this->never())->method($this->anything());
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Complaint patterns could not be read', ['error' => 'down']);

		$controller = new ComplaintPatternsController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			logger: $logger,
			audience: $audience,
			patterns: $patterns,
			pdf: $pdf,
		);
		$response = $controller->index(quarter: '2026-Q3', format: 'pdf');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Internal error'], actual: $response->getData());
	}//end testFailingReadIs500()
}//end class
