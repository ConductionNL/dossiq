<?php

/**
 * The latest multidisciplinary meeting of a case, as the case page's meeting panel draws it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseMeeting
 * @author   Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseMeeting;

use DateTime;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IL10N;
use Throwable;

/**
 * Board DqSocialDomain, Multidisciplinair overleg: when the meeting was, who
 * took part ("Jeugdconsulent · schoolmaatschappelijk werker, School De
 * Regenboog (extern) · jeugdarts, GGD (extern)"), for which external party the
 * client's consent is recorded and for which it is not, and the report.
 *
 * The meeting is read as the reader may read it: a reader outside the group
 * that may read the report gets the meeting without its report.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */
class CaseMeetingPanel {
	use SearchesObjects;

	/**
	 * The schema slug of a multidisciplinary meeting.
	 */
	private const SCHEMA = 'mdoOverleg';

	/**
	 * The shared-data value under which only an anonymised report leaves the meeting.
	 */
	private const ANONYMISED = 'alleen-anonimiseerde-summary';

	/**
	 * The schema slug of a client's consent to share data.
	 */
	private const CONSENT_SCHEMA = 'toestemming';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The app settings and the object service.
	 * @param IL10N           $l10n            The words on the participants line.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The panel of a case: its latest meeting and the consent per external party.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, list<array<string, mixed>>> The panel's lists: meeting, report, anonymisedReport, withoutConsent, withConsent.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public function describe(string $caseId): array {
		$objects = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objects === null || $register === '' || $caseId === '') {
			return self::panel(meeting: null, l10n: $this->l10n);
		}

		$meetings = $this->searchObjectsAsArrays(
			objectService: $objects,
			register: $register,
			schema: self::SCHEMA,
			filters: ['caseIds' => $caseId, '_limit' => 50]
		);
		$consents = $this->searchObjectsAsArrays(
			objectService: $objects,
			register: $register,
			schema: self::CONSENT_SCHEMA,
			filters: ['caseId' => $caseId, '_limit' => 50]
		);

		return self::panel(meeting: self::latest(meetings: $meetings), l10n: $this->l10n, consents: $consents);
	}//end describe()

	/**
	 * The meeting held last, by its date.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings of the case.
	 *
	 * @return array<string, mixed>|null The latest, or null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public static function latest(array $meetings): ?array {
		$latest = null;
		foreach ($meetings as $meeting) {
			if (is_array($meeting) === false) {
				continue;
			}

			if ($latest === null || self::when(meeting: $meeting) > self::when(meeting: $latest)) {
				$latest = $meeting;
			}
		}

		return $latest;
	}//end latest()

	/**
	 * When a meeting is held: its day with its time as "2026-11-27T10:00"
	 * when it has one (board DqSocialDomain writes "12 nov 2026, 10:00"),
	 * else the day alone. A day that already carries a time is kept.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return string The moment.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public static function when(array $meeting): string {
		$day    = (string)($meeting['consultationDate'] ?? '');
		$moment = $day.'T'.(string)($meeting['consultationTime'] ?? '');
		if (preg_match('/^\d{4}-\d{2}-\d{2}T([01]\d|2[0-3]):[0-5]\d$/', $moment) === 1) {
			return $moment;
		}

		return $day;
	}//end when()

	/**
	 * The panel for one meeting, or the empty panel.
	 *
	 * @param array<string, mixed>|null $meeting The meeting.
	 * @param IL10N                     $l10n    The words on the participants line.
	 * @param array<int, array<string, mixed>> $consents The case's consents, for the parties that have one.
	 *
	 * @return array<string, list<array<string, mixed>>> The panel's lists: meeting, report, anonymisedReport, withoutConsent, withConsent.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public static function panel(?array $meeting, IL10N $l10n, array $consents = []): array {
		$panel = ['meeting' => [], 'report' => [], 'anonymisedReport' => [], 'withoutConsent' => [], 'withConsent' => []];
		if ($meeting === null) {
			return $panel;
		}

		$participants = self::participantsOf(meeting: $meeting);
		$panel['meeting'][] = self::meetingRow(meeting: $meeting, participantsLine: self::participantsLine(participants: $participants, l10n: $l10n));
		$panel = array_merge($panel, self::externalParties(parties: ['participants' => $participants, 'consents' => $consents], l10n: $l10n));

		$minutes = trim((string)($meeting['minutes'] ?? ''));
		if ($minutes !== '') {
			$panel[self::minutesKey(meeting: $meeting)][] = ['minutes' => $minutes];
		}

		return $panel;
	}//end panel()

	/**
	 * The participants of a meeting.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return array<int, mixed> The participants, none when the meeting lists none.
	 */
	private static function participantsOf(array $meeting): array {
		if (is_array($meeting['participants'] ?? null) === true) {
			return $meeting['participants'];
		}

		return [];
	}//end participantsOf()

	/**
	 * The meeting entry of the panel.
	 *
	 * @param array<string, mixed> $meeting          The meeting.
	 * @param string               $participantsLine Its participants, as one line.
	 *
	 * @return array<string, string> The entry.
	 */
	private static function meetingRow(array $meeting, string $participantsLine): array {
		return [
			'id'               => (string)($meeting['id'] ?? ''),
			'consultationDate' => self::when(meeting: $meeting),
			'participantsLine' => $participantsLine,
		];
	}//end meetingRow()

	/**
	 * The panel list a meeting's minutes belong in.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 *
	 * @return string 'anonymisedReport' when only anonymised data was shared, else 'report'.
	 */
	private static function minutesKey(array $meeting): string {
		if (($meeting['gedeeldeGegevens'] ?? '') === self::ANONYMISED) {
			return 'anonymisedReport';
		}

		return 'report';
	}//end minutesKey()

	/**
	 * The organisation an external participant stands for, falling back to their name.
	 *
	 * @param array<string, mixed> $participant The participant.
	 *
	 * @return string The organisation.
	 */
	private static function organisationOf(array $participant): string {
		$organisation = trim((string)($participant['organisation'] ?? ''));
		if ($organisation === '') {
			return trim((string)($participant['name'] ?? ''));
		}

		return $organisation;
	}//end organisationOf()

	/**
	 * The external parties of a meeting, split by whether the client consented to their taking part.
	 *
	 * @param array{participants: array<int, mixed>, consents: array<int, array<string, mixed>>} $parties The meeting's
	 *                                                                                                   participants and the case's consents.
	 * @param IL10N                                                                             $l10n    The translator.
	 *
	 * @return array{withoutConsent: list<array<string, mixed>>, withConsent: list<array<string, mixed>>} The two lists.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	private static function externalParties(array $parties, IL10N $l10n): array {
		$lists = ['withoutConsent' => [], 'withConsent' => []];
		$external = array_filter($parties['participants'], static fn ($party): bool => is_array($party) === true && ($party['extern'] ?? false) === true);
		foreach ($external as $participant) {
			$organisation = self::organisationOf(participant: $participant);
			if (($participant['consentParticipationByClient'] ?? false) !== true) {
				$lists['withoutConsent'][] = ['organisation' => $organisation];
				continue;
			}

			$consent = self::consentFor(party: $organisation, consents: $parties['consents']);
			$lists['withConsent'][] = self::withConsent(organisation: $organisation, consent: $consent, l10n: $l10n);
		}

		return $lists;
	}//end externalParties()

	/**
	 * A party that has the client's consent, as the panel says it: until when the consent holds and what was shared.
	 *
	 * @param string                    $organisation The party.
	 * @param array<string, mixed>|null $consent      The client's consent naming it, or null.
	 * @param IL10N                     $l10n         The translator.
	 *
	 * @return array{organisation: string, consentText: string, sharedText: string} The entry.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	private static function withConsent(string $organisation, ?array $consent, IL10N $l10n): array {
		$validTo = trim((string)($consent['validTo'] ?? ''));
		$text    = $l10n->t('%s: consent present.', [$organisation]);
		if ($validTo !== '') {
			$text = $l10n->t('%1$s: consent present, valid until %2$s.', [$organisation, self::day(value: $validTo, l10n: $l10n)]);
		}

		$shared     = self::listed(items: (array)($consent['tegegevens'] ?? []), l10n: $l10n);
		$sharedText = '';
		if ($shared !== '') {
			$sharedText = $l10n->t('Shared: %s.', [$shared]);
		}

		return ['organisation' => $organisation, 'consentText' => $text, 'sharedText' => $sharedText];
	}//end withConsent()

	/**
	 * The client's standing consent that names a party among its recipients, or null.
	 *
	 * @param string                           $party    The party.
	 * @param array<int, array<string, mixed>> $consents The case's consents.
	 *
	 * @return array<string, mixed>|null The consent.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public static function consentFor(string $party, array $consents): array|null {
		$wanted = mb_strtolower(trim($party));
		if ($wanted === '') {
			return null;
		}

		$recipients = new ConsentRecipients();
		foreach ($consents as $consent) {
			if ($recipients->isStandingFor(consent: $consent, wanted: $wanted) === true) {
				return $consent;
			}
		}

		return null;
	}//end consentFor()

	/**
	 * Words as one list in a sentence: "a, b and c".
	 *
	 * @param array<int, mixed> $items The words.
	 * @param IL10N             $l10n  The translator.
	 *
	 * @return string The list, or '' for none.
	 */
	private static function listed(array $items, IL10N $l10n): string {
		$words = [];
		foreach ($items as $item) {
			$word = trim((string)$item);
			if ($word !== '') {
				$words[] = $word;
			}
		}
		if (count($words) < 2) {
			return ($words[0] ?? '');
		}

		$last = array_pop($words);

		return $l10n->t('%1$s and %2$s', [implode(', ', $words), $last]);
	}//end listed()

	/**
	 * A day as the reader writes it, or the value as stored when it is not a date.
	 *
	 * @param string $value The stored day.
	 * @param IL10N  $l10n  The translator.
	 *
	 * @return string The day.
	 */
	private static function day(string $value, IL10N $l10n): string {
		try {
			$written = $l10n->l('date', new DateTime($value), ['width' => 'long']);
		} catch (Throwable) {
			return $value;
		}

		if (is_string($written) === true && $written !== '') {
			return $written;
		}

		return substr($value, 0, 10);
	}//end day()

	/**
	 * Who took part, in one line: the first role as written, the next ones
	 * lowercase, and an external participant with the organisation and "(extern)".
	 *
	 * @param array<int, mixed> $participants The participants.
	 * @param IL10N             $l10n         The word for an external participant.
	 *
	 * @return string The line; '' without participants.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public static function participantsLine(array $participants, IL10N $l10n): string {
		$parts = [];
		foreach ($participants as $participant) {
			if (is_array($participant) === false) {
				continue;
			}

			$name = trim((string)($participant['name'] ?? ''));
			if ($name === '') {
				continue;
			}

			if ($parts !== []) {
				$name = mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1);
			}

			$parts[] = self::marked(participant: ['name' => $name] + $participant, l10n: $l10n);
		}

		return implode(' · ', $parts);
	}//end participantsLine()

	/**
	 * A participant's name, followed by "(external)" and the organisation when they come from outside.
	 *
	 * @param array<string, mixed> $participant The participant, `name` as it is to be written.
	 * @param IL10N                $l10n        The translator.
	 *
	 * @return string The name, marked when the participant is external.
	 */
	private static function marked(array $participant, IL10N $l10n): string {
		$name = (string)$participant['name'];
		if (($participant['extern'] ?? false) !== true) {
			return $name;
		}

		$organisation = trim((string)($participant['organisation'] ?? ''));
		if ($organisation === '') {
			return $l10n->t('%s (external)', [$name]);
		}

		return $l10n->t('%1$s, %2$s (external)', [$name, $organisation]);
	}//end marked()
}//end class
