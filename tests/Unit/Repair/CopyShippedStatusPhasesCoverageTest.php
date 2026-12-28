<?php

/**
 * CopyShippedStatusPhases name and failure tests.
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
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CopyShippedStatusPhases;
use OCA\Dossiq\Repair\Support\ShippedStatusPhases;
use OCA\Dossiq\Service\SettingsService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Repair\Support\ShippedStatusPhases::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[CoversClass(\OCA\Dossiq\Repair\CopyShippedStatusPhases::class)]
class CopyShippedStatusPhasesCoverageTest extends TestCase {

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new CopyShippedStatusPhases(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$this->assertSame(expected: 'Copy the shipped status phases onto stored status types', actual: $step->getName());
	}//end testName()

	/**
	 * A failing store is logged per status type and counted as not filled; the step does not throw.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsLoggedAndNotCounted(): void {
		$dir = sys_get_temp_dir().'/dq-phase-cov-'.bin2hex(random_bytes(4));
		mkdir($dir);
		mkdir($dir.'/register.d');
		file_put_contents(
			$dir.'/register.json',
			json_encode(
				['components' => ['objects' => [['@self' => ['schema' => 'statusType', 'slug' => 'held'], 'name' => 'Ontvangen', 'phase' => 'Ontvangst']]]]
			)
		);

		$store = new class {
			/**
			 * Fails every system operation.
			 *
			 * @param callable $operation The operation.
			 *
			 * @return mixed Never.
			 */
			public function runAsSystem(callable $operation): mixed {
				throw new RuntimeException('store offline');
			}//end runAsSystem()
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'status_type_schema' => 'statusType'][$key] ?? $default)
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'CopyShippedStatusPhases: a status type kept its row without a phase',
			['statusType' => 'held', 'error' => 'store offline']
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('Copied the phase onto 0 stored status type(s).');

		try {
			(new CopyShippedStatusPhases(
				settingsService: $settings,
				logger: $logger,
				shipped: new ShippedStatusPhases(registerFile: $dir.'/register.json', fragmentDir: $dir.'/register.d')
			))->run(output: $output);
		} finally {
			unlink($dir.'/register.json');
			rmdir($dir.'/register.d');
			rmdir($dir);
		}
	}//end testAFailingStoreIsLoggedAndNotCounted()
}//end class
