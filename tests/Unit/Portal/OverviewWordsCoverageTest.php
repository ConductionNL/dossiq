<?php

/**
 * OverviewWords unreadable timeline and malformed column tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Portal\OverviewWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A timeline that cannot be read costs the history, not the page; a column that is not a field is left alone.
 */
#[CoversClass(\OCA\Dossiq\Portal\OverviewWords::class)]
class OverviewWordsCoverageTest extends TestCase {

	/**
	 * An unreadable timeline answers no entries.
	 *
	 * @return void
	 */
	public function testAnUnreadableTimelineAnswersNoEntries(): void {
		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->expects($this->once())
			->method('publicEntries')
			->with('case-1')
			->willThrowException(new RuntimeException('feed down'));

		$this->assertSame(expected: [], actual: (new OverviewWords())->publicEntriesSpoken(timeline: $timeline, caseId: 'case-1'));
	}//end testAnUnreadableTimelineAnswersNoEntries()

	/**
	 * A column entry that is not a field passes through untouched.
	 *
	 * @return void
	 */
	public function testAColumnThatIsNotAFieldIsLeftAlone(): void {
		$collections = ['documents' => ['columns' => ['stray', ['label' => 'Not a known word']]]];

		$this->assertSame(expected: $collections, actual: (new OverviewWords())->collectionsSpoken(collections: $collections));
	}//end testAColumnThatIsNotAFieldIsLeftAlone()
}//end class
