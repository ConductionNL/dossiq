<?php

/**
 * The case page's meeting panel, as board DqSocialDomain draws Multidisciplinair overleg.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseMeeting
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseMeeting;

use OCA\Dossiq\Service\CaseMeeting\CaseMeetingPanel;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */
class CaseMeetingPanelTest extends TestCase {
	/**
	 * An IL10N that fills its placeholders in Dutch, as the reader sees them.
	 *
	 * @return IL10N The translator.
	 */
	private function dutch(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []): string {
				return vsprintf(str_replace('(external)', '(extern)', $text), $parameters);
			}
		);

		return $l10n;
	}//end dutch()

	/**
	 * The family's meeting of the jeugdwet example set.
	 *
	 * @param string $shared The shared-data value.
	 *
	 * @return array<string, mixed> The meeting.
	 */
	private static function meeting(string $shared = 'alleen-anonimiseerde-summary'): array {
		return [
			'id'                 => 'm-1',
			'consultationDate'   => '2026-11-12T10:00:00+01:00',
			'participants'       => [
				['name' => 'Jeugdconsulent', 'organisation' => 'Gemeente', 'extern' => false, 'consentParticipationByClient' => true],
				['name' => 'Schoolmaatschappelijk werker', 'organisation' => 'Scholengemeenschap De Linde', 'extern' => true, 'consentParticipationByClient' => false],
				['name' => 'Jeugdarts', 'organisation' => 'GGD', 'extern' => true, 'consentParticipationByClient' => true],
			],
			'minutes'            => 'De jeugdige, leeftijd 16, laat gedragsproblemen zien.',
			'gedeeldeGegevens'   => $shared,
		];
	}//end meeting()

	/**
	 * The board's participants line: the first role as written, the others lowercase, externals with their organisation.
	 *
	 * @return void
	 */
	public function testTheParticipantsReadAsOneLineWithTheExternalsMarked(): void {
		$panel = CaseMeetingPanel::panel(meeting: self::meeting(), l10n: $this->dutch());

		self::assertSame('m-1', $panel['meeting'][0]['id']);
		self::assertSame('2026-11-12T10:00:00+01:00', $panel['meeting'][0]['consultationDate']);
		self::assertSame(
			'Jeugdconsulent · schoolmaatschappelijk werker, Scholengemeenschap De Linde (extern) · jeugdarts, GGD (extern)',
			$panel['meeting'][0]['participantsLine']
		);
	}//end testTheParticipantsReadAsOneLineWithTheExternalsMarked()

	/**
	 * Consent per external party: the school without, the GGD with; the municipality is not an external party.
	 *
	 * @return void
	 */
	public function testEachExternalPartyIsListedByItsConsent(): void {
		$panel = CaseMeetingPanel::panel(meeting: self::meeting(), l10n: $this->dutch());

		self::assertSame([['organisation' => 'Scholengemeenschap De Linde']], $panel['withoutConsent']);
		self::assertSame([['organisation' => 'GGD', 'consentText' => 'GGD: consent present.', 'sharedText' => '']], $panel['withConsent']);
	}//end testEachExternalPartyIsListedByItsConsent()

	/**
	 * A party with consent reads until when it holds and what was shared, from the client's consent naming it
	 * (board DqSocialDomain: "GGD: consent present, valid until 1 May 2027"). A withdrawn consent names nobody.
	 *
	 * @return void
	 */
	public function testAConsentingPartyReadsItsConsentsEndAndWhatWasShared(): void {
		$l10n = $this->dutch();
		$l10n->method('l')->willReturnCallback(
			static fn (string $type, mixed $data): string => ($data instanceof \DateTimeInterface) ? $data->format('j F Y') : ''
		);
		$consents = [
			['recipientParties' => ['GGD Hollands Noorden'], 'validTo' => '2027-01-01', 'tegegevens' => ['oud'], 'withdrawn' => true],
			['recipientParties' => ['Scholengemeenschap De Linde'], 'validTo' => '2027-06-01'],
			['recipientParties' => ['GGD Hollands Noorden', 'huisarts'], 'validTo' => '2027-05-01', 'tegegevens' => ['school absence', 'support plan']],
		];

		$panel = CaseMeetingPanel::panel(meeting: self::meeting(), l10n: $l10n, consents: $consents);

		self::assertSame(
			[['organisation' => 'GGD', 'consentText' => 'GGD: consent present, valid until 1 May 2027.', 'sharedText' => 'Shared: school absence and support plan.']],
			$panel['withConsent']
		);
		self::assertSame([['organisation' => 'Scholengemeenschap De Linde']], $panel['withoutConsent']);
		self::assertNull(CaseMeetingPanel::consentFor(party: 'Politie', consents: $consents));
	}//end testAConsentingPartyReadsItsConsentsEndAndWhatWasShared()

	/**
	 * The report goes under the anonymised heading only when only a summary was shared.
	 *
	 * @return void
	 */
	public function testTheReportIsHeadedByWhatWasShared(): void {
		$anonymised = CaseMeetingPanel::panel(meeting: self::meeting(), l10n: $this->dutch());
		self::assertSame([['minutes' => 'De jeugdige, leeftijd 16, laat gedragsproblemen zien.']], $anonymised['anonymisedReport']);
		self::assertSame([], $anonymised['report']);

		$full = CaseMeetingPanel::panel(meeting: self::meeting(shared: 'alle-gegevens'), l10n: $this->dutch());
		self::assertSame([], $full['anonymisedReport']);
		self::assertCount(1, $full['report']);
	}//end testTheReportIsHeadedByWhatWasShared()

	/**
	 * A reader who may not read the report gets the meeting without one.
	 *
	 * @return void
	 */
	public function testAMeetingReadWithoutItsReportShowsNoReport(): void {
		$meeting = self::meeting();
		unset($meeting['minutes'], $meeting['gedeeldeGegevens']);

		$panel = CaseMeetingPanel::panel(meeting: $meeting, l10n: $this->dutch());

		self::assertSame([], $panel['report']);
		self::assertSame([], $panel['anonymisedReport']);
		self::assertCount(1, $panel['meeting']);
	}//end testAMeetingReadWithoutItsReportShowsNoReport()

	/**
	 * A meeting with its time is drawn at that time, as board DqSocialDomain
	 * writes it ("12 nov 2026, 10:00"); without one it stays a day, and the
	 * later time of one day is the latest meeting.
	 *
	 * @return void
	 */
	public function testAMeetingWithItsTimeIsDrawnAtThatTime(): void {
		self::assertSame('2026-11-12T10:00', CaseMeetingPanel::when(meeting: ['consultationDate' => '2026-11-12', 'consultationTime' => '10:00']));
		self::assertSame('2026-11-12', CaseMeetingPanel::when(meeting: ['consultationDate' => '2026-11-12']));
		self::assertSame('2026-11-12', CaseMeetingPanel::when(meeting: ['consultationDate' => '2026-11-12', 'consultationTime' => 'morning']));

		$panel = CaseMeetingPanel::panel(meeting: ['id' => 'm', 'consultationDate' => '2026-11-12', 'consultationTime' => '10:00'], l10n: $this->dutch());
		self::assertSame('2026-11-12T10:00', $panel['meeting'][0]['consultationDate']);

		$latest = CaseMeetingPanel::latest(
			meetings: [
				['id' => 'morning', 'consultationDate' => '2026-11-12', 'consultationTime' => '09:00'],
				['id' => 'afternoon', 'consultationDate' => '2026-11-12', 'consultationTime' => '14:30'],
			]
		);
		self::assertSame('afternoon', $latest['id'] ?? null);
	}//end testAMeetingWithItsTimeIsDrawnAtThatTime()

	/**
	 * The latest meeting by date is the one drawn; no meeting is an empty panel.
	 *
	 * @return void
	 */
	public function testTheLatestMeetingIsDrawnAndNoMeetingDrawsNothing(): void {
		$latest = CaseMeetingPanel::latest(
			meetings: [
				['id' => 'a', 'consultationDate' => '2026-10-01'],
				['id' => 'b', 'consultationDate' => '2026-11-12T10:00:00+01:00'],
				['id' => 'c', 'consultationDate' => '2026-09-30'],
			]
		);
		self::assertSame('b', $latest['id'] ?? null);

		self::assertNull(CaseMeetingPanel::latest(meetings: []));
		self::assertSame(
			['meeting' => [], 'report' => [], 'anonymisedReport' => [], 'withoutConsent' => [], 'withConsent' => []],
			CaseMeetingPanel::panel(meeting: null, l10n: $this->dutch())
		);
	}//end testTheLatestMeetingIsDrawnAndNoMeetingDrawsNothing()
}//end class
