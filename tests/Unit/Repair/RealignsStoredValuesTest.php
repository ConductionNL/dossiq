<?php

/**
 * @license EUPL-1.2
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RealignsStoredValues;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec exclude Shared helper of corrective data migrations, no behaviour of its own.
 */
class RealignsStoredValuesTest extends TestCase {
	/**
	 * Run the trait through a throwaway host.
	 *
	 * @param IOutput                  $output   Output.
	 * @param SettingsServiceInterface $settings Settings.
	 * @param LoggerInterface          $logger   Logger.
	 * @param callable                 $realign  The realignment.
	 *
	 * @return void
	 */
	private function realignWith(IOutput $output, SettingsServiceInterface $settings, LoggerInterface $logger, callable $realign): void {
		$host = new class {
			use RunsUnderSystemIdentity;
			use RealignsStoredValues;

			public function go(IOutput $o, SettingsServiceInterface $s, LoggerInterface $l, callable $r): void {
				$this->runRealignment($o, $s, $l, 'thing', $r, 'none', 'did %d');
			}
		};
		$host->go($output, $settings, $logger, $realign);
	}//end realignWith()

	public function testSkipsWithoutObjectService(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(null);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Dossiq: thing realignment skipped, OpenRegister unavailable.');

		$this->realignWith($output, $settings, $this->createMock(LoggerInterface::class), fn (object $o): int => 1);
	}//end testSkipsWithoutObjectService()

	public function testReportsRowCountOrNone(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(new \stdClass());

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('did 3');
		$this->realignWith($output, $settings, $this->createMock(LoggerInterface::class), fn (object $o): int => 3);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('none');
		$this->realignWith($output, $settings, $this->createMock(LoggerInterface::class), fn (object $o): int => 0);
	}//end testReportsRowCountOrNone()

	public function testFailureIsLoggedAndNeverThrown(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(new \stdClass());
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq: thing realignment failed', ['exception' => 'down']);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Dossiq: thing realignment could not run: down');
		$output->expects($this->never())->method('info');

		$this->realignWith($output, $settings, $logger, function (object $o): int {
			throw new RuntimeException('down');
		});
	}//end testFailureIsLoggedAndNeverThrown()
}//end class
