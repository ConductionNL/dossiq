<?php

/**
 * The address a WOZ lookup is asked for.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Woz
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\External\Woz;

use OCA\Dossiq\Service\External\Woz\WozAddress;
use PHPUnit\Framework\TestCase;

/**
 * Postcode and house number are required; the house letter and the addition are optional.
 *
 * @covers \OCA\Dossiq\Service\External\Woz\WozAddress
 */
final class WozAddressTest extends TestCase {

	/**
	 * Without a house letter or an addition both stay null.
	 *
	 * @return void
	 */
	public function testOnlyPostcodeAndHouseNumberAreRequired(): void {
		$address = new WozAddress(postcode: '1234AB', houseNumber: '10');

		self::assertSame(expected: '1234AB', actual: $address->postcode);
		self::assertSame(expected: '10', actual: $address->houseNumber);
		self::assertNull(actual: $address->houseLetter);
		self::assertNull(actual: $address->addition);
	}//end testOnlyPostcodeAndHouseNumberAreRequired()

	/**
	 * Every part given is carried as given.
	 *
	 * @return void
	 */
	public function testEveryPartIsCarried(): void {
		$address = new WozAddress(postcode: '1234AB', houseNumber: '10', houseLetter: 'A', addition: '2');

		self::assertSame(
			expected: ['1234AB', '10', 'A', '2'],
			actual: [$address->postcode, $address->houseNumber, $address->houseLetter, $address->addition]
		);
	}//end testEveryPartIsCarried()
}//end class
