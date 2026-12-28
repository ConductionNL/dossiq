<?php

/**
 * TermTimerConfigs working-day and declared-ladder tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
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
 *
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Service\Term\TermTimerConfigs;
use OCA\Dossiq\Service\Term\ThresholdShares;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A working-day term counts business days through the roll; a declared ladder replaces the default one.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermTimerConfigs::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\TermTimerFields::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[UsesClass(\OCA\Dossiq\Service\TimerArmRun::class)]
class TermTimerConfigsCoverageTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * A working-day term spans its deadline in business days, as the roll counts them.
	 *
	 * @return void
	 */
	public function testAWorkingDayTermCountsBusinessDays(): void {
		$roll = $this->createMock(originalClassName: WorkingDayRoll::class);
		$roll->expects($this->once())->method('daysBetween')
			->with(
				$this->isInstanceOf(className: DateTimeImmutable::class),
				$this->isInstanceOf(className: DateTimeImmutable::class),
				WorkingDayRoll::MODE_WORKING_DAYS
			)
			->willReturn(40);
		$shares = $this->createMock(originalClassName: ThresholdShares::class);
		$shares->method('rulesFor')->willReturn([]);
		$shares->method('defaultRulesFor')->willReturn([]);

		$config = (new TermTimerConfigs(dates: $this->caseDates(), shares: $shares, roll: $roll))->beslistermijn(
			instance: ['id' => 'ti-1', 'case' => 'Z/1', 'endDateCurrent' => '2026-07-27'],
			definitie: ['countingMode' => WorkingDayRoll::MODE_WORKING_DAYS, 'standardDurationDays' => 56],
			instanceId: 'ti-1',
			start: new DateTimeImmutable(datetime: '2026-06-01T10:00:00+00:00')
		);

		self::assertSame(expected: ['value' => 40, 'unit' => WorkingDayRoll::UNIT_BUSINESS_DAYS], actual: $config['sla']);
		self::assertSame(expected: TermTimerConfigs::LADDER_DEFAULT, actual: $config['ladder']);
	}//end testAWorkingDayTermCountsBusinessDays()

	/**
	 * Without a current deadline the standard duration counts; a declared ladder replaces the default one.
	 *
	 * @return void
	 */
	public function testADeclaredLadderReplacesTheDefault(): void {
		$rules  = [['trigger' => 'daysBeforeDeadline', 'offset' => 5]];
		$shares = $this->createMock(originalClassName: ThresholdShares::class);
		$shares->expects($this->once())->method('rulesFor')->with([['share' => 0.5]], 30)->willReturn($rules);

		$config = (new TermTimerConfigs(dates: $this->caseDates(), shares: $shares))->beslistermijn(
			instance: ['id' => 'ti-1', 'case' => 'Z/1'],
			definitie: ['standardDurationDays' => 30, 'escalationLadder' => [['share' => 0.5]]],
			instanceId: 'ti-1',
			start: new DateTimeImmutable(datetime: '2026-06-01T10:00:00+00:00')
		);

		self::assertSame(expected: ['value' => 30, 'unit' => WorkingDayRoll::UNIT_CALENDAR_DAYS], actual: $config['sla']);
		self::assertArrayNotHasKey(key: 'ladder', array: $config);
		self::assertSame(expected: $rules, actual: $config['escalationRules']);
	}//end testADeclaredLadderReplacesTheDefault()
}//end class
