<?php

/**
 * Test stub for OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Stubs\Db\SchemaListing
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaListing;

/**
 * Stub: The conditions of a schema listing.
 */
final class SchemaSearchConditions {

	/**
	 * Constructor.
	 *
	 * @param array $conditions The conditions, ORed together.
	 * @param array $params     The parameters of the conditions.
	 */
	public function __construct(
		public readonly array $conditions=[],
		public readonly array $params=[],
	) {
	}//end __construct()
}//end class
