<?php

/**
 * Dossiq lens properties: the read-only fields OpenRegister computes through a relation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

/**
 * The lens keys each schema of the shipped register declares.
 *
 * A lens (`configuration.x-openregister-lenses`) is filled on read and refused on
 * write: OpenRegister rejects any save that names a lens key, whatever its value.
 * A read-merge-save therefore drops these keys before it writes. The register test
 * keeps this map equal to what the shipped register declares.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
final class LensProperties {

	/**
	 * Schema slug => its lens keys, sorted.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const PROPERTIES = [
		'caseObject' => ['objectStatus', 'objectTitle'],
	];
}//end class
