<?php

/**
 * EndedRoleAssignments tests.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\EndedRoleAssignments;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for picking the roles whose assignment ended on a day.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Mandate\EndedRoleAssignments::class)]
class EndedRoleAssignmentsTest extends TestCase {

	/**
	 * An assignment whose last day was yesterday names its role once; one ending today, later or never does not.
	 *
	 * @return void
	 */
	public function testOnlyAssignmentsEndingThatDayNameTheirRole(): void {
		$assignments = [
			['userId' => 'carol', 'roleId' => 'rol-manager', 'validUntil' => '2026-12-26'],
			['userId' => 'dave', 'roleId' => ' rol-manager ', 'validUntil' => '2026-12-26T23:59:59+01:00'],
			['userId' => 'erin', 'roleId' => 'rol-hoofd-vv', 'validUntil' => '2026-12-26'],
			['userId' => 'frank', 'roleId' => 'rol-manager', 'validUntil' => '2026-12-27'],
			['userId' => 'gina', 'roleId' => 'rol-griffier'],
			['userId' => 'hank', 'roleId' => '', 'validUntil' => '2026-12-26'],
		];

		self::assertSame(
			expected: ['rol-manager', 'rol-hoofd-vv'],
			actual: (new EndedRoleAssignments())->rolesEndedOn(assignments: $assignments, day: '2026-12-26')
		);
		self::assertSame(expected: [], actual: (new EndedRoleAssignments())->rolesEndedOn(assignments: $assignments, day: '2026-12-25'));
	}//end testOnlyAssignmentsEndingThatDayNameTheirRole()
}//end class
