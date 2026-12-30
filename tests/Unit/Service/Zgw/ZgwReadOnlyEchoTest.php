<?php

/**
 * Unit tests for ZgwReadOnlyEcho.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwReadOnlyEcho;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for an update that echoes the derived zaak deadline (REQ-ZBR-024).
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwReadOnlyEcho::class)]
class ZgwReadOnlyEchoTest extends TestCase {

	private const ZAAK = ['zgwResource' => 'zaak'];

	/**
	 * An echo of the stored day, spelled as a date-time, is written as the stored value.
	 *
	 * @return void
	 */
	public function testAnEchoOfTheStoredDayIsTheStoredValue(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['title' => 'Nieuw', 'deadline' => '2026-12-31T00:00:00+00:00'],
			existing: ['title' => 'Oud', 'deadline' => '2026-12-31'],
			mappingConfig: self::ZAAK
		);

		self::assertSame(expected: ['title' => 'Nieuw', 'deadline' => '2026-12-31'], actual: $data);
	}//end testAnEchoOfTheStoredDayIsTheStoredValue()

	/**
	 * Another date is not dropped: it reaches the store as sent, which refuses it.
	 *
	 * @return void
	 */
	public function testAnotherDateReachesTheStoreAsSent(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['deadline' => '2027-01-15'],
			existing: ['deadline' => '2026-12-31'],
			mappingConfig: self::ZAAK
		);

		self::assertSame(expected: ['deadline' => '2027-01-15'], actual: $data);
	}//end testAnotherDateReachesTheStoreAsSent()

	/**
	 * A date where the case holds none is a change.
	 *
	 * @return void
	 */
	public function testADateWhereTheCaseHoldsNoneIsAChange(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['deadline' => '2026-12-31'],
			existing: ['deadline' => null],
			mappingConfig: self::ZAAK
		);

		self::assertSame(expected: ['deadline' => '2026-12-31'], actual: $data);
	}//end testADateWhereTheCaseHoldsNoneIsAChange()

	/**
	 * A value that names no date is never taken for an echo of another spelling.
	 *
	 * @return void
	 */
	public function testANonDateIsNotAnEcho(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['deadline' => 'morgen'],
			existing: ['deadline' => 'morgen '],
			mappingConfig: self::ZAAK
		);

		self::assertSame(expected: ['deadline' => 'morgen'], actual: $data);
	}//end testANonDateIsNotAnEcho()

	/**
	 * Another resource is left alone.
	 *
	 * @return void
	 */
	public function testAnotherResourceIsLeftAlone(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['deadline' => '2026-12-31T10:00:00Z'],
			existing: ['deadline' => '2026-12-31'],
			mappingConfig: ['zgwResource' => 'besluit']
		);

		self::assertSame(expected: ['deadline' => '2026-12-31T10:00:00Z'], actual: $data);
	}//end testAnotherResourceIsLeftAlone()

	/**
	 * A create (no stored object) is left alone.
	 *
	 * @return void
	 */
	public function testACreateIsLeftAlone(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['deadline' => '2026-12-31T10:00:00Z'],
			existing: null,
			mappingConfig: self::ZAAK
		);

		self::assertSame(expected: ['deadline' => '2026-12-31T10:00:00Z'], actual: $data);
	}//end testACreateIsLeftAlone()

	/**
	 * An update that does not carry the field gets no field added.
	 *
	 * @return void
	 */
	public function testABodyWithoutTheFieldGetsNone(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['title' => 'x'],
			existing: ['deadline' => '2026-12-31'],
			mappingConfig: self::ZAAK
		);

		self::assertSame(expected: ['title' => 'x'], actual: $data);
	}//end testABodyWithoutTheFieldGetsNone()

	/**
	 * A mapping may name its own echoed fields.
	 *
	 * @return void
	 */
	public function testAMappingNamesItsOwnFields(): void {
		$data = (new ZgwReadOnlyEcho())->applyTo(
			data: ['due' => '2026-12-31 08:00:00'],
			existing: ['due' => '2026-12-31'],
			mappingConfig: ['zgwResource' => 'besluit', 'readOnlyEcho' => ['due']]
		);

		self::assertSame(expected: ['due' => '2026-12-31'], actual: $data);
	}//end testAMappingNamesItsOwnFields()
}//end class
