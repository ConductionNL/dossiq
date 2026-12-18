<?php

/**
 * Dossiq Statutory Entry Tags.
 *
 * Configuration of the objection procedure's entries on a record's audit
 * trail: the action prefix every entry carries and the canonical Awb / AVG
 * tags (REQ-BH-8). RecordEntryTrail writes any entry generically; what makes
 * an entry an objection entry lives here, the same shape as HeldCaseRecords
 * for the legal hold. Every downstream consumer reads these exact values.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Audit;

/**
 * The action prefix and Awb / AVG tags of the objection procedure's entries.
 *
 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
 */
final class StatutoryEntryTags {

	/**
	 * The action prefix of every objection entry.
	 */
	public const ACTION_PREFIX = 'dossiq.bezwaar.';

	/**
	 * Awb art. 7:2 — hearing scheduled / invitation sent.
	 */
	public const TAG_SCHEDULED = 'awb-art-7:2';

	/**
	 * Awb art. 7:2 — invitation dispatched to an invitee.
	 */
	public const TAG_INVITATION_SENT = 'awb-art-7:2';

	/**
	 * Awb art. 7:3 — bezwaarmaker waived the hoorrecht.
	 */
	public const TAG_WAIVER = 'awb-art-7:3';

	/**
	 * Awb art. 7:4 — inspection of the file (inzage).
	 */
	public const TAG_INSPECTION = 'awb-art-7:4';

	/**
	 * Awb art. 7:6 — a confidential document was withheld.
	 */
	public const TAG_CONFIDENTIAL_WITHELD = 'awb-art-7:6';

	/**
	 * Awb art. 7:7 — verslaglegging (minutes / attendance record).
	 */
	public const TAG_VERSLAG = 'awb-art-7:7';

	/**
	 * Awb art. 7:13 — referral to the bezwaaradviescommissie.
	 */
	public const TAG_BAC_REFERRAL = 'awb-art-7:13';

	/**
	 * AVG art. 6 — consent basis for an audio recording.
	 */
	public const TAG_RECORDING_CONSENT = 'avg-art-6';
}//end class
