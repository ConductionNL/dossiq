<?php

/**
 * The item arrival marker flags requested items as received, stamping the moment only on a new arrival.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\ItemArrivalMarker;
use PHPUnit\Framework\TestCase;

class ItemArrivalMarkerTest extends TestCase {

	private function marker(array $received): ItemArrivalMarker {
		return new ItemArrivalMarker($received, new DateTimeImmutable('2026-12-27T10:00:00+00:00'));
	}

	public function testAnItemThatArrivedIsMarkedReceivedWithTheMoment(): void {
		$row = $this->marker(['  Paspoort '])->mark(['item' => 'paspoort']);

		$this->assertSame('paspoort', $row['item']);
		$this->assertTrue($row['received']);
		$this->assertSame('2026-12-27T10:00:00+00:00', $row['receivedAt']);
	}

	public function testAnItemThatDidNotArriveStaysOpenWithoutAMoment(): void {
		$row = $this->marker(['paspoort'])->mark(['item' => ' Loonstrook ']);

		$this->assertSame('Loonstrook', $row['item']);
		$this->assertFalse($row['received']);
		$this->assertArrayNotHasKey('receivedAt', $row);
	}

	public function testAnItemAlreadyReceivedKeepsItsOwnMoment(): void {
		$row = $this->marker(['paspoort'])->mark(['item' => 'paspoort', 'received' => true, 'receivedAt' => '2026-01-01T00:00:00+00:00']);

		$this->assertTrue($row['received']);
		$this->assertSame('2026-01-01T00:00:00+00:00', $row['receivedAt']);
	}

	public function testEmptyReceivedTextsNeverMatchAnItemWithoutAName(): void {
		$row = $this->marker(['', '   '])->mark([]);

		$this->assertFalse($row['received']);
		$this->assertSame('', $row['item']);
	}
}
