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
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/social-domain-consent-and-safeguards/tasks.md#5.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseMeeting;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IL10N;

/**
 * Board DqSocialDomain, Multidisciplinair overleg: when the meeting was, who
 * took part ("Jeugdconsulent · schoolmaatschappelijk werker, School De
 * Regenboog (extern) · jeugdarts, GGD (extern)"), for which external party the
 * client's consent is recorded and for which it is not, and the report.
 *
 * The meeting is read as the reader may read it: a reader outside the group
 * that may read the report gets the meeting without its report.
 *
 * @spec openspec/changes/social-domain-consent-and-safeguards/tasks.md#5.2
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
	 * @spec openspec/changes/social-domain-consent-and-safeguards/tasks.md#5.2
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

		return self::panel(meeting: self::latest(meetings: $meetings), l10n: $this->l10n);
	}//end describe()

	/**
	 * The meeting held last, by its date.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings of the case.
	 *
	 * @return array<string, mixed>|null The latest, or null when there is none.
	 *
	 * @spec openspec/changes/social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public static function latest(array $meetings): ?array {
		$latest = null;
		foreach ($meetings as $meeting) {
			if (is_array($meeting) === false) {
				continue;
			}

			if ($latest === null || (string)($meeting['consultationDate'] ?? '') > (string)($latest['consultationDate'] ?? '')) {
				$latest = $meeting;
			}
		}

		return $latest;
	}//end latest()

	/**
	 * The panel for one meeting, or the empty panel.
	 *
	 * @param array<string, mixed>|null $meeting The meeting.
	 * @param IL10N                     $l10n    The words on the participants line.
	 *
	 * @return array<string, list<array<string, mixed>>> The panel's lists: meeting, report, anonymisedReport, withoutConsent, withConsent.
	 *
	 * @spec openspec/changes/social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	public static function panel(?array $meeting, IL10N $l10n): array {
		$panel = ['meeting' => [], 'report' => [], 'anonymisedReport' => [], 'withoutConsent' => [], 'withConsent' => []];
		if ($meeting === null) {
			return $panel;
		}

		$participants = [];
		if (is_array($meeting['participants'] ?? null) === true) {
			$participants = $meeting['participants'];
		}

		$panel['meeting'][] = [
			'id'               => (string)($meeting['id'] ?? ''),
			'consultationDate' => (string)($meeting['consultationDate'] ?? ''),
			'participantsLine' => self::participantsLine(participants: $participants, l10n: $l10n),
		];

		foreach ($participants as $participant) {
			if (is_array($participant) === false || ($participant['extern'] ?? false) !== true) {
				continue;
			}

			$organisation = trim((string)($participant['organisation'] ?? ''));
			if ($organisation === '') {
				$organisation = trim((string)($participant['name'] ?? ''));
			}

			$key = 'withoutConsent';
			if (($participant['consentParticipationByClient'] ?? false) === true) {
				$key = 'withConsent';
			}

			$panel[$key][] = ['organisation' => $organisation];
		}

		$minutes = trim((string)($meeting['minutes'] ?? ''));
		if ($minutes !== '') {
			$key = 'report';
			if (($meeting['gedeeldeGegevens'] ?? '') === self::ANONYMISED) {
				$key = 'anonymisedReport';
			}

			$panel[$key][] = ['minutes' => $minutes];
		}

		return $panel;
	}//end panel()

	/**
	 * Who took part, in one line: the first role as written, the next ones
	 * lowercase, and an external participant with the organisation and "(extern)".
	 *
	 * @param array<int, mixed> $participants The participants.
	 * @param IL10N             $l10n         The word for an external participant.
	 *
	 * @return string The line; '' without participants.
	 *
	 * @spec openspec/changes/social-domain-consent-and-safeguards/tasks.md#5.2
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

			$organisation = trim((string)($participant['organisation'] ?? ''));
			if (($participant['extern'] ?? false) === true && $organisation !== '') {
				$name = $l10n->t('%1$s, %2$s (external)', [$name, $organisation]);
			} else if (($participant['extern'] ?? false) === true) {
				$name = $l10n->t('%s (external)', [$name]);
			}

			$parts[] = $name;
		}

		return implode(' · ', $parts);
	}//end participantsLine()
}//end class
