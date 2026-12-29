<?php

/**
 * Whether a recorded consent names an external party among its recipients.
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

use OCA\Dossiq\Service\CaseMeeting\ConsentRecipients;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */
#[CoversClass(\OCA\Dossiq\Service\CaseMeeting\ConsentRecipients::class)]
class ConsentRecipientsTest extends TestCase {

	/**
	 * Either name may hold the other, ignoring case and surrounding spaces.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public function testARecipientMatchesWhenEitherNameHoldsTheOther(): void {
		$recipients = new ConsentRecipients();
		$consent    = ['recipientParties' => ['  Jeugdarts, GGD  ']];

		self::assertTrue(condition: $recipients->namesParty(consent: $consent, wanted: 'ggd'));
		self::assertTrue(condition: $recipients->namesParty(consent: $consent, wanted: 'jeugdarts, ggd regio utrecht'));
		self::assertFalse(condition: $recipients->namesParty(consent: $consent, wanted: 'politie'));
	}//end testARecipientMatchesWhenEitherNameHoldsTheOther()

	/**
	 * A blank recipient names nobody, and a consent without recipients names nobody.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public function testABlankOrMissingRecipientNamesNobody(): void {
		$recipients = new ConsentRecipients();

		self::assertFalse(condition: $recipients->namesParty(consent: ['recipientParties' => ['', '   ']], wanted: 'ggd'));
		self::assertFalse(condition: $recipients->namesParty(consent: [], wanted: 'ggd'));
	}//end testABlankOrMissingRecipientNamesNobody()

	/**
	 * A withdrawn consent, or an entry that is not a consent, does not stand for the party.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public function testOnlyAStandingConsentCounts(): void {
		$recipients = new ConsentRecipients();
		$consent    = ['recipientParties' => ['GGD']];

		self::assertTrue(condition: $recipients->isStandingFor(consent: $consent, wanted: 'ggd'));
		self::assertTrue(condition: $recipients->isStandingFor(consent: $consent + ['withdrawn' => false], wanted: 'ggd'));
		self::assertFalse(condition: $recipients->isStandingFor(consent: $consent + ['withdrawn' => true], wanted: 'ggd'));
		self::assertFalse(condition: $recipients->isStandingFor(consent: 'GGD', wanted: 'ggd'));
		self::assertFalse(condition: $recipients->isStandingFor(consent: $consent, wanted: 'politie'));
	}//end testOnlyAStandingConsentCounts()
}//end class
