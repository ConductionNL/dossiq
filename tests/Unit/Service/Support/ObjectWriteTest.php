<?php

/**
 * Unit tests for ObjectWrite.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\ObjectWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An ObjectWrite carries the register, schema, object and uuid it was given.
 */
#[CoversClass(ObjectWrite::class)]
final class ObjectWriteTest extends TestCase {

	/**
	 * An update carries every value as given.
	 *
	 * @return void
	 */
	public function testAnUpdateCarriesItsValues(): void {
		$write = new ObjectWrite(register: 'dossier', schema: 7, object: ['title' => 'Kapvergunning'], uuid: 'a1b2');

		$this->assertSame('dossier', $write->register);
		$this->assertSame(7, $write->schema);
		$this->assertSame(['title' => 'Kapvergunning'], $write->object);
		$this->assertSame('a1b2', $write->uuid);
	}//end testAnUpdateCarriesItsValues()

	/**
	 * A create leaves the uuid out and reads as null.
	 *
	 * @return void
	 */
	public function testACreateHasNoUuid(): void {
		$write = new ObjectWrite(register: 3, schema: 'brpPerson', object: []);

		$this->assertNull($write->uuid);
		$this->assertSame(3, $write->register);
	}//end testACreateHasNoUuid()
}//end class
