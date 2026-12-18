<?php

/**
 * What a DSO case goes through: the status change notifier, the intake case payload and the case journal,
 * and the fields a DSO status change writes, the journal entry among them.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Dso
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Dso;

use OCA\Dossiq\Service\Lifecycle\CaseJournal;

/**
 * What a DSO case goes through: the status change notifier, the intake case payload and the case journal,
 * and the fields a DSO status change writes, the journal entry among them.
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DsoCaseSteps {
	/**
	 * Constructor.
	 *
	 * @param DsoStatusChangeNotifier $notifier    Emits the VergunningStatusChanged domain event
	 * @param DsoIntakeCasePayload    $intakeCases The case an intake record becomes
	 * @param CaseJournal             $journal     The case's activity record
	 * @param DsoTriageNotice|null    $triage      Tells the triage desk about unmapped activities
	 */
	public function __construct(
		public readonly DsoStatusChangeNotifier $notifier,
		public readonly DsoIntakeCasePayload $intakeCases,
		public readonly CaseJournal $journal,
		public readonly ?DsoTriageNotice $triage = null,
	) {
	}//end __construct()

	/**
	 * The fields a transition writes: the status, the optional decision date
	 * and notes, and the journal with the change appended.
	 *
	 * @param array<string, mixed>                $case   The case.
	 * @param array<string, string|null>          $change The change: requestRef, oldStatus, newStatus, besluitdatum, notes, userId.
	 *
	 * @return array<string, mixed> The fields.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function statusChanges(array $case, array $change): array {
		$changes = ['dsoStatus' => $change['newStatus']];
		if ($change['besluitdatum'] !== null) {
			$changes['besluitdatum'] = $change['besluitdatum'];
		}

		$entry = [
			'type' => 'dsoStatusChanged',
			'userId' => $change['userId'],
			'oldStatus' => $change['oldStatus'],
			'newStatus' => $change['newStatus'],
		];
		if ($change['notes'] !== null) {
			$changes['dsoNotes'] = $change['notes'];
			$entry['note'] = $change['notes'];
		}

		$changes[CaseJournal::FIELD] = $this->journal->append(case: $case, entry: $entry)[CaseJournal::FIELD];

		return $changes;
	}//end statusChanges()
}//end class
