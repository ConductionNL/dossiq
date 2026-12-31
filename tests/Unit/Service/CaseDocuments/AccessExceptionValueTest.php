<?php

/**
 * An access exception holds its users and groups cleaned and is absent when it names nobody.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\AccessExceptionValue;
use PHPUnit\Framework\TestCase;

class AccessExceptionValueTest extends TestCase {

	public function testAnExceptionNamingPeopleKeepsItsCleanedLists(): void {
		$record = ['accessException' => [
			'users' => [' alice ', 'alice', 7, '', null, ['x'], 'bob'],
			'groups' => ['legal'],
			'reason' => 'Woo request',
			'setBy' => 'admin',
			'setAt' => '2026-12-01T10:00:00Z',
		]];

		$this->assertSame(
			['users' => ['alice', '7', 'bob'], 'groups' => ['legal'], 'reason' => 'Woo request', 'setBy' => 'admin', 'setAt' => '2026-12-01T10:00:00Z'],
			(new AccessExceptionValue())->exceptionOf($record)
		);
	}

	public function testAnExceptionNamingNobodyIsAbsent(): void {
		$value = new AccessExceptionValue();

		$this->assertNull($value->exceptionOf(['accessException' => ['users' => [' ', ''], 'groups' => [], 'reason' => 'x']]));
		$this->assertNull($value->exceptionOf(['accessException' => []]));
	}

	public function testAMissingOrMalformedExceptionIsAbsent(): void {
		$value = new AccessExceptionValue();

		$this->assertNull($value->exceptionOf([]));
		$this->assertNull($value->exceptionOf(['accessException' => 'alice']));
	}

	public function testAGroupOnlyExceptionStillCounts(): void {
		$exception = (new AccessExceptionValue())->exceptionOf(['accessException' => ['groups' => ['legal']]]);

		$this->assertSame([], $exception['users']);
		$this->assertSame(['legal'], $exception['groups']);
		$this->assertSame('', $exception['reason']);
	}
}
