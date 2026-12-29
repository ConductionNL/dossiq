<?php

/**
 * Dossiq ending write.
 *
 * The shape of what an ending writes on a case: the refusal for a case without
 * a status, the status it is saved with, its journal entry and its status record.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;

/**
 * What an ending writes, under the edges lifecycle or not.
 *
 * @spec openspec/specs/case-management/spec.md
 */
final class EndingWrite {

	/**
	 * Constructor.
	 *
	 * @param bool $underEdges Whether a status is only reached along an edge, so an off-edge landing moves afterwards.
	 */
	public function __construct(
		private readonly bool $underEdges,
	) {
	}//end __construct()

	/**
	 * Refuse to end a case that has no status under the edges lifecycle.
	 *
	 * Under the edges a status is only reached along an edge, and a case with no
	 * status stands on none, so OpenRegister would stop the save with a raw hook
	 * refusal. Say what is wrong instead.
	 *
	 * @param array<string, mixed> $ending The act, its request and its landing.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the case has no status.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function refuseWithoutStatus(array $ending): void {
		if ($this->underEdges === true && $ending['from'] === '') {
			throw new RefusedException(
				rule: 'case-has-no-status',
				sentence: 'This case has no status yet, so it cannot be ended. Give it its first status first.',
				status: RefusedException::STATUS_REFUSED,
			);
		}
	}//end refuseWithoutStatus()

	/**
	 * Whether the ending lands on a status the case may not reach along an edge.
	 *
	 * @param array<string, mixed> $ending The act, its request and its landing.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function offTheEdges(array $ending): bool {
		return ($this->underEdges === true && $ending['from'] !== '' && $ending['from'] !== $ending['status']);
	}//end offTheEdges()

	/**
	 * The case to save: under the edges lifecycle the ending is saved with the status unchanged.
	 *
	 * An ending may skip phases, so the status moves off the edges afterwards
	 * (design D-6 of case-status-on-the-openregister-edges-lifecycle), as a reopen does.
	 *
	 * @param array<string, mixed> $case   The ended case.
	 * @param array<string, mixed> $ending The act, its request and its landing.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function heldStatus(array $case, array $ending): array {
		if ($this->offTheEdges(ending: $ending) === true) {
			$case['status'] = $ending['from'];
		}

		return $case;
	}//end heldStatus()

	/**
	 * The journal entry the ending writes.
	 *
	 * @param array<string, mixed> $ending The act, its request and its landing.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function journalEntry(array $ending): array {
		return [
			'type' => $ending['act'],
			'reason' => $ending['reason'],
			'resultType' => $ending['resultTypeId'],
			'skippedPhases' => $ending['skippedPhases'],
			'besluit' => ($ending['act'] === 'finish'),
		];
	}//end journalEntry()

	/**
	 * The status move the ending records.
	 *
	 * @param array<string, mixed> $ending The act, its request and its landing.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function statusMove(array $ending): array {
		return [
			'caseId' => $ending['caseId'],
			'toStatus' => $ending['status'],
			'fromStatus' => $ending['from'],
			'label' => ucfirst($ending['act']),
			'comment' => $ending['reason'],
		];
	}//end statusMove()
}//end class
