<?php

/**
 * Dossiq ObjectWrite
 *
 * One object to store in a register schema: where it goes, what it holds and,
 * for an update, which object it replaces.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

/**
 * The register, schema, object and optional uuid of one save, passed as one value.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec exclude Structural value object, no functional requirement.
 */
final class ObjectWrite {
	/**
	 * Constructor.
	 *
	 * @param int|string          $register Register id, UUID or slug.
	 * @param int|string          $schema   Schema id, UUID or slug.
	 * @param array<string,mixed> $object   The object to store.
	 * @param string|null         $uuid     The UUID of the object to update, or null to create.
	 */
	public function __construct(
		public readonly int|string $register,
		public readonly int|string $schema,
		public readonly array $object,
		public readonly ?string $uuid = null,
	) {
	}//end __construct()
}//end class
