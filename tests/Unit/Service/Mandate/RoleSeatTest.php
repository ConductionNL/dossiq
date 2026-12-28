<?php

/**
 * A role seat decides which open rows still point at a mandate whose holder has changed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\RoleSeat;
use PHPUnit\Framework\TestCase;

class RoleSeatTest extends TestCase {

	private function seat(): RoleSeat {
		return new RoleSeat(holders: ['alice', 'bob'], mandateIds: ['m1']);
	}

	public function testAnOpenRowOfTheMandateAddressedToANonHolderIsStale(): void {
		$row = ['status' => 'open', 'targetMandateId' => 'm1', 'targetUserId' => 'carol'];

		$this->assertTrue($this->seat()->isStale($row));
	}

	public function testARowAddressedToACurrentHolderIsNotStale(): void {
		$row = ['status' => 'open', 'targetMandateId' => 'm1', 'targetUserId' => 'bob'];

		$this->assertFalse($this->seat()->isStale($row));
	}

	public function testAClosedRowOrAnotherMandatesRowIsNotStale(): void {
		$this->assertFalse($this->seat()->isStale(['status' => 'done', 'targetMandateId' => 'm1', 'targetUserId' => 'carol']));
		$this->assertFalse($this->seat()->isStale(['status' => 'open', 'targetMandateId' => 'm9', 'targetUserId' => 'carol']));
		$this->assertFalse($this->seat()->isStale([]));
	}

	public function testRetargetMovesTheRowToTheFirstHolderAndKeepsTheOldTarget(): void {
		$row = $this->seat()->retarget(['status' => 'open', 'targetMandateId' => 'm1', 'targetUserId' => 'carol']);

		$this->assertSame('alice', $row['targetUserId']);
		$this->assertSame('carol', $row['previousTargetUserId']);
		$this->assertSame('m1', $row['targetMandateId']);
	}
}
