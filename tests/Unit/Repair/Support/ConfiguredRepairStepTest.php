<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\BackfillAdviceRequestObjection;
use OCA\Dossiq\Repair\BackfillPortalParty;
use OCA\Dossiq\Repair\PublishSeededCaseTypes;
use OCA\Dossiq\Repair\Support\ConfiguredRepairStep;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The shared constructor hands its three dependencies to the step that extends it.
 */
final class ConfiguredRepairStepTest extends TestCase {

	public function testAStepReceivesTheThreeDependencies(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$config   = $this->createMock(IAppConfig::class);
		$logger   = $this->createMock(LoggerInterface::class);

		$step = new class ($settings, $config, $logger) extends ConfiguredRepairStep {
			/**
			 * @return array{0: SettingsServiceInterface, 1: IAppConfig, 2: LoggerInterface}
			 */
			public function dependencies(): array {
				return [$this->settingsService, $this->appConfig, $this->logger];
			}

			public function getName(): string {
				return 'test';
			}

			public function run(IOutput $output): void {
			}
		};

		$this->assertInstanceOf(IRepairStep::class, $step);
		$this->assertSame([$settings, $config, $logger], $step->dependencies());
	}

	public function testTheMergedStepsExtendIt(): void {
		foreach ([BackfillPortalParty::class, BackfillAdviceRequestObjection::class, PublishSeededCaseTypes::class] as $class) {
			$this->assertTrue(is_subclass_of($class, ConfiguredRepairStep::class), $class);
		}
	}
}//end class
