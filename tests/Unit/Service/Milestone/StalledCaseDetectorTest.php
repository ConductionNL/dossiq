<?php

/**
 * StalledCaseDetector unconfigured-store tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Milestone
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
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Milestone;

use OCA\Dossiq\Service\Milestone\MilestoneRepository;
use OCA\Dossiq\Service\Milestone\MilestoneSchedule;
use OCA\Dossiq\Service\Milestone\StalledCaseDetector;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\WorkingDayCalculator;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Without OpenRegister or a configured case schema no case is stalled, and nothing is read.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Milestone\StalledCaseDetector::class)]
#[UsesClass(\OCA\Dossiq\Service\Milestone\MilestoneSchedule::class)]
#[UsesClass(\OCA\Dossiq\Service\WorkingDayCalculator::class)]
final class StalledCaseDetectorTest extends TestCase {

	/**
	 * The detector over these settings, with a repository that must not be asked.
	 *
	 * @param SettingsService $settings The settings.
	 *
	 * @return StalledCaseDetector
	 */
	private function detector(SettingsService $settings): StalledCaseDetector {
		$repository = $this->createMock(MilestoneRepository::class);
		$repository->expects($this->never())->method($this->anything());

		return new StalledCaseDetector(
			settingsService: $settings,
			repository: $repository,
			workingDays: new WorkingDayCalculator(),
			schedule: new MilestoneSchedule(workingDays: new WorkingDayCalculator()),
		);
	}//end detector()

	/**
	 * No object service: no stalled cases.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNoCaseIsStalled(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->expects($this->never())->method('getConfigValue');

		$this->assertSame([], $this->detector(settings: $settings)->findStalledCases());
	}//end testWithoutOpenRegisterNoCaseIsStalled()

	/**
	 * No case schema configured: no stalled cases, and the store is not searched.
	 *
	 * @return void
	 */
	public function testWithoutACaseSchemaNoCaseIsStalled(): void {
		$store = new class {
			/**
			 * @var int
			 */
			public int $searches = 0;

			/**
			 * @param mixed ...$arguments Anything.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjects(mixed ...$arguments): array {
				$this->searches++;
				return [];
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($key === 'register' ? 'dossiq' : ''));

		$this->assertSame([], $this->detector(settings: $settings)->findStalledCases(thresholdDays: 3));
		$this->assertSame(0, $store->searches);
	}//end testWithoutACaseSchemaNoCaseIsStalled()
}//end class
