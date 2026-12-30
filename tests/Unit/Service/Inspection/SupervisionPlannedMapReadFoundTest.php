<?php

/**
 * Tests for SupervisionPlannedMapRead with a plan that reads: the month's
 * inspections are placed at their case's address point, only the cases
 * without a given point are looked up, and the clusters come back worded.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Inspection
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionPlannedMapRead;
use OCA\Dossiq\Service\Inspection\SupervisionPlanReader;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A plan that reads, placed on the month's map.
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\SupervisionPlannedMapRead::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionPlannedMap::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionClusterWords::class)]
#[UsesClass(\OCA\Dossiq\Service\Tenant\BillingWords::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionClusterRoutes::class)]
class SupervisionPlannedMapReadFoundTest extends TestCase {

	/**
	 * An l10n that formats its arguments into the text.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $p = []): string => strtr($text, ['%s' => (string)($p[0] ?? ''), '%1$s' => (string)($p[0] ?? ''), '%2$s' => (string)($p[1] ?? '')])
		);
		$l10n->method('n')->willReturnCallback(
			static fn (string $s, string $p, int $n): string => str_replace('%n', (string)$n, ($n === 1 ? $s : $p))
		);
		return $l10n;
	}//end l10n()

	/**
	 * Only the month's open inspections are placed; the point of a case comes from its location records.
	 *
	 * @return void
	 */
	public function testTheMonthsInspectionsArePlacedAtTheirCasesAddress(): void {
		$reader = $this->createMock(SupervisionPlanReader::class);
		$reader->expects(self::once())->method('idForYear')->with(year: 2027)
			->willReturn(['status' => SupervisionPlanReader::FOUND, 'id' => 'plan-1']);
		$reader->expects(self::once())->method('read')->with(id: 'plan-1', withInspections: true)->willReturn(
			[
				'status' => SupervisionPlanReader::FOUND,
				'categories' => [['id' => 'cat-1', 'name' => 'Horeca']],
				'inspections' => [
					['caseRef' => '/cases/c-1', 'planCategory' => 'cat-1', 'scheduledAt' => '2027-03-04', 'location' => 'Markt 1'],
					['caseRef' => 'c-2', 'planCategory' => 'cat-1', 'scheduledAt' => '2027-03-02'],
					['caseRef' => 'c-3', 'planCategory' => 'cat-1', 'scheduledAt' => '2027-04-01'],
					['caseRef' => 'c-4', 'planCategory' => 'cat-1', 'scheduledAt' => '2027-03-09', 'completedAt' => '2027-03-09'],
				],
			]
		);
		$reader->expects(self::once())->method('locationsOfCases')->with(caseIds: ['c-2', 'c-1'])->willReturn(
			[
				'c-1' => [['latitude' => 52.0, 'longitude' => 4.3, 'formattedAddress' => 'Markt 1, Zuiddrecht']],
				// A 0,0 point is no point: the case stays unplaced.
				'c-2' => [['latitude' => 0, 'longitude' => 0]],
			]
		);

		$read = (new SupervisionPlannedMapRead(reader: $reader, l10n: $this->l10n()))->read(asked: '2027-03');

		self::assertSame(SupervisionPlanReader::FOUND, $read['status']);
		$map = $read['map'];
		self::assertSame('2027-03', $map['month']);
		self::assertSame(2, $map['total']);
		self::assertSame(1, $map['placed']);
		self::assertSame(['c-2'], array_column($map['unplaced'], 'caseId'));
		self::assertSame([4.3, 52.0], $map['features'][0]['geometry']['coordinates']);
		self::assertCount(1, $map['clusters']);
		self::assertArrayHasKey('title', $map['clusters'][0]);
		self::assertStringStartsWith('Cluster 1', $map['clusters'][0]['title']);
	}//end testTheMonthsInspectionsArePlacedAtTheirCasesAddress()

	/**
	 * A plan lookup that is neither found nor absent answers its own status.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredLookupAnswersItsStatus(): void {
		$reader = $this->createMock(SupervisionPlanReader::class);
		$reader->method('idForYear')->willReturn(['status' => SupervisionPlanReader::UNCONFIGURED]);
		$reader->expects(self::never())->method('read');

		$read = (new SupervisionPlannedMapRead(reader: $reader, l10n: $this->l10n()))->read(asked: '2027-03');

		self::assertSame(['status' => SupervisionPlanReader::UNCONFIGURED], $read);
	}//end testAnUnconfiguredLookupAnswersItsStatus()

	/**
	 * A plan without inspections is an empty map and no location lookup for any case.
	 *
	 * @return void
	 */
	public function testAPlanWithoutInspectionsIsAnEmptyMap(): void {
		$reader = $this->createMock(SupervisionPlanReader::class);
		$reader->method('idForYear')->willReturn(['status' => SupervisionPlanReader::FOUND, 'id' => 'plan-1']);
		$reader->method('read')->willReturn(['status' => SupervisionPlanReader::FOUND]);
		$reader->expects(self::once())->method('locationsOfCases')->with(caseIds: [])->willReturn([]);

		$read = (new SupervisionPlannedMapRead(reader: $reader, l10n: $this->l10n()))->read(asked: '2027-03');

		self::assertSame(0, $read['map']['total']);
		self::assertSame([], $read['map']['clusters']);
	}//end testAPlanWithoutInspectionsIsAnEmptyMap()
}//end class
