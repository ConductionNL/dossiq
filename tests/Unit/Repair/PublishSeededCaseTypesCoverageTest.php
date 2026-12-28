<?php

/**
 * PublishSeededCaseTypes unavailable-register test.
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\PublishSeededCaseTypes;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without OpenRegister the step says so and is not marked done.
 */
#[CoversClass(\OCA\Dossiq\Repair\PublishSeededCaseTypes::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\RepairSchemas::class)]
class PublishSeededCaseTypesCoverageTest extends TestCase {

	/**
	 * An unavailable object store skips the publication and leaves the done flag unset.
	 *
	 * @return void
	 */
	public function testAnUnavailableRegisterSkipsThePublication(): void {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('x');
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->never())->method('setValueString');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('OpenRegister or the case type schema is not available; skipping.');

		$step = new PublishSeededCaseTypes(
			settingsService: $settings,
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(expected: 'Publish the seeded case types that were stored as drafts', actual: $step->getName());
		$step->run(output: $output);
	}//end testAnUnavailableRegisterSkipsThePublication()
}//end class
