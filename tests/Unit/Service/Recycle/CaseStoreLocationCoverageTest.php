<?php

/**
 * CaseStoreLocation value test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Recycle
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
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Recycle;

use OCA\Dossiq\Service\Recycle\CaseStoreLocation;
use PHPUnit\Framework\TestCase;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Where a case is stored: the object service, the register and the case schema, as given.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Recycle\CaseStoreLocation::class)]
class CaseStoreLocationCoverageTest extends TestCase {

	/**
	 * The location holds exactly the store, register and schema it was given.
	 *
	 * @return void
	 */
	public function testTheLocationHoldsWhatItWasGiven(): void {
		$objectService = new stdClass();

		$location = new CaseStoreLocation(objectService: $objectService, register: 'dossiq', schema: 'case');

		$this->assertSame(expected: $objectService, actual: $location->objectService);
		$this->assertSame(expected: 'dossiq', actual: $location->register);
		$this->assertSame(expected: 'case', actual: $location->schema);
	}//end testTheLocationHoldsWhatItWasGiven()
}//end class
