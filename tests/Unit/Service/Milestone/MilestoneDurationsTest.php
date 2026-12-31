<?php

/**
 * MilestoneDurations tests.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Milestone
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Milestone;

use OCA\Dossiq\Service\Milestone\MilestoneDurations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The time between consecutive reached milestones.
 */
#[CoversClass(MilestoneDurations::class)]
class MilestoneDurationsTest extends TestCase {

	/**
	 * Phases follow the order the milestones were reached in, with whole days.
	 *
	 * @return void
	 */
	public function testPhasesFollowTheOrderTheMilestonesWereReachedIn(): void {
		$milestones = [
			['identifier' => 'decision', 'reached' => true, 'reachedAt' => '2026-03-15T09:00:00'],
			['identifier' => 'intake', 'reached' => true, 'reachedAt' => '2026-03-01T09:00:00'],
			['identifier' => 'assessment', 'reached' => true, 'reachedAt' => '2026-03-05T21:00:00'],
		];

		$this->assertSame(
			[
				['from' => 'intake', 'to' => 'assessment', 'seconds' => 388800, 'days' => 4],
				['from' => 'assessment', 'to' => 'decision', 'seconds' => 820800, 'days' => 9],
			],
			(new MilestoneDurations())->between(milestones: $milestones)
		);
	}//end testPhasesFollowTheOrderTheMilestonesWereReachedIn()

	/**
	 * Unreached milestones and unreadable times add no phase, and one reached milestone has none.
	 *
	 * @return void
	 */
	public function testUnreachedOrUnreadableMilestonesAddNoPhase(): void {
		$durations = new MilestoneDurations();

		$this->assertSame([], $durations->between(milestones: []));
		$this->assertSame([], $durations->between(milestones: [
			['identifier' => 'intake', 'reached' => true, 'reachedAt' => '2026-03-01T09:00:00'],
			['identifier' => 'assessment', 'reached' => true, 'reachedAt' => 'not a time'],
			['identifier' => 'decision', 'reached' => false, 'reachedAt' => '2026-03-15T09:00:00'],
		]));
	}//end testUnreachedOrUnreadableMilestonesAddNoPhase()
}//end class
