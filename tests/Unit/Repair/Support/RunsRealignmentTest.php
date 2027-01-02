<?php

/**
 * RunsRealignment Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Shared helper of corrective data migrations, no behaviour of its own.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RunsRealignment;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The shared run flow of the value-realignment repair steps.
 *
 * @spec exclude Shared helper of corrective data migrations, no behaviour of its own.
 */
class RunsRealignmentTest extends TestCase {
	/**
	 * Build a host object that uses the trait with the given collaborators.
	 *
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param LoggerInterface          $logger          The logger.
	 *
	 * @return object The host.
	 */
	private function host(SettingsServiceInterface $settingsService, LoggerInterface $logger): object {
		return new class($settingsService, $logger) {
			use RunsRealignment;

			/**
			 * Constructor.
			 *
			 * @param SettingsServiceInterface $settingsService The settings service.
			 * @param LoggerInterface          $logger          The logger.
			 */
			public function __construct(private SettingsServiceInterface $settingsService, private LoggerInterface $logger) {
			}

			/**
			 * Run the realignment.
			 *
			 * @param IOutput  $output  The output.
			 * @param callable $rewrite The rewrite.
			 *
			 * @return void
			 */
			public function go(IOutput $output, callable $rewrite): void {
				$this->runRealignment(output: $output, subject: 'thing', noneMessage: 'none', doneFormat: 'done %d', rewrite: $rewrite);
			}
		};
	}

	/**
	 * A host with an object service and a logger that expects nothing.
	 *
	 * @return object The host.
	 */
	private function quietHost(): object {
		return $this->host(
			settingsService: $this->settings(objectService: new \stdClass()),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}

	/**
	 * A settings service answering the given object service.
	 *
	 * @param object|null $objectService What getObjectService returns.
	 *
	 * @return SettingsServiceInterface The stub.
	 */
	private function settings(?object $objectService): SettingsServiceInterface {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objectService);
		return $settings;
	}

	/**
	 * Without OpenRegister the step reports a skip and never calls the rewrite.
	 *
	 * @return void
	 */
	public function testSkipsWhenOpenRegisterIsUnavailable(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('Dossiq: thing realignment skipped, OpenRegister unavailable.');
		$called = false;
		$this->host(settingsService: $this->settings(objectService: null), logger: $this->createMock(originalClassName: LoggerInterface::class))->go(
			output: $output,
			rewrite: 			function () use (&$called): int {
				$called = true;
				return 0;
			}
		);
		$this->assertFalse(condition: $called);
	}

	/**
	 * A rewrite that throws is logged and reported, never rethrown.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndNotRethrown(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Dossiq: thing realignment failed', ['exception' => 'boom']);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with('Dossiq: thing realignment could not run: boom');
		$this->host(settingsService: $this->settings(objectService: new \stdClass()), logger: $logger)->go(
			output: $output,
			rewrite: 			static function (): int {
				throw new RuntimeException(message: 'boom');
			}
		);
	}

	/**
	 * Zero rewritten rows reports the none message, a count reports the done message.
	 *
	 * @return void
	 */
	public function testReportsNoneAndTheRepairedCount(): void {
		$none = $this->createMock(originalClassName: IOutput::class);
		$none->expects($this->once())->method('info')->with('none');
		$this->quietHost()->go(output: $none, rewrite: static fn (): int => 0);

		$done = $this->createMock(originalClassName: IOutput::class);
		$done->expects($this->once())->method('info')->with('done 4');
		$this->quietHost()->go(output: $done, rewrite: static fn (): int => 4);
	}
}
