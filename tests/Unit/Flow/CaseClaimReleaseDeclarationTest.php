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

		$this->assertSame(expected: ['field' => 'assignee'], actual: $claim['selfAssign']);
		$this->assertSame(expected: ['!' => [['var' => 'object.assignee']]], actual: $claim['when']);
		$this->assertNotSame(expected: '', actual: $claim['name']);
		$this->assertNotSame(expected: '', actual: $claim['description']);
		$this->assertArrayNotHasKey(key: 'inputs', array: $claim);
	}//end testClaimSelfAssignsTheAssigneeOfAFreeCase()

	/**
	 * Release empties the assignee of this case, only for its assignee.
	 *
	 * @return void
	 */
	public function testReleaseEmptiesTheAssigneeForTheAssigneeOnly(): void {
		$schema  = ShippedRegisterSchema::schema(slug: 'case');
		$release = $schema['configuration']['x-openregister-action']['release'];

		$this->assertCount(expectedCount: 1, haystack: $release['steps']);
		$step = $release['steps'][0];
		$this->assertSame(expected: 'openregister.object-write', actual: $step['type']);
		$this->assertSame(expected: 'update', actual: $step['config']['operation']);
		$this->assertSame(expected: [['property' => 'uuid', 'value' => '{{ uuid }}']], actual: $step['config']['match']);
		$this->assertSame(expected: ['assignee' => null], actual: $step['config']['fields']);
		$this->assertSame(expected: ['==' => [['var' => 'object.assignee'], ['var' => 'user.id']]], actual: $release['when']);
		$this->assertSame(expected: $schema['authorization']['handle'], actual: $schema['authorization']['release']);
	}//end testReleaseEmptiesTheAssigneeForTheAssigneeOnly()

	/**
	 * Claim is granted to the staff group and the background account, as create is,
	 * and the version is raised so an existing instance re-imports the schema.
	 *
	 * @return void
	 */
	public function testClaimIsGrantedToTheStaffAndTheSchemaVersionMoved(): void {
		$schema = ShippedRegisterSchema::schema(slug: 'case');

		$this->assertSame(expected: ['dossiq-medewerkers', 'dossiq-background-service'], actual: $schema['authorization']['claim']);
		$this->assertTrue(condition: version_compare(version1: $schema['version'], version2: '1.86.0', operator: '>='));
	}//end testClaimIsGrantedToTheStaffAndTheSchemaVersionMoved()
}//end class
