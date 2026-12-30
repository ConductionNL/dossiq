<?php

/**
 * The Zuiddrecht example set offers one joint filing: the regulier
 * omgevingsvergunning, on a case type that seats the co-applicant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Intake\JointFilingDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Service\Intake\JointFilingDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class ZuiddrechtJointFilingTest extends TestCase {

	private const SET = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json';

	private const FRAGMENT = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.d/70-regulier-joint-filing.json';

	/**
	 * The declaring case type is the current regulier type, and it gets a co_initiator role type of its own.
	 *
	 * @return void
	 */
	public function testTheCurrentRegulierTypeDeclaresItWithACoApplicantRoleType(): void {
		$set  = json_decode((string)file_get_contents(self::SET), true);
		$part = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$this->assertIsArray(actual: $set);
		$this->assertIsArray(actual: $part);

		$caseTypes = array_column(array_filter($set['objects'], static fn (array $o): bool => $o['schema'] === 'caseType'), null, 'key');
		$change    = $part['changes'][0];
		$this->assertSame(expected: 'caseType', actual: $change['schema']);
		$this->assertArrayHasKey(key: $change['object'], array: $caseTypes);

		$superseded = array_column(
			array_filter($set['changes'], static fn (array $c): bool => isset($c['set']['supersededBy']) === true),
			'object'
		);
		$this->assertNotContains(needle: $change['object'], haystack: $superseded, message: 'The joint filing sits on the current version.');

		$role = $part['objects'][0];
		$this->assertSame(expected: 'roleType', actual: $role['schema']);
		$this->assertSame(expected: 'co_initiator', actual: $role['data']['genericRole']);
		$this->assertSame(expected: 'Mede-aanvrager', actual: $role['data']['name']);
		$this->assertSame(expected: '{{object:'.$change['object'].'.id}}', actual: $role['data']['caseType']);
	}//end testTheCurrentRegulierTypeDeclaresItWithACoApplicantRoleType()

	/**
	 * The declaration reads as a joint filing the citizen manifest offers.
	 *
	 * @return void
	 */
	public function testTheDeclarationReadsAsAJointFiling(): void {
		$part     = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$declared = $part['changes'][0]['set'];
		$filing   = (new JointFilingDeclarations())->filingOf(row: ['id' => 'ct-regulier', 'identifier' => 'omgevingsvergunning-regulier'] + $declared);

		$this->assertNotNull(actual: $filing);
		$this->assertSame(expected: 'Samen een vergunning aanvragen', actual: $filing['label']);
		$this->assertSame(expected: 'Naam van de mede-aanvrager', actual: $filing['nameLabel']);
	}//end testTheDeclarationReadsAsAJointFiling()
}//end class
