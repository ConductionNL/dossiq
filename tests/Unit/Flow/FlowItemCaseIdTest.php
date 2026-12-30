<?php

/**
 * Tests for reading the case id off a flow item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Flow\FlowItemCaseId;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class FlowItemCaseIdTest extends TestCase {

	private function reader(): FlowItemCaseId {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new FlowItemCaseId(l10n: $l10n);
	}//end reader()

	public function testPrefersTheIdAndTrimsIt(): void {
		$this->assertSame('abc', $this->reader()->caseIdOf(case: ['id' => ' abc ', 'uuid' => 'zzz']));
	}//end testPrefersTheIdAndTrimsIt()

	public function testFallsBackToTheUuid(): void {
		$this->assertSame('zzz', $this->reader()->caseIdOf(case: ['uuid' => 'zzz']));
	}//end testFallsBackToTheUuid()

	public function testRefusesAPayloadWithoutACase(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('The step needs a case.');
		$this->reader()->caseIdOf(case: ['id' => '  ']);
	}//end testRefusesAPayloadWithoutACase()
}//end class
