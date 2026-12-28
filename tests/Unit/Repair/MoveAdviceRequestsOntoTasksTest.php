<?php

/**
 * Tests for MoveAdviceRequestsOntoTasks.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\MoveAdviceRequestsOntoTasks;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\SettingsService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every advice row of both schemas is handed to the store, page by page, only with the task store.
 */
#[CoversClass(\OCA\Dossiq\Repair\MoveAdviceRequestsOntoTasks::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class MoveAdviceRequestsOntoTasksTest extends TestCase {

	/**
	 * What the store was asked to move, as slug/id.
	 *
	 * @var list<string>
	 */
	private array $moved = [];

	/**
	 * The step over the given rows per schema id.
	 *
	 * @param array<int, list<array<string, mixed>>> $rows        Rows per schema id (7 advice, 8 consultation).
	 * @param boolean                                $writesTasks Whether advice_store is task.
	 * @param boolean                                $orUp        Whether OpenRegister is available.
	 *
	 * @return MoveAdviceRequestsOntoTasks
	 */
	private function step(array $rows, bool $writesTasks = true, bool $orUp = true): MoveAdviceRequestsOntoTasks {
		$objects = new class ($rows) {
			/**
			 * Constructor.
			 *
			 * @param array<int, list<array<string, mixed>>> $rows Rows per schema id.
			 */
			public function __construct(private readonly array $rows) {
			}

			/**
			 * One page of one schema's rows.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				$all = ($this->rows[$query['@self']['schema']] ?? []);

				return array_slice($all, (($query['_page'] - 1) * $query['_limit']), $query['_limit']);
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn($orUp);
		$settings->method('getObjectService')->willReturn($objects);
		$config   = ['register' => '5', 'advies_aanvraag_schema' => '7', 'consultation_schema' => '8'];
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$store = $this->createMock(originalClassName: AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn($writesTasks);
		$store->method('move')->willReturnCallback(
			function (string $slug, array $row): string {
				$this->moved[] = $slug . '/' . $row['id'];
				return ($row['answer'] ?? 'moved');
			}
		);

		return new MoveAdviceRequestsOntoTasks(
			settingsService: $settings,
			taskStore: $store,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end step()

	/**
	 * Every row of both schemas is moved, past a full page, and the counts say what happened.
	 *
	 * @return void
	 */
	public function testEveryRowOfBothSchemasIsMovedAndCounted(): void {
		$advice = array_map(static fn (int $n): array => ['id' => 'a' . $n], range(1, 201));
		$advice[0]['answer'] = 'present';
		$advice[1]['answer'] = 'failed';

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('Advice onto tasks: 200 moved, 1 already there, 1 failed, 1 skipped.');

		$this->step(rows: [7 => $advice, 8 => [['id' => 'c1'], ['id' => 'c2', 'answer' => 'skipped']]])->run(output: $output);

		$this->assertCount(expectedCount: 203, haystack: $this->moved);
		$this->assertSame(expected: 'adviesAanvraag/a201', actual: $this->moved[200]);
		$this->assertSame(expected: ['consultation/c1', 'consultation/c2'], actual: array_slice($this->moved, 201));
	}//end testEveryRowOfBothSchemasIsMovedAndCounted()

	/**
	 * With the schema store, or without OpenRegister, nothing is read or moved.
	 *
	 * @return void
	 */
	public function testNothingMovesWithoutTheTaskStore(): void {
		foreach ([[false, true], [true, false]] as [$writesTasks, $orUp]) {
			$output = $this->createMock(originalClassName: IOutput::class);
			$output->expects($this->once())->method('info')->with('advice_store is not task, or OpenRegister is not available: no advice moved.');

			$this->step(rows: [7 => [['id' => 'a1']]], writesTasks: $writesTasks, orUp: $orUp)->run(output: $output);
		}

		$this->assertSame(expected: [], actual: $this->moved);
	}//end testNothingMovesWithoutTheTaskStore()

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testTheStepNamesItself(): void {
		$this->assertSame(
			expected: 'Move Dossiq advice requests and consultations onto OpenRegister tasks',
			actual: $this->step(rows: [])->getName()
		);
	}//end testTheStepNamesItself()
}//end class
