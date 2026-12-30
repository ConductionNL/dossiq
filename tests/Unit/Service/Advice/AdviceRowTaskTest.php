<?php

/**
 * AdviceRowTask tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\AdviceRowTask;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Finding the advice task a schema row was moved onto.
 */
#[CoversClass(AdviceRowTask::class)]
class AdviceRowTaskTest extends TestCase {

	/**
	 * The task of a row is found by the row's once-key.
	 *
	 * @return void
	 */
	public function testATaskIsFoundByTheKeyOfItsRow(): void {
		// AdviceTaskStore&MockObject $store.
		$store = $this->createMock(originalClassName: AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn(true);
		// EngineTaskKeyedGateway&MockObject $tasks.
		$tasks = $this->createMock(originalClassName: EngineTaskKeyedGateway::class);
		$tasks->method('keyedTaskId')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'dossiq:consultation/co-1' => 'task-9',
				default => '',
			}
		);
		$rowTask = new AdviceRowTask(store: $store, tasks: $tasks);

		$this->assertSame(expected: 'task-9', actual: $rowTask->idOf(slug: 'consultation', rowId: ' co-1 '));
		$this->assertSame(expected: '', actual: $rowTask->idOf(slug: 'adviesAanvraag', rowId: 'co-1'));
		$this->assertSame(expected: '', actual: $rowTask->idOf(slug: 'consultation', rowId: ' '));
	}//end testATaskIsFoundByTheKeyOfItsRow()

	/**
	 * While the schemas are the store the engine is not asked.
	 *
	 * @return void
	 */
	public function testTheSchemaStoreHasNoTask(): void {
		// AdviceTaskStore&MockObject $store.
		$store = $this->createMock(originalClassName: AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn(false);
		// EngineTaskKeyedGateway&MockObject $tasks.
		$tasks = $this->createMock(originalClassName: EngineTaskKeyedGateway::class);
		$tasks->expects($this->never())->method('keyedTaskId');

		$this->assertSame(expected: '', actual: (new AdviceRowTask(store: $store, tasks: $tasks))->idOf(slug: 'consultation', rowId: 'co-1'));
	}//end testTheSchemaStoreHasNoTask()
}//end class
