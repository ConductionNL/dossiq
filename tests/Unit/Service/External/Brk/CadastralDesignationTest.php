<?php

/**
 * The cadastral designation a BRK lookup is asked for.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Brk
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

namespace OCA\Dossiq\Tests\Unit\Service\External\Brk;

use OCA\Dossiq\Service\External\Brk\CadastralDesignation;
use PHPUnit\Framework\TestCase;

/**
 * Municipality code, section and parcel number are required; the sequence number is optional.
 *
 * @covers \OCA\Dossiq\Service\External\Brk\CadastralDesignation
 */
final class CadastralDesignationTest extends TestCase {

	/**
	 * Without a sequence number it stays null.
	 *
	 * @return void
	 */
	public function testTheSequenceNumberIsOptional(): void {
		$designation = new CadastralDesignation(municipalityCode: 'VBSTD', section: 'A', parcelNumber: '1234');

		self::assertSame(expected: 'VBSTD', actual: $designation->municipalityCode);
		self::assertSame(expected: 'A', actual: $designation->section);
		self::assertSame(expected: '1234', actual: $designation->parcelNumber);
		self::assertNull(actual: $designation->sequenceNumber);
	}//end testTheSequenceNumberIsOptional()

	/**
	 * Every part given is carried as given.
	 *
	 * @return void
	 */
	public function testEveryPartIsCarried(): void {
		$designation = new CadastralDesignation(municipalityCode: 'VBSTD', section: 'A', parcelNumber: '1234', sequenceNumber: 'A0001');

		self::assertSame(
			expected: ['VBSTD', 'A', '1234', 'A0001'],
			actual: [$designation->municipalityCode, $designation->section, $designation->parcelNumber, $designation->sequenceNumber]
		);
	}//end testEveryPartIsCarried()
}//end class
