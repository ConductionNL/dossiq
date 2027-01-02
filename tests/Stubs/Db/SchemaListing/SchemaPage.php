<?php

/**
 * Test stub for OCA\OpenRegister\Db\SchemaListing\SchemaPage.
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Stubs\Db\SchemaListing
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaListing;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Stub: One page of a schema listing.
 */
final class SchemaPage {

	/**
	 * Constructor.
	 *
	 * @param ListQuery $query        The limit, offset and filters.
	 * @param bool      $multitenancy Whether the organisation filter applies.
	 */
	public function __construct(
		public readonly ListQuery $query,
		public readonly bool $multitenancy,
	) {
	}//end __construct()
}//end class
