<?php

/**
 * Dossiq shipped stamp: what a ledger row recorded about a shipped object.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Starter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Starter;

/**
 * The stamps a shipped object was recorded with, used to tell whether it is untouched.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
final class ShippedStamp {
	/**
	 * Constructor.
	 *
	 * @param string             $fingerprint        The stamp of the object as stored.
	 * @param string             $shippedFingerprint The stamp of the row as it shipped.
	 * @param array<int, string> $shippedKeys        The keys the package ships; none skips the second check.
	 * @param string             $stampedAt          When the stamp was written; empty skips the third check.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $fingerprint,
		public readonly string $shippedFingerprint,
		public readonly array $shippedKeys = [],
		public readonly string $stampedAt = '',
	) {
	}//end __construct()
}//end class
