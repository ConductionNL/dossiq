<?php

/**
 * The case schema declares claim and release as OpenRegister actions
 * (openregister object-actions-declared-and-run 5.3, design D-9).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use PHPUnit\Framework\TestCase;

class CaseClaimReleaseDeclarationTest extends TestCase {

	/**
	 * Claim is a self-assign of the assignee, offered only on a case without one.
	 *
	 * @return void
	 */
	public function testClaimSelfAssignsTheAssigneeOfAFreeCase(): void {
		$claim = ShippedRegisterSchema::schema(slug: 'case')['configuration']['x-openregister-action']['claim'];

		$this->assertSame(['field' => 'assignee'], $claim['selfAssign']);
		$this->assertSame(['!' => [['var' => 'object.assignee']]], $claim['when']);
		$this->assertNotSame('', $claim['name']);
		$this->assertNotSame('', $claim['description']);
		$this->assertArrayNotHasKey('inputs', $claim);
	}//end testClaimSelfAssignsTheAssigneeOfAFreeCase()

	/**
	 * Release empties the assignee of this case, only for its assignee.
	 *
	 * @return void
	 */
	public function testReleaseEmptiesTheAssigneeForTheAssigneeOnly(): void {
		$schema  = ShippedRegisterSchema::schema(slug: 'case');
		$release = $schema['configuration']['x-openregister-action']['release'];

		$this->assertCount(1, $release['steps']);
		$step = $release['steps'][0];
		$this->assertSame('openregister.object-write', $step['type']);
		$this->assertSame('update', $step['config']['operation']);
		$this->assertSame([['property' => 'uuid', 'value' => '{{ uuid }}']], $step['config']['match']);
		$this->assertSame(['assignee' => null], $step['config']['fields']);
		$this->assertSame(['==' => [['var' => 'object.assignee'], ['var' => 'user.id']]], $release['when']);
		$this->assertSame($schema['authorization']['handle'], $schema['authorization']['release']);
	}//end testReleaseEmptiesTheAssigneeForTheAssigneeOnly()

	/**
	 * Claim is granted to the staff group and the background account, as create is,
	 * and the version is raised so an existing instance re-imports the schema.
	 *
	 * @return void
	 */
	public function testClaimIsGrantedToTheStaffAndTheSchemaVersionMoved(): void {
		$schema = ShippedRegisterSchema::schema(slug: 'case');

		$this->assertSame(['dossiq-medewerkers', 'dossiq-background-service'], $schema['authorization']['claim']);
		$this->assertTrue(version_compare($schema['version'], '1.86.0', '>='));
	}//end testClaimIsGrantedToTheStaffAndTheSchemaVersionMoved()
}//end class
