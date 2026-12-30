<?php

/**
 * The readings of one term definition row are asked of an instance.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\TermDefinitionReadings;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
final class TermDefinitionReadingsTest extends TestCase {

	/**
	 * Only a declared `workingDays` counts working days; anything else counts calendar days.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testOnlyADeclaredWorkingDaysModeCountsWorkingDays(): void {
		$readings = new TermDefinitionReadings();

		$this->assertSame(expected: WorkingDayRoll::MODE_WORKING_DAYS, actual: $readings->countingModeOf(definitie: ['countingMode' => ' workingDays ']));
		$this->assertSame(expected: WorkingDayRoll::MODE_CALENDAR_DAYS, actual: $readings->countingModeOf(definitie: ['countingMode' => 'calendarDays']));
		$this->assertSame(expected: WorkingDayRoll::MODE_CALENDAR_DAYS, actual: $readings->countingModeOf(definitie: ['countingMode' => 'weekdays']));
		$this->assertSame(expected: WorkingDayRoll::MODE_CALENDAR_DAYS, actual: $readings->countingModeOf(definitie: []));
	}//end testOnlyADeclaredWorkingDaysModeCountsWorkingDays()

	/**
	 * A planned definition counts in the mode it declares when the case type declares no lead time.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAPlannedDefinitionCountsInItsOwnMode(): void {
		$clock = (new TermDefinitionReadings())->plannedClock(declaredDays: 0, definition: ['standardDurationDays' => 7, 'countingMode' => 'workingDays']);

		$this->assertSame(expected: ['days' => 7, 'mode' => WorkingDayRoll::MODE_WORKING_DAYS, 'extra' => []], actual: $clock);
	}//end testAPlannedDefinitionCountsInItsOwnMode()

	/**
	 * The definitions store has no public static reading left, so nothing in lib/ reaches it statically.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheDefinitionsStoreHasNoPublicStaticReading(): void {
		$publicStatics = [];
		foreach ((new ReflectionClass(objectOrClass: TermDefinitions::class))->getMethods(ReflectionMethod::IS_STATIC) as $method) {
			if ($method->isPublic() === true) {
				$publicStatics[] = $method->getName();
			}
		}

		$this->assertSame(expected: [], actual: $publicStatics);

		$libDir = dirname(__DIR__, 4).'/lib';
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($libDir, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$this->assertStringNotContainsString(
				needle: 'TermDefinitions::',
				haystack: (string)file_get_contents($file->getPathname()),
				message: $file->getPathname().' reaches TermDefinitions statically'
			);
		}
	}//end testTheDefinitionsStoreHasNoPublicStaticReading()
}//end class
