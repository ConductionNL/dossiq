<?php

/**
 * DayRange tests.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\DayRange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A range includes its first and last day, reads a timestamp by its day and never holds an empty value.
 */
#[CoversClass(\OCA\Dossiq\Service\Mandate\DayRange::class)]
class DayRangeTest extends TestCase {

	/**
	 * The edges are in, the days beside them are out, a timestamp counts by its day and an empty value is out.
	 *
	 * @return void
	 */
	public function testTheEdgesAreInAndTheDaysBesideThemAreOut(): void {
		$range = new DayRange(firstDay: '2026-12-24', lastDay: '2026-12-26');

		self::assertTrue($range->contains('2026-12-24'));
		self::assertTrue($range->contains('2026-12-26T23:59:59+01:00'));
		self::assertFalse($range->contains('2026-12-23'));
		self::assertFalse($range->contains('2026-12-27'));
		self::assertFalse($range->contains(''));
		self::assertFalse($range->contains('  '));
	}//end testTheEdgesAreInAndTheDaysBesideThemAreOut()
}//end class
