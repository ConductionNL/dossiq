<?php

/**
 * JointFilingDeclarations unit tests: which case type rows offer a joint filing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\JointFilingDeclarations;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Intake\JointFilingDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class JointFilingDeclarationsTest extends TestCase {

	/**
	 * A declaration with every word.
	 */
	public const FILING = [
		'label' => ' Samen een vergunning aanvragen ',
		'summary' => 'Vraag de vergunning aan met uw partner.',
		'nameLabel' => 'Naam van uw partner',
	];

	/**
	 * The current version of a declaring case type is offered once, with its words trimmed.
	 *
	 * @return void
	 */
	public function testTheCurrentDeclaringCaseTypeIsOfferedOnce(): void {
		$rows = [
			['id' => 'ct-v1', 'identifier' => 'regulier', 'supersededBy' => 'ct-v2', 'portalJointFiling' => self::FILING],
			['id' => 'ct-v2', 'identifier' => 'regulier', 'portalJointFiling' => self::FILING],
			['id' => 'ct-v2b', 'identifier' => 'regulier', 'portalJointFiling' => self::FILING],
			['id' => 'ct-draft', 'identifier' => 'concept', 'isDraft' => true, 'portalJointFiling' => self::FILING],
			['id' => 'ct-plain', 'identifier' => 'melding'],
			['id' => 'ct-nolabel', 'identifier' => 'leeg', 'portalJointFiling' => ['label' => '  ']],
			['id' => 'ct-text', 'identifier' => 'tekst', 'portalJointFiling' => 'yes'],
			['identifier' => 'zonder-id', 'portalJointFiling' => self::FILING],
			'not a row',
		];

		self::assertSame(
			expected: [
				[
					'caseType' => 'ct-v2',
					'identifier' => 'regulier',
					'label' => 'Samen een vergunning aanvragen',
					'summary' => 'Vraag de vergunning aan met uw partner.',
					'nameLabel' => 'Naam van uw partner',
				],
			],
			actual: (new JointFilingDeclarations())->filings(rows: $rows)
		);
	}//end testTheCurrentDeclaringCaseTypeIsOfferedOnce()

	/**
	 * A case type without an identifier is offered by its id, with empty optional words.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutAnIdentifierIsOfferedByItsId(): void {
		$rows = [
			['id' => 'ct-a', 'portalJointFiling' => ['label' => 'Samen aanvragen']],
			['id' => 'ct-b', 'portalJointFiling' => ['label' => 'Ook samen', 'summary' => 42]],
		];

		self::assertSame(
			expected: [
				['caseType' => 'ct-a', 'identifier' => '', 'label' => 'Samen aanvragen', 'summary' => '', 'nameLabel' => ''],
				['caseType' => 'ct-b', 'identifier' => '', 'label' => 'Ook samen', 'summary' => '', 'nameLabel' => ''],
			],
			actual: (new JointFilingDeclarations())->filings(rows: $rows)
		);
	}//end testACaseTypeWithoutAnIdentifierIsOfferedByItsId()
}//end class
