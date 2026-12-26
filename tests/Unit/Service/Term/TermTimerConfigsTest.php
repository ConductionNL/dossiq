<?php

/**
 * Unit tests for TermTimerConfigs: the engine arm configuration of a term's timer.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Service\Term\ThresholdShares;
use OCA\Dossiq\Service\Term\TermTimerConfigs;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;

/**
 * The arm configuration of a term's timer, through TermTimerConfigs.
 *
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class TermTimerConfigsTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The configurations, over the administered dates and the shipped shares.
	 *
	 * @return TermTimerConfigs The configurations.
	 */
	private function configs(): TermTimerConfigs {
		return new TermTimerConfigs(dates: $this->caseDates(), shares: new ThresholdShares());
	}//end configs()

	/**
	 * A beslistermijn spans its current deadline, keeps the seeded ladder and is anchored the day after its start.
	 *
	 * @return void
	 */
	public function testABeslistermijnSpansItsCurrentDeadline(): void {
		$instance = [
			'id' => 'ti-1',
			'case' => 'Z/2026/1',
			'deadlineDefinition' => 'td-ov',
			'startDate' => '2026-06-01T10:00:00+00:00',
			'endDateCurrent' => '2026-07-27',
		];

		$config = $this->configs()->beslistermijn(
			instance: $instance,
			definitie: ['standardDurationDays' => 56, 'countExtensions' => 2, 'legalBasis' => 'Wabo 3.9 lid 1'],
			instanceId: 'ti-1',
			start: new DateTimeImmutable(datetime: '2026-06-01T10:00:00+00:00')
		);

		$this->assertSame(expected: 'wettelijk', actual: $config['legalEffect']);
		$this->assertSame(expected: ['value' => 56, 'unit' => 'calendarDays'], actual: $config['sla']);
		$this->assertSame(expected: TermTimerConfigs::LADDER_DEFAULT, actual: $config['ladder']);
		$this->assertSame(expected: 2, actual: $config['extensionMax']);
		$this->assertSame(expected: '2026-06-02', actual: $config['anchorEventAt']->format('Y-m-d'));
		$this->assertSame(expected: TermTimerConfigs::KIND_BESLISTERMIJN, actual: $config['metadata']['kind']);
		$this->assertSame(expected: 'Wabo 3.9 lid 1', actual: $config['metadata']['basis']);
	}//end testABeslistermijnSpansItsCurrentDeadline()

	/**
	 * A term ending 2026-10-29 that started 2026-10-01 at 14:00 breaches only on 2026-10-30, the day after its last day.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-a-term-is-late-only-from-the-day-after-its-last-day-everywhere-req-ote-05
	 *
	 * @return void
	 */
	public function testTheTimerDoesNotMarkATermExceededOnItsLastDay(): void {
		$config = $this->configs()->beslistermijn(
			instance: ['id' => 'ti-2', 'case' => 'Z/2026/2', 'endDateCurrent' => '2026-10-29'],
			definitie: ['standardDurationDays' => 42],
			instanceId: 'ti-2',
			start: new DateTimeImmutable(datetime: '2026-10-01T14:00:00+00:00')
		);

		$anchor = $config['anchorEventAt'];
		$this->assertSame(expected: '2026-10-02 00:00:00', actual: $anchor->format('Y-m-d H:i:s'));
		$this->assertSame(expected: ['value' => 28, 'unit' => 'calendarDays'], actual: $config['sla']);
		$breach = $anchor->modify('+'.$config['sla']['value'].' days');
		$this->assertSame(expected: '2026-10-30 00:00:00', actual: $breach->format('Y-m-d H:i:s'));
	}//end testTheTimerDoesNotMarkATermExceededOnItsLastDay()

	/**
	 * A hersteltermijn is advisory, counts calendar days and chases on its offsets.
	 *
	 * @return void
	 */
	public function testAHersteltermijnIsAdvisory(): void {
		$config = $this->configs()->hersteltermijn(
			instance: ['id' => 'ti-1', 'case' => 'Z/2026/1'],
			chase: ['days' => 14, 'offsets' => [7]]
		);

		$this->assertSame(expected: 'none', actual: $config['legalEffect']);
		$this->assertSame(expected: ['value' => 14, 'unit' => 'calendarDays'], actual: $config['sla']);
		$this->assertSame(expected: 'hersteltermijn_start', actual: $config['anchorEvent']);
		$this->assertSame(expected: TermTimerServiceInterface::KIND_HERSTELTERMIJN, actual: $config['metadata']['kind']);
		$this->assertSame(expected: 'AWB 4:5', actual: $config['metadata']['basis']);
		$this->assertGreaterThanOrEqual(expected: 2, actual: count($config['escalationRules']));
	}//end testAHersteltermijnIsAdvisory()

	/**
	 * A remedy timer only runs out: one silent breach rung, anchored the day after the decision went out.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 *
	 * @return void
	 */
	public function testARemedyTimerOnlyRunsOut(): void {
		$config = $this->configs()->remedy(
			instance: ['id' => 'ti-9', 'case' => 'case-9'],
			days: 42,
			start: new \DateTimeImmutable('2027-03-01')
		);

		$this->assertSame('none', $config['legalEffect']);
		$this->assertSame(['value' => 42, 'unit' => 'calendarDays'], $config['sla']);
		$this->assertCount(1, $config['escalationRules']);
		$this->assertSame('slaBreached', $config['escalationRules'][0]['trigger']);
		$this->assertSame([], $config['escalationRules'][0]['notifyRole']);
		$this->assertSame('rechtsmiddeltermijn-verlopen', $config['escalationRules'][0]['message']);
		$this->assertSame('medium', $config['escalationRules'][0]['priority']);
		$this->assertSame('2027-03-02', $config['anchorEventAt']->format('Y-m-d'));
		$this->assertSame('remedy', $config['metadata']['kind']);
		$this->assertSame('ti-9', $config['metadata']['termijnInstanceId']);
	}//end testARemedyTimerOnlyRunsOut()
}//end class
