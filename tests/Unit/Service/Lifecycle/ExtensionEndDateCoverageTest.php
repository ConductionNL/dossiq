<?php

/**
 * ExtensionEndDate unreadable-current tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Lifecycle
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
 * @spec openspec/specs/case-bulk-status-transition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Lifecycle;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Service\Lifecycle\ExtensionEndDate;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An unreadable current end date neither blocks a named date nor a period, which then counts from today.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Lifecycle\ExtensionEndDate::class)]
class ExtensionEndDateCoverageTest extends TestCase {

	/**
	 * A named date is accepted as is when the current end date cannot be read.
	 *
	 * @return void
	 */
	public function testANamedDateIsNotComparedWithAnUnreadableCurrentOne(): void {
		self::assertSame(
			expected: '2020-01-02',
			actual: (new ExtensionEndDate())->resolve(current: 'not a date', asked: ['named' => '2020-01-02', 'period' => ''])
		);
	}//end testANamedDateIsNotComparedWithAnUnreadableCurrentOne()

	/**
	 * A period added to an unreadable current end date counts from today.
	 *
	 * @return void
	 */
	public function testAPeriodOnAnUnreadableCurrentDateCountsFromToday(): void {
		$before = (new DateTimeImmutable())->add(new DateInterval('P14D'))->format('Y-m-d');
		$end    = (new ExtensionEndDate())->resolve(current: 'not a date', asked: ['named' => '', 'period' => 'P14D']);
		$after  = (new DateTimeImmutable())->add(new DateInterval('P14D'))->format('Y-m-d');

		self::assertContains(needle: $end, haystack: [$before, $after], message: 'fourteen days from today');
	}//end testAPeriodOnAnUnreadableCurrentDateCountsFromToday()
}//end class
