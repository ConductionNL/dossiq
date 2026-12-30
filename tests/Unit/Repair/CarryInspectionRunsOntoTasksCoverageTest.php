<?php

/**
 * CarryInspectionRunsOntoTasks unreadable register test.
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
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-rapport-creation
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\EngineInboxQueryInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\CarryInspectionRunsOntoTasks;
use OCA\Dossiq\Service\Inspection\InspectionRunCarryOver;
use OCA\Dossiq\Service\Inspection\InspectionTemplateMapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A schema that cannot be read is skipped, said once, and nothing is carried.
 */
#[CoversClass(\OCA\Dossiq\Repair\CarryInspectionRunsOntoTasks::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionRunCarryOver::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\ChecklistService::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionAnswers::class)]
class CarryInspectionRunsOntoTasksCoverageTest extends TestCase {

	/**
	 * Every schema refuses its read: each is logged, no task is imported, and the run reports zero.
	 *
	 * @return void
	 */
	public function testUnreadableSchemasAreSkipped(): void {
		$objects = new class {
			/**
			 * Refuse every read.
			 *
			 * @param mixed ...$query The query.
			 *
			 * @return array
			 */
			public function searchObjectsBySlug(mixed ...$query): array {
				throw new RuntimeException('schema missing');
			}
		};
		$tasks = new class {
			/**
			 * The imports.
			 *
			 * @var int
			 */
			public int $imports = 0;

			/**
			 * Import a task.
			 *
			 * @param array  $data  The task.
			 * @param string $actor The actor.
			 *
			 * @return void
			 */
			public function import(array $data, string $actor): void {
				$this->imports++;
			}
		};
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getOpenRegisterClass')->willReturn($tasks);
		$settings->method('getConfigValue')->willReturnMap([['register', '', 'dossiq']]);

		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context['exception']];
			}
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Inspection run carry-over: 0 carried, 0 already carried, 0 failed.');

		$step = new CarryInspectionRunsOntoTasks(
			settingsService: $settings,
			inbox: $this->createMock(EngineInboxQueryInterface::class),
			logger: $logger
		);
		$this->assertSame(expected: 'Carry Dossiq inspection runs onto OpenRegister tasks', actual: $step->getName());
		$step->run(output: $output);

		$expected = [];
		foreach (array_merge([InspectionTemplateMapper::SCHEMA], array_keys(InspectionRunCarryOver::SOURCES)) as $schema) {
			$expected[] = ['Inspection run carry-over: nothing read from ' . $schema, 'schema missing'];
		}

		$this->assertSame(expected: $expected, actual: $logged);
		$this->assertSame(expected: 0, actual: $tasks->imports);
	}//end testUnreadableSchemasAreSkipped()
	/**
	 * Without OpenRegister's task layer the step warns and carries nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheTaskLayerNothingIsCarried(): void {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(new \stdClass());
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$settings->method('getConfigValue')->willReturnMap([['register', '', 'dossiq']]);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		$output->expects($this->never())->method('info');

		$step = new CarryInspectionRunsOntoTasks(
			settingsService: $settings,
			inbox: $this->createMock(originalClassName: EngineInboxQueryInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$step->run(output: $output);
	}//end testWithoutTheTaskLayerNothingIsCarried()
}//end class
