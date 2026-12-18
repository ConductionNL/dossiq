<?php

/**
 * SupervisionPlannedMapRead: the asked month's map, an empty one without a plan, the reader's refusal otherwise.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionPlannedMapRead;
use OCA\Dossiq\Service\Inspection\SupervisionPlanReader;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */
class SupervisionPlannedMapReadTest extends TestCase {

	public function testWithoutAPlanTheAskedMonthHasAnEmptyMap(): void {
		$reader = $this->createMock(SupervisionPlanReader::class);
		$reader->expects(self::once())->method('idForYear')->with(year: 2027)
			->willReturn(['status' => SupervisionPlanReader::NOT_FOUND]);
		$reader->expects(self::never())->method('read');

		$read = (new SupervisionPlannedMapRead(reader: $reader, l10n: $this->createMock(IL10N::class)))->read(asked: '2027-03');

		self::assertSame(SupervisionPlanReader::FOUND, $read['status']);
		self::assertSame('2027-03', $read['map']['month'] ?? null);
		self::assertSame(0, $read['map']['total'] ?? null);
	}//end testWithoutAPlanTheAskedMonthHasAnEmptyMap()

	public function testAPlanThatCannotBeReadIsRefusedWithTheReadersStatus(): void {
		$reader = $this->createMock(SupervisionPlanReader::class);
		$reader->method('idForYear')->willReturn(['status' => SupervisionPlanReader::FOUND, 'id' => 'plan-1']);
		$reader->method('read')->with(id: 'plan-1', withInspections: true)
			->willReturn(['status' => SupervisionPlanReader::BROKEN]);

		$read = (new SupervisionPlannedMapRead(reader: $reader, l10n: $this->createMock(IL10N::class)))->read(asked: '2027-03');

		self::assertSame(['status' => SupervisionPlanReader::BROKEN], $read);
	}//end testAPlanThatCannotBeReadIsRefusedWithTheReadersStatus()

	public function testAnUnreadableMonthMeansTheComingMonth(): void {
		$coming = (new \DateTimeImmutable('first day of next month'));
		$reader = $this->createMock(SupervisionPlanReader::class);
		$reader->expects(self::once())->method('idForYear')->with(year: (int)$coming->format('Y'))
			->willReturn(['status' => SupervisionPlanReader::NOT_FOUND]);

		$read = (new SupervisionPlannedMapRead(reader: $reader, l10n: $this->createMock(IL10N::class)))->read(asked: '2027-13');

		self::assertSame($coming->format('Y-m'), $read['map']['month'] ?? null);
	}//end testAnUnreadableMonthMeansTheComingMonth()
}//end class
