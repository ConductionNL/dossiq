<?php

/**
 * The state of one refusal-ground mapping pass.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\RefusalGroundMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Unit tests for RefusalGroundMapping.
 */
#[CoversClass(\OCA\Dossiq\Repair\RefusalGroundMapping::class)]
class RefusalGroundMappingTest extends TestCase {

	/**
	 * A new mapping holds the object service and register it was given and starts with an empty tally.
	 *
	 * @return void
	 */
	public function testANewMappingHoldsItsStoreAndStartsEmpty(): void {
		$objectService = new stdClass();

		$mapping = new RefusalGroundMapping(objectService: $objectService, register: 'woo');

		self::assertSame(expected: $objectService, actual: $mapping->objectService);
		self::assertSame(expected: 'woo', actual: $mapping->register);
		self::assertSame(expected: '', actual: $mapping->schema);
		self::assertSame(expected: [], actual: $mapping->settled);
		self::assertSame(expected: ['mapped' => 0, 'failed' => 0, 'unmapped' => []], actual: $mapping->tally);
	}//end testANewMappingHoldsItsStoreAndStartsEmpty()
}//end class
