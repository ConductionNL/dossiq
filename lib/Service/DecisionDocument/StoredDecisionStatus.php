<?php

/**
 * The status a stored decision document is in, read from its current and older status fields.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

/**
 * Reads the stored status of a decision document, whichever field holds it.
 *
 * A document stored before it carried `currentStatus` has only the older `status` field; a
 * draft that was already signed then is signed. Any current status the older field does not
 * know shows there as `draft`.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
final class StoredDecisionStatus {

	/**
	 * The status a stored decision document is in.
	 *
	 * @param array<string, mixed> $decision The stored decision document.
	 *
	 * @return string The stored status.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public static function of(array $decision): string {
		$current = trim((string)($decision['currentStatus'] ?? ''));
		if ($current !== '') {
			return $current;
		}

		$status = trim((string)($decision['status'] ?? ''));
		if ($status === '' || $status === 'draft') {
			if (trim((string)($decision['signedBy'] ?? '')) !== '') {
				return 'signed';
			}

			return 'draft';
		}

		return $status;
	}//end of()

	/**
	 * The patch with the older `status` field kept in step: the current status where that field knows it, else draft.
	 *
	 * @param array<string, mixed> $patch         The patch, with its `currentStatus`.
	 * @param array<int, string>   $olderStatuses The statuses the older field holds.
	 *
	 * @return array<string, mixed> The patch with `status`.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public static function withOlderField(array $patch, array $olderStatuses): array {
		$current = (string)($patch['currentStatus'] ?? 'draft');
		$patch['status'] = 'draft';
		if (in_array($current, $olderStatuses, true) === true) {
			$patch['status'] = $current;
		}

		return $patch;
	}//end withOlderField()
}//end class
