<?php

/**
 * An address to look up WOZ objects for: postcode, house number, and the optional house letter and addition.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\External\Woz
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\External\Woz;

/**
 * An address to look up WOZ objects for: postcode, house number, and the optional house letter and addition.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class WozAddress {
	/**
	 * Constructor.
	 *
	 * @param string      $postcode    The Dutch postcode
	 * @param string      $houseNumber The house number
	 * @param string|null $houseLetter The optional house letter
	 * @param string|null $addition    The optional house number addition
	 */
	public function __construct(
		public readonly string $postcode,
		public readonly string $houseNumber,
		public readonly ?string $houseLetter = null,
		public readonly ?string $addition = null,
	) {
	}//end __construct()
}//end class
