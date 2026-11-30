<?php

/**
 * What the upgrade reports about the Document templates connection.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\ReportTemplatesConnection;
use OCA\Dossiq\Service\IntegrationStatusService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Sent, not sent, and a failure that never fails the upgrade.
 *
 * @covers \OCA\Dossiq\Repair\ReportTemplatesConnection
 */
final class ReportTemplatesConnectionTest extends TestCase {

	public function testASentReportIsSaid(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->expects($this->once())->method('recordTemplates')->willReturn(true);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info');

		$step = new ReportTemplatesConnection(status: $status, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$step->run($output);
		$this->assertNotSame('', $step->getName());
	}//end testASentReportIsSaid()

	public function testWithoutIntegriqNothingIsSaid(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->method('recordTemplates')->willReturn(false);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->never())->method('info');

		(new ReportTemplatesConnection(status: $status, logger: $this->createMock(originalClassName: LoggerInterface::class)))->run($output);
	}//end testWithoutIntegriqNothingIsSaid()

	public function testAFailedReportIsLoggedAndNeverFailsTheUpgrade(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->method('recordTemplates')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new ReportTemplatesConnection(status: $status, logger: $logger))->run($this->createMock(originalClassName: IOutput::class));
	}//end testAFailedReportIsLoggedAndNeverFailsTheUpgrade()
}//end class
