<?php

/**
 * DeadlineReportingController failure-path and legacy-alias tests.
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
 * @spec openspec/specs/termijn-reporting/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DeadlineReportingController;
use OCA\Dossiq\Kernel\Contracts\DeadlineReportingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\FirstResponseOutcomeInterface;
use OCA\Dossiq\Kernel\Contracts\PenaltyPaymentRowsInterface;
use OCA\Dossiq\Kernel\Contracts\ReportingAudienceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the failure paths and the deprecated aliases of the reporting controller.
 */
#[CoversClass(\OCA\Dossiq\Controller\DeadlineReportingController::class)]
class DeadlineReportingControllerCoverageTest extends TestCase {

	/**
	 * The reporting service.
	 *
	 * @var DeadlineReportingServiceInterface&MockObject
	 */
	private DeadlineReportingServiceInterface&MockObject $service;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(originalClassName: DeadlineReportingServiceInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->request = $this->createMock(originalClassName: IRequest::class);
	}//end setUp()

	/**
	 * Build the controller for a caller inside the reporting audience.
	 *
	 * @param FirstResponseOutcomeInterface|null $firstResponse   The first-response figures.
	 * @param PenaltyPaymentRowsInterface|null   $penaltyPayments The penalty payment rows.
	 *
	 * @return DeadlineReportingController
	 */
	private function controller(
		?FirstResponseOutcomeInterface $firstResponse = null,
		?PenaltyPaymentRowsInterface $penaltyPayments = null,
	): DeadlineReportingController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$audience = $this->createMock(originalClassName: ReportingAudienceInterface::class);
		$audience->method('isInAudience')->willReturn(true);

		return new DeadlineReportingController(
			appName: 'dossiq',
			request: $this->request,
			service: $this->service,
			userSession: $session,
			logger: $this->logger,
			audience: $audience,
			firstResponse: $firstResponse,
			penaltyPayments: $penaltyPayments
		);
	}//end controller()

	/**
	 * A failing first-response report answers 500 and logs the cause.
	 *
	 * @return void
	 */
	public function testFirstResponseFailureAnswers500(): void {
		$first = $this->createMock(originalClassName: FirstResponseOutcomeInterface::class);
		$first->method('report')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects(self::once())->method('error')->with('First-response report failed', ['error' => 'boom']);

		$response = $this->controller(firstResponse: $first)->firstResponseReport();

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: ['message' => 'Internal error'], actual: $response->getData());
	}//end testFirstResponseFailureAnswers500()

	/**
	 * A failing penalty payment report answers 500 and logs the cause.
	 *
	 * @return void
	 */
	public function testPenaltyPaymentFailureAnswers500(): void {
		$penalty = $this->createMock(originalClassName: PenaltyPaymentRowsInterface::class);
		$penalty->method('forYear')->with(2026)->willThrowException(new RuntimeException('down'));
		$this->logger->expects(self::once())->method('error')->with('Penalty payment report failed', ['error' => 'down']);

		$response = $this->controller(penaltyPayments: $penalty)->penaltyPayments(2026);

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: ['message' => 'Internal error'], actual: $response->getData());
	}//end testPenaltyPaymentFailureAnswers500()

	/**
	 * The legacy dashboard path answers what the dashboard answers.
	 *
	 * @return void
	 */
	public function testDashboardLegacyPathDelegates(): void {
		$this->service->expects(self::once())->method('getTermijnKpi')->willReturn(['onTime' => 3]);

		$response = $this->controller()->dashboardLegacyPath();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['onTime' => 3], actual: $response->getData());
	}//end testDashboardLegacyPathDelegates()

	/**
	 * The legacy quarterly path passes the period and department through.
	 *
	 * @return void
	 */
	public function testQuarterlyLegacyPathDelegates(): void {
		$this->service->expects(self::once())->method('generateQuarterlyReport')
			->with('2026-Q2', 'vergunningen')->willReturn(['period' => '2026-Q2']);

		$response = $this->controller()->quarterlyReportLegacyPath('2026-Q2', 'vergunningen');

		self::assertSame(expected: ['period' => '2026-Q2'], actual: $response->getData());
	}//end testQuarterlyLegacyPathDelegates()

	/**
	 * The legacy annual path passes the year through.
	 *
	 * @return void
	 */
	public function testAnnualLegacyPathDelegates(): void {
		$this->service->expects(self::once())->method('generateDwangsomAuditReport')
			->with(2025)->willReturn(['year' => 2025]);

		$response = $this->controller()->annualStatementLegacyPath(2025);

		self::assertSame(expected: ['year' => 2025], actual: $response->getData());
	}//end testAnnualLegacyPathDelegates()

	/**
	 * The legacy first-response path passes both filters through.
	 *
	 * @return void
	 */
	public function testFirstResponseLegacyPathDelegates(): void {
		$first = $this->createMock(originalClassName: FirstResponseOutcomeInterface::class);
		$first->expects(self::once())->method('report')
			->with(['caseType' => 'ct-1', 'competentAuthority' => 'org-1'])
			->willReturn(['rows' => []]);

		$response = $this->controller(firstResponse: $first)->firstResponseReportLegacyPath('ct-1', 'org-1');

		self::assertSame(expected: ['rows' => []], actual: $response->getData());
	}//end testFirstResponseLegacyPathDelegates()
}//end class
