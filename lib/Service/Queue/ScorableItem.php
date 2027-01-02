<?php

/**
 * Dossiq ScorableItem
 *
 * What the urgency rule scores one item on: its deadline, its priority, its last activity and the profile.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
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
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

/**
 * What the urgency rule scores one item on: its deadline, its priority, its last activity and the profile.
 *
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */
final class ScorableItem {
	/**
	 * Constructor.
	 *
	 * @param string|null         $deadline      Resolved deadline (Y-m-d or parseable date), or null.
	 * @param string              $priority      Priority value (low/normal/high/urgent), any casing.
	 * @param string|null         $referenceDate The last activity on the item, or null for no idle part.
	 * @param UrgencyProfile|null $profile       Thresholds and weights; null scores with the defaults.
	 */
	public function __construct(
		public readonly ?string $deadline,
		public readonly string $priority,
		public readonly ?string $referenceDate = null,
		public readonly ?UrgencyProfile $profile = null,
	) {
	}//end __construct()
}//end class
