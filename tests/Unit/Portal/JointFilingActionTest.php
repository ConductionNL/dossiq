<?php

/**
 * The joint filing's create action, through the citizen manifest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\JointFilingAction;
use OCA\Dossiq\Service\People\CoApplicantSeat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Portal\JointFilingAction::class)]
#[CoversClass(\OCA\Dossiq\Portal\CitizenManifest::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
#[UsesClass(\OCA\Dossiq\Portal\SharedCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalStarts::class)]
class JointFilingActionTest extends TestCase {

	/**
	 * The declaration the reader answers for the regulier case type.
	 */
	private const FILING = [
		'caseType' => 'ct-regulier',
		'identifier' => 'omgevingsvergunning-regulier',
		'label' => 'Samen een vergunning aanvragen',
		'summary' => 'Vraag de vergunning aan met uw partner.',
		'nameLabel' => 'Naam van uw partner',
	];

	/**
	 * No case type declares it: no joint action is offered.
	 *
	 * @return void
	 */
	public function testNoActionIsOfferedWhenNoCaseTypeDeclaresIt(): void {
		foreach ((new CitizenManifest())->actions() as $action) {
			self::assertArrayNotHasKey(key: 'namedResident', array: $action);
			self::assertStringStartsNotWith(prefix: JointFilingAction::ID_PREFIX, string: (string)$action['id']);
		}
	}//end testNoActionIsOfferedWhenNoCaseTypeDeclaresIt()

	/**
	 * One declaring case type: one create action that names the co-applicant through portaliq's step.
	 *
	 * @return void
	 */
	public function testADeclaringCaseTypeOffersOneJointCreate(): void {
		$joint = $this->jointActions(filings: [self::FILING]);

		self::assertCount(expectedCount: 1, haystack: $joint);
		$action = $joint[0];
		self::assertSame(expected: 'startJointCaseOmgevingsvergunningRegulier', actual: $action['id']);
		self::assertSame(expected: 'create', actual: $action['type']);
		self::assertSame(expected: 'Samen een vergunning aanvragen', actual: $action['label']);
		self::assertSame(expected: 'Vraag de vergunning aan met uw partner.', actual: $action['summary']);
		self::assertSame(expected: 'portalSubject', actual: $action['scopeField']);
		self::assertSame(expected: 'substantial', actual: $action['minTrust']);
		self::assertSame(expected: ['citizen', 'client'], actual: $action['audiences']);
		self::assertSame(expected: ['caseType' => 'ct-regulier', 'intakeChannel' => 'website'], actual: $action['defaults']);
		self::assertSame(
			expected: ['bsnField' => 'coApplicantBsn', 'subjectField' => 'coApplicantSubject', 'nameField' => 'coApplicantName'],
			actual: $action['namedResident']
		);
		self::assertSame(expected: 'Naam van uw partner', actual: $action['fieldConfigs']['coApplicantName']['label']);
		self::assertContains(needle: 'coApplicantBsn', haystack: $action['requiredFields']);
	}//end testADeclaringCaseTypeOffersOneJointCreate()

	/**
	 * The co-applicant's subject is never a client field: only portaliq's server writes it.
	 *
	 * @return void
	 */
	public function testTheCoApplicantSubjectIsNeverAClientField(): void {
		$action = $this->jointActions(filings: [self::FILING])[0];

		self::assertNotContains(needle: CoApplicantSeat::SUBJECT_FIELD, haystack: $action['fields']);
		self::assertNotContains(needle: CoApplicantSeat::SUBJECT_FIELD, haystack: $action['requiredFields']);
		self::assertArrayNotHasKey(key: CoApplicantSeat::SUBJECT_FIELD, array: $action['fieldConfigs']);
		self::assertSame(expected: ['title', 'description', 'attachments', 'coApplicantBsn', 'coApplicantName'], actual: $action['fields']);
	}//end testTheCoApplicantSubjectIsNeverAClientField()

	/**
	 * Without a name label or summary the defaults read, and the id falls back to the case type's id.
	 *
	 * @return void
	 */
	public function testTheDefaultsFillWhatTheCaseTypeLeavesOut(): void {
		$filing = ['caseType' => 'ct-123', 'identifier' => '', 'label' => 'Samen aanvragen', 'summary' => '', 'nameLabel' => ''];
		$action = $this->jointActions(filings: [$filing, self::FILING])[0];

		self::assertSame(expected: 'startJointCaseCt123', actual: $action['id']);
		self::assertArrayNotHasKey(key: 'summary', array: $action);
		self::assertSame(expected: JointFilingAction::DEFAULT_NAME_LABEL, actual: $action['fieldConfigs']['coApplicantName']['label']);
		self::assertCount(expectedCount: 2, haystack: $this->jointActions(filings: [$filing, self::FILING]));
	}//end testTheDefaultsFillWhatTheCaseTypeLeavesOut()

	/**
	 * The joint actions of a manifest built over these filings.
	 *
	 * @param array<int, array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string}> $filings The filings.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function jointActions(array $filings): array {
		return array_values(
			array_filter(
				(new CitizenManifest(jointFilings: $filings))->actions(),
				static fn (array $action): bool => str_starts_with((string)$action['id'], JointFilingAction::ID_PREFIX)
			)
		);
	}//end jointActions()
}//end class
