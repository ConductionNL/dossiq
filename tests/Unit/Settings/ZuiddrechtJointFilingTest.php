<?php

/**
 * The Zuiddrecht example set offers one joint filing: the regulier
 * omgevingsvergunning, on a case type that seats the co-applicant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Intake\JointFilingCaseTypes;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Dossiq\Service\Intake\JointFilingCaseTypes
 * @uses \OCA\Dossiq\Service\Support\ReferenceId
 */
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
		$this->assertIsArray($set);
		$this->assertIsArray($part);

		$caseTypes = array_column(array_filter($set['objects'], static fn (array $o): bool => $o['schema'] === 'caseType'), null, 'key');
		$change    = $part['changes'][0];
		$this->assertSame('caseType', $change['schema']);
		$this->assertArrayHasKey($change['object'], $caseTypes);

		$superseded = array_column(
			array_filter($set['changes'], static fn (array $c): bool => isset($c['set']['supersededBy']) === true),
			'object'
		);
		$this->assertNotContains($change['object'], $superseded, 'The joint filing sits on the current version.');

		$role = $part['objects'][0];
		$this->assertSame('roleType', $role['schema']);
		$this->assertSame('co_initiator', $role['data']['genericRole']);
		$this->assertSame('Mede-aanvrager', $role['data']['name']);
		$this->assertSame('{{object:'.$change['object'].'.id}}', $role['data']['caseType']);
	}//end testTheCurrentRegulierTypeDeclaresItWithACoApplicantRoleType()

	/**
	 * The declaration reads as a joint filing the citizen manifest offers.
	 *
	 * @return void
	 */
	public function testTheDeclarationReadsAsAJointFiling(): void {
		$part     = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$declared = $part['changes'][0]['set'];
		$reader   = new JointFilingCaseTypes(
			settingsService: $this->createMock(SettingsService::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$filing = $reader->filingOf(row: ['id' => 'ct-regulier', 'identifier' => 'omgevingsvergunning-regulier'] + $declared);

		$this->assertNotNull($filing);
		$this->assertSame('Samen een vergunning aanvragen', $filing['label']);
		$this->assertSame('Naam van de mede-aanvrager', $filing['nameLabel']);
	}//end testTheDeclarationReadsAsAJointFiling()
}//end class
