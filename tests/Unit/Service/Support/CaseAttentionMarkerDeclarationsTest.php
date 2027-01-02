<?php

/**
 * Unit tests for the attention marker declarations that ship with the app.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\CaseAttentionMarkerService;
use OCA\Dossiq\Service\Support\CaseAttentionMarkerDeclarations;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Support\CaseAttentionMarkerDeclarations
 */
class CaseAttentionMarkerDeclarationsTest extends TestCase {

	/**
	 * The panel list is the one of the case page, each id once.
	 *
	 * @return void
	 */
	public function testThePanelsAreTheNineOfTheCasePageEachOnce(): void {
		$panels = CaseAttentionMarkerDeclarations::panels();

		self::assertCount(expectedCount: 9, haystack: $panels);
		self::assertSame(expected: $panels, actual: array_values(array_unique($panels)));
		self::assertContains(needle: 'case-work-panel', haystack: $panels);
	}//end testThePanelsAreTheNineOfTheCasePageEachOnce()

	/**
	 * Every shipped marker points at a listed panel and clears when its condition stops.
	 *
	 * @return void
	 */
	public function testEveryShippedMarkerPointsAtAListedPanelAndClearsByItsCondition(): void {
		$markers = CaseAttentionMarkerDeclarations::shippedMarkers();

		self::assertSame(expected: ['advice-request-overdue', 'term-exceeded'], actual: array_column($markers, 'id'));
		foreach ($markers as $marker) {
			self::assertContains(needle: $marker['tab'], haystack: CaseAttentionMarkerDeclarations::panels());
			self::assertSame(expected: CaseAttentionMarkerService::CLEAR_CONDITION, actual: $marker['clearWhen']);
			self::assertSame(expected: $marker['id'], actual: $marker['raiseWhen']);
		}
	}//end testEveryShippedMarkerPointsAtAListedPanelAndClearsByItsCondition()
}//end class
