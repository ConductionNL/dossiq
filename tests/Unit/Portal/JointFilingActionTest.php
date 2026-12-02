<?php

/**
 * The joint filing's create action, through the citizen manifest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\JointFilingAction;
use OCA\Dossiq\Service\People\CoApplicantSeat;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Portal\JointFilingAction
 * @covers \OCA\Dossiq\Portal\CitizenManifest
 * @uses \OCA\Dossiq\Portal\PortalConversation
 * @uses \OCA\Dossiq\Portal\SharedCaseCollection
 */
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
			self::assertArrayNotHasKey('namedResident', $action);
			self::assertStringStartsNotWith(JointFilingAction::ID_PREFIX, (string)$action['id']);
		}
	}//end testNoActionIsOfferedWhenNoCaseTypeDeclaresIt()

	/**
	 * One declaring case type: one create action that names the co-applicant through portaliq's step.
	 *
	 * @return void
	 */
	public function testADeclaringCaseTypeOffersOneJointCreate(): void {
		$joint = $this->jointActions(filings: [self::FILING]);

		self::assertCount(1, $joint);
		$action = $joint[0];
		self::assertSame('startJointCaseOmgevingsvergunningRegulier', $action['id']);
		self::assertSame('create', $action['type']);
		self::assertSame('Samen een vergunning aanvragen', $action['label']);
		self::assertSame('Vraag de vergunning aan met uw partner.', $action['summary']);
		self::assertSame('portalSubject', $action['scopeField']);
		self::assertSame('substantial', $action['minTrust']);
		self::assertSame(['citizen', 'client'], $action['audiences']);
		self::assertSame(['caseType' => 'ct-regulier', 'intakeChannel' => 'website'], $action['defaults']);
		self::assertSame(
			['bsnField' => 'coApplicantBsn', 'subjectField' => 'coApplicantSubject', 'nameField' => 'coApplicantName'],
			$action['namedResident']
		);
		self::assertSame('Naam van uw partner', $action['fieldConfigs']['coApplicantName']['label']);
		self::assertContains('coApplicantBsn', $action['requiredFields']);
	}//end testADeclaringCaseTypeOffersOneJointCreate()

	/**
	 * The co-applicant's subject is never a client field: only portaliq's server writes it.
	 *
	 * @return void
	 */
	public function testTheCoApplicantSubjectIsNeverAClientField(): void {
		$action = $this->jointActions(filings: [self::FILING])[0];

		self::assertNotContains(CoApplicantSeat::SUBJECT_FIELD, $action['fields']);
		self::assertNotContains(CoApplicantSeat::SUBJECT_FIELD, $action['requiredFields']);
		self::assertArrayNotHasKey(CoApplicantSeat::SUBJECT_FIELD, $action['fieldConfigs']);
		self::assertSame(['title', 'description', 'attachments', 'coApplicantBsn', 'coApplicantName'], $action['fields']);
	}//end testTheCoApplicantSubjectIsNeverAClientField()

	/**
	 * Without a name label or summary the defaults read, and the id falls back to the case type's id.
	 *
	 * @return void
	 */
	public function testTheDefaultsFillWhatTheCaseTypeLeavesOut(): void {
		$filing = ['caseType' => 'ct-123', 'identifier' => '', 'label' => 'Samen aanvragen', 'summary' => '', 'nameLabel' => ''];
		$action = $this->jointActions(filings: [$filing, self::FILING])[0];

		self::assertSame('startJointCaseCt123', $action['id']);
		self::assertArrayNotHasKey('summary', $action);
		self::assertSame(JointFilingAction::DEFAULT_NAME_LABEL, $action['fieldConfigs']['coApplicantName']['label']);
		self::assertCount(2, $this->jointActions(filings: [$filing, self::FILING]));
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
