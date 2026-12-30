<?php

/**
 * Dossiq held case records
 *
 * The records that put a case on legal hold and take it off, in one place.
 * {@see \OCA\Dossiq\Listener\CaseLegalHoldListener} is generic (decision 182):
 * a record that opens a proceeding against a case holds the case, a record
 * that closes it, or a final status of the proceeding itself, releases it.
 * Which schemas, statuses and links those are is configuration of the
 * procedure whose proceedings suspend archiving, today only the objection
 * and appeal procedure (`bezwaar-beroep` package). The names are data: the
 * records already carry them, so renaming one needs a migration of the stored
 * rows, not an edit here alone.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Archival;

/**
 * The schemas, statuses and links of the proceedings that hold a case (objection and appeal).
 *
 * @spec openspec/specs/archief-edepot-handover/spec.md
 */
final class HeldCaseRecords {

	/**
	 * Schemas whose creation opens a proceeding against a case (places a hold).
	 *
	 * An appeal (`appeal`) opens a proceeding exactly as an objection does, and
	 * its closing record `appealDecision` is in {@see CLOSING_SCHEMAS}; without
	 * it a case under appeal stayed destruction-eligible.
	 *
	 * @var array<int, string>
	 */
	public const OPENING_SCHEMAS = ['objection', 'objectionProceeding', 'appeal'];

	/**
	 * Schemas whose creation closes a proceeding (releases the hold).
	 *
	 * @var array<int, string>
	 */
	public const CLOSING_SCHEMAS = ['objectionDecision', 'appealDecision'];

	/**
	 * The proceeding schema whose own status can close it.
	 *
	 * @var string
	 */
	public const STATUS_SCHEMA = 'objectionProceeding';

	/**
	 * Statuses of that proceeding that close it.
	 *
	 * A proceeding withdrawn, or found inadmissible without a decision record,
	 * never produces a closing record; releasing only on that record kept such
	 * a case on hold forever (decision 29 Nov 2026: release on any final status).
	 *
	 * @var array<int, string>
	 */
	public const FINAL_STATUSES = ['Handled', 'Inadmissible', 'Withdrawn'];

	/**
	 * Closing records that name their proceeding instead of the case: the fields
	 * that hold the proceeding's id, first filled one wins.
	 *
	 * A `objectionDecision` names its proceeding in `bezwaar` (its required `$ref`);
	 * `objectionProceeding` is the older key, kept as a fallback. Every other
	 * record names its case in `case`.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const CASE_VIA_PROCEEDING = ['objectionDecision' => ['bezwaar', 'objectionProceeding']];

	/**
	 * The reason recorded on a hold that is placed; `%s` is the record's schema.
	 *
	 * @var string
	 */
	public const REASON_PLACED = 'Awb-procedure (%s) geregistreerd — archivering opgeschort';

	/**
	 * The reason recorded on a hold that is released; `%s` is the record's schema.
	 *
	 * @var string
	 */
	public const REASON_RELEASED = 'Awb-procedure (%s) afgehandeld — archivering hervat';
}//end class
