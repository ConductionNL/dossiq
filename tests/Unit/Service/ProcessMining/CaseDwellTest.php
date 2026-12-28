<?php

/**
 * A case in a dwell-time report: which visits fall in the window and where the last one ends.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-07-14-process-mining-bottlenecks/tasks.md#T01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\ProcessMining;

use DateTimeImmutable;
use OCA\Dossiq\Service\ProcessMining\CaseDwell;
use OCA\Dossiq\Service\ProcessMining\DwellWindow;
use OCA\Dossiq\Service\ProcessMining\StatusVisit;
use PHPUnit\Framework\TestCase;

class CaseDwellTest extends TestCase {

	private function window(): DwellWindow {
		return new DwellWindow(
			now: new DateTimeImmutable('2026-06-30T12:00:00Z'),
			start: new DateTimeImmutable('2026-06-01T00:00:00Z'),
			end: new DateTimeImmutable('2026-06-30T23:59:59Z')
		);
	}

	public function testAdmitsAMomentInsideTheWindowIncludingBothEdges(): void {
		$dwell = new CaseDwell('case-1', null, $this->window());

		$this->assertTrue($dwell->admits(new DateTimeImmutable('2026-06-15T00:00:00Z')));
		$this->assertTrue($dwell->admits(new DateTimeImmutable('2026-06-01T00:00:00Z')));
		$this->assertTrue($dwell->admits(new DateTimeImmutable('2026-06-30T23:59:59Z')));
	}

	public function testRefusesAMomentOutsideTheWindowAndAnUnknownMoment(): void {
		$dwell = new CaseDwell('case-1', null, $this->window());

		$this->assertFalse($dwell->admits(new DateTimeImmutable('2026-05-31T23:59:59Z')));
		$this->assertFalse($dwell->admits(new DateTimeImmutable('2026-07-01T00:00:00Z')));
		$this->assertFalse($dwell->admits(null));
	}

	public function testLastExitIsTheCloseMomentOrNowWhileOpen(): void {
		$closed = new DateTimeImmutable('2026-06-10T08:00:00Z');

		$this->assertSame($closed, (new CaseDwell('c', $closed, $this->window()))->lastExit());
		$this->assertEquals(
			new DateTimeImmutable('2026-06-30T12:00:00Z'),
			(new CaseDwell('c', null, $this->window()))->lastExit()
		);
	}

	public function testOnlyTheLastVisitOfAnOpenCaseIsOpen(): void {
		$records = [['statusType' => 'a'], ['statusType' => 'b']];
		$first = new StatusVisit($records, 0);
		$last = new StatusVisit($records, 1);
		$open = new CaseDwell('c', null, $this->window());
		$closed = new CaseDwell('c', new DateTimeImmutable('2026-06-10T08:00:00Z'), $this->window());

		$this->assertFalse($open->isOpenAt($first));
		$this->assertTrue($open->isOpenAt($last));
		$this->assertFalse($closed->isOpenAt($last));
	}
}
