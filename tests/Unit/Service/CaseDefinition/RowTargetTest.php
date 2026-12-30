<?php

/**
 * Unit tests for RowTarget: retargeting a row write to another schema or
 * register returns a new target that keeps the object service and strategy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\RowTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\CaseDefinition\RowTarget::class)]
class RowTargetTest extends TestCase {

	public function testInSchemaKeepsTheRegisterAndLeavesTheOriginalAlone(): void {
		$service = new stdClass();
		$target = new RowTarget(objectService: $service, register: 'dossiq', schema: 'case', strategy: 'skip');

		$moved = $target->inSchema('statusType');

		$this->assertNotSame($target, $moved);
		$this->assertSame($service, $moved->objectService);
		$this->assertSame('dossiq', $moved->register);
		$this->assertSame('statusType', $moved->schema);
		$this->assertSame('skip', $moved->strategy);
		$this->assertSame('case', $target->schema);
	}//end testInSchemaKeepsTheRegisterAndLeavesTheOriginalAlone()

	public function testInRegisterReplacesRegisterAndSchemaOnly(): void {
		$service = new stdClass();
		$target = new RowTarget(objectService: $service, register: 'dossiq', schema: 'case', strategy: 'overwrite');

		$moved = $target->inRegister('pipelinq', 'partyKindAcceptance');

		$this->assertSame($service, $moved->objectService);
		$this->assertSame('pipelinq', $moved->register);
		$this->assertSame('partyKindAcceptance', $moved->schema);
		$this->assertSame('overwrite', $moved->strategy);
		$this->assertSame('dossiq', $target->register);
		$this->assertSame('case', $target->schema);
	}//end testInRegisterReplacesRegisterAndSchemaOnly()

	public function testAsSystemRunsTheWriteInsideTheServicesSystemContext(): void {
		$service = new class {
			public bool $inSystem = false;
			public array $seen = [];

			public function runAsSystem(callable $operation): mixed {
				$this->inSystem = true;
				$result = $operation();
				$this->inSystem = false;
				return $result;
			}
		};
		$target = new RowTarget(objectService: $service, register: 'dossiq', schema: 'case', strategy: 'skip');

		$target->asSystem(function () use ($service): void {
			$service->seen[] = $service->inSystem;
		});

		$this->assertSame([true], $service->seen);
	}//end testAsSystemRunsTheWriteInsideTheServicesSystemContext()

	public function testAsSystemRunsTheWriteDirectlyWithoutASystemContext(): void {
		$calls = 0;
		$target = new RowTarget(objectService: new stdClass(), register: 'dossiq', schema: 'case', strategy: 'skip');

		$target->asSystem(function () use (&$calls): void {
			$calls++;
		});

		$this->assertSame(1, $calls);
	}//end testAsSystemRunsTheWriteDirectlyWithoutASystemContext()
}//end class
