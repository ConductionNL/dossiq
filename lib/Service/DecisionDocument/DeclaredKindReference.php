<?php

/**
 * A decision kind a package declares.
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
 * @spec exclude Parameter object, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

/**
 * Which package declares the kind, its name, and the statuses an older `status` field holds.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class DeclaredKindReference {
	/**
	 * Constructor.
	 *
	 * @param string             $package       The package id (its directory).
	 * @param string             $kind          The kind's name under `decisionDocuments`.
	 * @param array<int, string> $olderStatuses The statuses the older `status` field holds.
	 */
	public function __construct(
		public readonly string $package,
		public readonly string $kind,
		public readonly array $olderStatuses=[],
	) {
	}//end __construct()
}//end class
