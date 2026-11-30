<?php

/**
 * Dossiq SubstitutionRegisteredText.
 *
 * The wording of a `substitution_registered` notification, for whichever
 * party reads it. Kept beside the Notifier rather than in it, so the Notifier
 * stays a dispatcher over its subjects.
 *
 * @category Notification
 * @package  OCA\Dossiq\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#requirement-substitution-records-must-be-first-class-openregister-objects
 */

declare(strict_types=1);

namespace OCA\Dossiq\Notification;

use OCP\IL10N;

/**
 * Words a registered substitution for the substitute or the absentee.
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#requirement-substitution-records-must-be-first-class-openregister-objects
 */
class SubstitutionRegisteredText {

	/**
	 * The [subject, message] pair for the reader the notification names.
	 *
	 * `role` says who is reading: the substitute learns whom they cover and
	 * until when, the absentee learns who covers them. Every parameter can be
	 * missing, and the message then still says where to look.
	 *
	 * @param array<string, mixed> $subjectRaw The subject parameters (`role`, `absentee`, `substitute`, `startDate`, `endDate`).
	 * @param IL10N                $l          The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#handler-registers-their-own-substitution
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md#coordinator-registers-a-substitution-on-behalf-of-an-absent-handler
	 */
	public function render(array $subjectRaw, IL10N $l): array {
		$start = trim((string)($subjectRaw['startDate'] ?? ''));
		$end = trim((string)($subjectRaw['endDate'] ?? ''));

		if (($subjectRaw['role'] ?? '') === 'absentee') {
			return $this->forAbsentee(substitute: trim((string)($subjectRaw['substitute'] ?? '')), start: $start, end: $end, l: $l);
		}

		return $this->forSubstitute(absentee: trim((string)($subjectRaw['absentee'] ?? '')), start: $start, end: $end, l: $l);
	}//end render()

	/**
	 * The absentee's wording: who covers them, and when.
	 *
	 * @param string $substitute The waarnemer.
	 * @param string $start      The first day.
	 * @param string $end        The last day.
	 * @param IL10N  $l          The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 */
	private function forAbsentee(string $substitute, string $start, string $end, IL10N $l): array {
		$subject = $l->t('A substitute was registered for you');
		if ($substitute === '' || $start === '' || $end === '') {
			return [$subject, $l->t('Open your substitution settings to see who covers your work.')];
		}

		return [$subject, $l->t('%1$s covers your work from %2$s through %3$s.', [$substitute, $start, $end])];
	}//end forAbsentee()

	/**
	 * The substitute's wording: whom they cover, and when.
	 *
	 * @param string $absentee The handler being covered.
	 * @param string $start    The first day.
	 * @param string $end      The last day.
	 * @param IL10N  $l        The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 */
	private function forSubstitute(string $absentee, string $start, string $end, IL10N $l): array {
		$subject = $l->t('You were registered as substitute');
		if ($absentee === '' || $start === '' || $end === '') {
			return [$subject, $l->t('Open My work to see the work you cover.')];
		}

		return [
			$subject,
			$l->t('You cover %1$s from %2$s through %3$s. Their open work shows in your My work.', [$absentee, $start, $end]),
		];
	}//end forSubstitute()
}//end class
