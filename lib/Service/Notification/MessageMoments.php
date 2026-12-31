<?php

/**
 * The message moments a case save reached.
 *
 * A message template names the case event it goes out on (`emailTemplate.moment`,
 * case-type-messages-moment-channel). This reads one save of a case, the case
 * before and after it, and says which of those moments it reached, each with an
 * occurrence that tells this time from the next one (a later status change, a
 * second decision), so a message goes out once per case, moment and occurrence.
 *
 * Only the moments nothing else sends are read here: a status change, a
 * decision and the close. The receipt, a request for information and a term
 * extension already send their statutory letter (the acknowledgement, the
 * request and the extension notice); a template on those moments would be a
 * second letter for the same event (DECISION, helper-dossiq-2, 4 Dec 2026).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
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
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use OCA\Dossiq\Service\Support\ReferenceId;

/**
 * Reads which message moments a case save reached.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */
final class MessageMoments {

	/**
	 * The case moved to another status.
	 */
	public const STATUS_CHANGED = 'status-changed';

	/**
	 * A decision was recorded on the case.
	 */
	public const DECISION_MADE = 'decision-made';

	/**
	 * The case moved onto a final status.
	 */
	public const CASE_CLOSED = 'case-closed';

	/**
	 * Moments whose statutory letter dossiq already sends on its own path, so
	 * no template is sent beside it.
	 *
	 * @var array<int, string>
	 */
	public const SENT_BY_THEIR_OWN_LETTER = ['case-received', 'information-requested', 'term-extended'];

	/**
	 * The moments this save reached, in the order they happened.
	 *
	 * @param array<string, mixed>    $after   The case after the save.
	 * @param array<string, mixed>    $before  The case before it ([] when unknown).
	 * @param callable(string): bool $isFinal Whether a statusType id closes the case.
	 *
	 * @return array<int, array{moment: string, occurrence: string}> The moments and their occurrences.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
	 */
	public function reached(array $after, array $before, callable $isFinal): array {
		$moments = [];
		$status = $this->changedStatus(after: $after, before: $before);
		if ($status !== '') {
			$moments[] = ['moment' => self::STATUS_CHANGED, 'occurrence' => $this->statusOccurrence(after: $after, status: $status)];
		}

		foreach ($this->newDecisions(after: $after, before: $before) as $decision) {
			$moments[] = ['moment' => self::DECISION_MADE, 'occurrence' => $decision];
		}

		if ($status !== '' && $isFinal($status) === true) {
			$moments[] = ['moment' => self::CASE_CLOSED, 'occurrence' => ''];
		}

		return $moments;
	}//end reached()

	/**
	 * The status the save moved the case to, or '' when it did not move (or the case is new).
	 *
	 * @param array<string, mixed> $after  The case after the save.
	 * @param array<string, mixed> $before The case before it ([] when unknown).
	 *
	 * @return string The new status id, or ''.
	 */
	private function changedStatus(array $after, array $before): string {
		$status = $this->idOf(value: ($after['status'] ?? null));
		if ($before === [] || $status === $this->idOf(value: ($before['status'] ?? null))) {
			return '';
		}

		return $status;
	}//end changedStatus()

	/**
	 * The occurrence of a status change: the status, and when the case entered it if known.
	 *
	 * @param array<string, mixed> $after  The case after the save.
	 * @param string               $status The status it moved to.
	 *
	 * @return string `<status>` or `<status>@<entered at>`.
	 */
	private function statusOccurrence(array $after, string $status): string {
		$entered = ($after['currentStatusEnteredAt'] ?? '');
		if (is_scalar($entered) === true && (string)$entered !== '') {
			return $status . '@' . (string)$entered;
		}

		return $status;
	}//end statusOccurrence()

	/**
	 * The decisions on the case after the save that were not on it before.
	 *
	 * @param array<string, mixed> $after  The case after the save.
	 * @param array<string, mixed> $before The case before it.
	 *
	 * @return array<int, string> The new decision ids.
	 */
	private function newDecisions(array $after, array $before): array {
		if ($before === []) {
			return [];
		}

		$had = $this->idsOf(value: ($before['decisions'] ?? []));

		return array_values(array_diff($this->idsOf(value: ($after['decisions'] ?? [])), $had));
	}//end newDecisions()

	/**
	 * The ids in a list of references.
	 *
	 * @param mixed $value A list of ids or reference objects.
	 *
	 * @return array<int, string> The ids, each once.
	 */
	private function idsOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$ids = [];
		foreach ($value as $entry) {
			$id = $this->idOf(value: $entry);
			if ($id !== '') {
				$ids[] = $id;
			}
		}

		return array_values(array_unique($ids));
	}//end idsOf()

	/**
	 * The id of a reference.
	 *
	 * @param mixed $value An id, or an object carrying one.
	 *
	 * @return string The id, or ''.
	 */
	private function idOf(mixed $value): string {
		return (new ReferenceId())->idOf(value: $value);
	}//end idOf()
}//end class
