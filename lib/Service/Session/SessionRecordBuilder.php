<?php

/**
 * Dossiq session record builder.
 *
 * Builds the records a session is saved as: the planned session with its
 * inspection window and stamped invitees, and the waived session with the
 * reason it was waived. It reads nothing and writes nothing.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Session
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
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Session;

use InvalidArgumentException;

/**
 * The records a planned or waived session is saved as.
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md
 */
class SessionRecordBuilder {

	/**
	 * The trimmed reason of a waiver, refused when it is empty or the case or its recorder is not named.
	 *
	 * @param string                $reason Why it was waived.
	 * @param array{string, string} $named  The case and who records the waiver.
	 *
	 * @return string The trimmed reason.
	 *
	 * @throws InvalidArgumentException When the reason, the case or the recorder is empty.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
	 */
	public function waiverReason(string $reason, array $named): string {
		$reason = trim($reason);
		if ($reason === '') {
			throw new InvalidArgumentException('Say why the session is waived.');
		}

		if (trim($named[0]) === '' || trim($named[1]) === '') {
			throw new InvalidArgumentException('Name the case and who records the waiver.');
		}

		return $reason;
	}//end waiverReason()

	/**
	 * The planned session: its inspection window, its invitees stamped, and its planned status.
	 *
	 * @param SessionWrite $write The session being planned.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
	 */
	public function plannedRecord(SessionWrite $write): array {
		$rules = $write->definition->rules();
		$deadline = $rules->inspectionDeadline(scheduled: $write->scheduled);
		$available = $write->now->setTime(0, 0, 0);
		if ($available > $deadline) {
			$available = $deadline;
		}

		return array_merge(
			$write->payload,
			$this->sessionHead(write: $write),
			[
				'scheduledDate'           => $write->scheduled->format(DATE_ATOM),
				'chairperson'             => $write->chairpersonId,
				'invitees'                => $rules->stampInvitees(invitees: $write->invitees, when: $write->now),
				'inspectionAvailableFrom' => $available->format('Y-m-d'),
				'inspectionDeadline'      => $deadline->format('Y-m-d'),
				'status'                  => $write->definition->status(step: 'planned'),
				'hearingWaived'           => false,
				'recordingConsent'        => ($write->payload['recordingConsent'] ?? 'not_requested'),
			]
		);
	}//end plannedRecord()

	/**
	 * The waived session: held today on paper, with the reason it was waived.
	 *
	 * @param SessionWrite $write  The session being waived.
	 * @param string       $reason Why it is waived, trimmed.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
	 */
	public function waivedRecord(SessionWrite $write, string $reason): array {
		return array_merge(
			$write->payload,
			$this->sessionHead(write: $write),
			[
				'scheduledDate'           => $write->now->format(DATE_ATOM),
				'chairperson'             => $write->chairpersonId,
				'invitees'                => ($write->payload['invitees'] ?? []),
				'inspectionAvailableFrom' => $write->now->format('Y-m-d'),
				'inspectionDeadline'      => $write->now->format('Y-m-d'),
				'status'                  => $write->definition->status(step: 'waived'),
				'hearingWaived'           => true,
				'waiverReason'            => $reason,
			]
		);
	}//end waivedRecord()

	/**
	 * The fields every session record opens with: its case, its key and its title.
	 *
	 * @param SessionWrite $write The session being written.
	 *
	 * @return array<string, string>
	 */
	private function sessionHead(SessionWrite $write): array {
		return [
			'case'       => $write->caseId,
			'sessionKey' => $write->definition->key,
			'title'      => $write->definition->label,
		];
	}//end sessionHead()
}//end class
