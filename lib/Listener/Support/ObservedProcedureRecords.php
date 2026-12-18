<?php

/**
 * Dossiq Observed Procedure Records.
 *
 * Configuration of the objection procedure for the record lifecycle
 * observer: the schemas whose create and update events it logs, and which
 * the boot-time subscription narrows it to. RecordLifecycleObserver and
 * NarrowedSubscriptionRegistrar are generic; this list is what makes them
 * watch the objection procedure's records.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Support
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
 * @spec openspec/specs/bezwaar-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

/**
 * The schemas the record lifecycle observer watches.
 *
 * @spec openspec/specs/bezwaar-lifecycle/spec.md
 */
final class ObservedProcedureRecords {

	/**
	 * Schema slugs of the objection procedure's records.
	 *
	 * @var array<int, string>
	 */
	public const SCHEMAS = [
		'objectionProceeding',
		'objection',
		'hearingSession',
		'advisoryReport',
		'decision',
	];
}//end class
