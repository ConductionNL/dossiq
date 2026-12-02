<?php
/**
 * What one term definition row declares, read by an instance
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\TermDefinitionReader;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Term\TermDefinitionReader
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class TermDefinitionReaderTest extends TestCase {
	/**
	 * Only a declared `workingDays` counts working days; absent, blank, unknown and padded-unknown read as calendar days.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function testOnlyADeclaredWorkingDaysModeCountsWorkingDays(): void {
		$reader = new TermDefinitionReader();
		$working = WorkingDayRoll::MODE_WORKING_DAYS;
		$this->assertSame(expected: $working, actual: $reader->countingModeOf(definitie: ['countingMode' => $working]));
		$this->assertSame(expected: $working, actual: $reader->countingModeOf(definitie: ['countingMode' => ' '.$working.' ']));
		$this->assertSame(expected: WorkingDayRoll::MODE_CALENDAR_DAYS, actual: $reader->countingModeOf(definitie: []));
		$this->assertSame(expected: WorkingDayRoll::MODE_CALENDAR_DAYS, actual: $reader->countingModeOf(definitie: ['countingMode' => '']));
		$this->assertSame(expected: WorkingDayRoll::MODE_CALENDAR_DAYS, actual: $reader->countingModeOf(definitie: ['countingMode' => 'fortnights']));
	}//end testOnlyADeclaredWorkingDaysModeCountsWorkingDays()

	/**
	 * A planned definition's clock counts in the mode the definition declares.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function testAPlannedDefinitionCountsInItsOwnMode(): void {
		$clock = (new TermDefinitionReader())->plannedClock(
			declaredDays: 0,
			definition: ['standardDurationDays' => 10, 'countingMode' => WorkingDayRoll::MODE_WORKING_DAYS]
		);
		$this->assertSame(expected: ['days' => 10, 'mode' => WorkingDayRoll::MODE_WORKING_DAYS, 'extra' => []], actual: $clock);
	}//end testAPlannedDefinitionCountsInItsOwnMode()
}//end class
