<?php

/**
 * A parcel's cadastral designation: municipality code, section, parcel number and the optional apartment-right sequence number.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\External\Brk
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\External\Brk;

/**
 * A parcel's cadastral designation (kadastrale aanduiding), as a BRK lookup is asked for it.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class CadastralDesignation {
	/**
	 * Constructor.
	 *
	 * @param string      $municipalityCode The cadastral municipality code (kadastrale gemeentecode)
	 * @param string      $section          The section (sectie), 1-2 letters
	 * @param string      $parcelNumber     The parcel number (perceelnummer), 1-5 digits
	 * @param string|null $sequenceNumber   The optional apartment-right sequence number (`A` + 1-4 digits)
	 */
	public function __construct(
		public readonly string $municipalityCode,
		public readonly string $section,
		public readonly string $parcelNumber,
		public readonly ?string $sequenceNumber = null,
	) {
	}//end __construct()
}//end class
