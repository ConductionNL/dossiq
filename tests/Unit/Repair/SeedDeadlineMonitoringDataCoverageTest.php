<?php

/**
 * SeedDeadlineMonitoringData skip and failure tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\DeadlineMonitoringSeedDataInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\SeedDeadlineMonitoringData;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Repair\SeedDeadlineMonitoringData::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity::class)]
class SeedDeadlineMonitoringDataCoverageTest extends TestCase {

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new SeedDeadlineMonitoringData(
			seedService: $this->createMock(originalClassName: DeadlineMonitoringSeedDataInterface::class),
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$this->assertSame(expected: 'Seed demo TermijnDefinities for Dossiq termijnbewaking', actual: $step->getName());
	}//end testName()

	/**
	 * Without OpenRegister nothing is seeded.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterItSkips(): void {
		$seed = $this->createMock(originalClassName: DeadlineMonitoringSeedDataInterface::class);
		$seed->expects($this->never())->method('seed');
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(false);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with('OpenRegister is not available. Skipping termijnbewaking seed.');

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		(new SeedDeadlineMonitoringData(seedService: $seed, settingsService: $settings, logger: $logger))->run(output: $output);
	}//end testWithoutOpenRegisterItSkips()

	/**
	 * A failing seed is warned about and logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingSeedIsReported(): void {
		$seed = $this->createMock(originalClassName: DeadlineMonitoringSeedDataInterface::class);
		$seed->method('seed')->willThrowException(new RuntimeException('schema missing'));
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn(null);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with('Could not seed termijnbewaking data: schema missing');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Dossiq termijnbewaking seed failed', ['exception' => 'schema missing']);

		(new SeedDeadlineMonitoringData(seedService: $seed, settingsService: $settings, logger: $logger))->run(output: $output);
	}//end testAFailingSeedIsReported()
}//end class
