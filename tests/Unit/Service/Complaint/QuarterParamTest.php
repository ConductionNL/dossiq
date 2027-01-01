<?php

/**
 * Tests for QuarterParam: the quarter a request parameter names.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Complaint;

use DateTimeImmutable;
use OCA\Dossiq\Service\Complaint\QuarterParam;
use PHPUnit\Framework\TestCase;

/**
 * Tests for QuarterParam.
 *
 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 */
class QuarterParamTest extends TestCase {

	/**
	 * A `YYYY-Qn` parameter names that quarter, also with spaces around it.
	 *
	 * @return void
	 */
	public function testAParameterNamesItsQuarter(): void {
		$period = (new QuarterParam())->period(param: ' 2026-Q3 ');

		$this->assertNotNull(actual: $period);
		$this->assertSame(expected: 2026, actual: $period->year);
		$this->assertSame(expected: 3, actual: $period->quarter);
	}//end testAParameterNamesItsQuarter()

	/**
	 * An empty parameter means the last full quarter before now.
	 *
	 * @return void
	 */
	public function testAnEmptyParameterIsTheLastFullQuarter(): void {
		$period = (new QuarterParam())->period(param: '', now: new DateTimeImmutable('2026-08-15'));

		$this->assertNotNull(actual: $period);
		$this->assertSame(expected: 2026, actual: $period->year);
		$this->assertSame(expected: 2, actual: $period->quarter);
	}//end testAnEmptyParameterIsTheLastFullQuarter()

	/**
	 * In the first quarter, the last full quarter is the fourth of the year before.
	 *
	 * @return void
	 */
	public function testTheLastFullQuarterCrossesTheYear(): void {
		$period = (new QuarterParam())->period(param: '', now: new DateTimeImmutable('2027-01-02'));

		$this->assertNotNull(actual: $period);
		$this->assertSame(expected: 2026, actual: $period->year);
		$this->assertSame(expected: 4, actual: $period->quarter);
	}//end testTheLastFullQuarterCrossesTheYear()

	/**
	 * Anything that is not `YYYY-Qn` with a quarter from 1 to 4 names no quarter.
	 *
	 * @return void
	 */
	public function testAMalformedParameterNamesNoQuarter(): void {
		$reader = new QuarterParam();

		foreach (['2026-Q5', '2026-Q0', '2026Q3', '26-Q3', '2026-q3', '2026-Q3x'] as $param) {
			$this->assertNull(actual: $reader->period(param: $param), message: $param);
		}
	}//end testAMalformedParameterNamesNoQuarter()
}//end class
