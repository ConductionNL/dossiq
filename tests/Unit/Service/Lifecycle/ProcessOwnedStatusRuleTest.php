<?php

/**
 * A case type whose status belongs to a process refuses hand-set statuses, and says whether the process is known.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Lifecycle\LifecycleCaseTypeRules;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use PHPUnit\Framework\TestCase;

class ProcessOwnedStatusRuleTest extends TestCase {

	private function rule(bool $owned, string $process): ProcessOwnedStatusRule {
		$rules = $this->createMock(LifecycleCaseTypeRules::class);
		$rules->method('processOwnsStatus')->willReturn($owned);
		$rules->method('processOf')->willReturn($process);

		return new ProcessOwnedStatusRule($rules);
	}

	public function testACaseTypeWithoutAProcessOwnerAllowsAHandSetStatus(): void {
		$rule = $this->rule(false, '');

		$rule->requireHandSetAllowed('ct1');

		$this->assertTrue($rule->allowsHandSet('ct1'));
	}

	public function testAProcessOwnedStatusIsRefusedAndPointsToTransitions(): void {
		$rule = $this->rule(true, 'process-1');

		$this->assertFalse($rule->allowsHandSet('ct1'));
		try {
			$rule->requireHandSetAllowed('ct1');
			$this->fail('A process-owned status must refuse a hand-set.');
		} catch (RefusedException $refused) {
			$this->assertSame('process-owns-the-status', $refused->getRule());
			$this->assertSame(RefusedException::STATUS_REFUSED, $refused->getStatus());
		}
	}

	public function testAnOwnerThatCannotBeFoundIsIndeterminate(): void {
		try {
			$this->rule(true, '')->requireHandSetAllowed('ct1');
			$this->fail('An unresolvable owner must refuse.');
		} catch (RefusedException $refused) {
			$this->assertSame('process-owned-status-unresolvable', $refused->getRule());
			$this->assertSame(RefusedException::STATUS_INDETERMINATE, $refused->getStatus());
		}
	}
}
