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

namespace OCA\Dossiq\Tests\Unit\Service\Transfer;

use OCA\Dossiq\Service\Transfer\HandoverAct;
use PHPUnit\Framework\TestCase;

/**
 * The act keeps the four things a handover says apart.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-case-is-handed-to-another-team-as-a-recorded-act-req-hand-01
 */
final class HandoverActTest extends TestCase {
	/**
	 * Each value lands in its own field.
	 *
	 * @return void
	 */
	public function testEachValueKeepsItsOwnField(): void {
		$act = new HandoverAct(targetTeam: 'toezicht', reason: 'handhaving', initiatedBy: 'jan', doorzending: true);

		$this->assertSame(expected: 'toezicht', actual: $act->targetTeam);
		$this->assertSame(expected: 'handhaving', actual: $act->reason);
		$this->assertSame(expected: 'jan', actual: $act->initiatedBy);
		$this->assertTrue(condition: $act->doorzending);
	}//end testEachValueKeepsItsOwnField()
}//end class
