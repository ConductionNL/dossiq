<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwAuditEntryTarget;
use PHPUnit\Framework\TestCase;

/**
 * The target keeps the four values of one audit trail entry request apart.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
final class ZgwAuditEntryTargetTest extends TestCase {
	/**
	 * Each value lands in its own field.
	 *
	 * @return void
	 */
	public function testEachValueKeepsItsOwnField(): void {
		$target = new ZgwAuditEntryTarget(zgwApi: 'zaken', resource: 'zaken', uuid: 'z-1', auditUuid: 'log-1');

		$this->assertSame(expected: 'zaken', actual: $target->zgwApi);
		$this->assertSame(expected: 'zaken', actual: $target->resource);
		$this->assertSame(expected: 'z-1', actual: $target->uuid);
		$this->assertSame(expected: 'log-1', actual: $target->auditUuid);
	}//end testEachValueKeepsItsOwnField()

	/**
	 * Targets with the same values are equal for a mock constraint, different entries are not.
	 *
	 * @return void
	 */
	public function testTargetsCompareByTheirValues(): void {
		$first = new ZgwAuditEntryTarget(zgwApi: 'a', resource: 'b', uuid: 'c', auditUuid: 'd');

		$this->assertEquals(expected: $first, actual: new ZgwAuditEntryTarget(zgwApi: 'a', resource: 'b', uuid: 'c', auditUuid: 'd'));
		$this->assertNotEquals(expected: $first, actual: new ZgwAuditEntryTarget(zgwApi: 'a', resource: 'b', uuid: 'c', auditUuid: 'e'));
	}//end testTargetsCompareByTheirValues()
}//end class
