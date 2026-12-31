<?php

/**
 * Unit tests for reading a document's relevance from a case's reviews.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Review;

use OCA\Dossiq\Review\DocumentRelevance;
use OCA\Dossiq\Review\RelevanceReading;
use PHPUnit\Framework\TestCase;

/**
 * A document's relevance is read from its review, and the documents still needing a mark or a verdict are picked.
 *
 * @covers \OCA\Dossiq\Review\RelevanceReading
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
class RelevanceReadingTest extends TestCase {

	/**
	 * A review's relevance is returned as it is held.
	 *
	 * @return void
	 */
	public function testARecordedRelevanceIsReturned(): void {
		$reviews = ['d1' => ['relevance' => DocumentRelevance::OUT_OF_SCOPE], 'd2' => ['relevance' => DocumentRelevance::IN_SCOPE]];
		$reading = new RelevanceReading();

		$this->assertSame(DocumentRelevance::OUT_OF_SCOPE, $reading->relevanceOf($reviews, 'd1'));
		$this->assertSame(DocumentRelevance::IN_SCOPE, $reading->relevanceOf($reviews, 'd2'));
	}//end testARecordedRelevanceIsReturned()

	/**
	 * A document without a review, a review without a relevance and an unknown value all read as unmarked.
	 *
	 * @return void
	 */
	public function testAnythingElseReadsAsUnmarked(): void {
		$reviews = ['d1' => ['verdict' => 'ok'], 'd2' => ['relevance' => 'sometimes']];
		$reading = new RelevanceReading();

		$this->assertSame(DocumentRelevance::UNMARKED, $reading->relevanceOf($reviews, 'missing'));
		$this->assertSame(DocumentRelevance::UNMARKED, $reading->relevanceOf($reviews, 'd1'));
		$this->assertSame(DocumentRelevance::UNMARKED, $reading->relevanceOf($reviews, 'd2'));
	}//end testAnythingElseReadsAsUnmarked()

	/**
	 * With reviews readable, unmarked documents and in-scope documents without a verdict are outstanding.
	 *
	 * @return void
	 */
	public function testOutstandingAreUnmarkedAndInScopeWithoutAVerdict(): void {
		$known = [
			'available' => true,
			'reviews'   => [
				'a' => ['relevance' => DocumentRelevance::IN_SCOPE],
				'b' => ['relevance' => DocumentRelevance::IN_SCOPE],
				'c' => ['relevance' => DocumentRelevance::OUT_OF_SCOPE],
			],
			'assessed'  => ['b' => true],
		];

		// a: in scope without a verdict, b: in scope with one, c: out of scope, d: never marked.
		$this->assertSame(['a', 'd'], (new RelevanceReading())->among([1 => 'a', 2 => 'b', 3 => 'c', 4 => 'd'], $known));
	}//end testOutstandingAreUnmarkedAndInScopeWithoutAVerdict()

	/**
	 * When the reviews cannot be read every document counts as in scope, so only those without a verdict are outstanding.
	 *
	 * @return void
	 */
	public function testUnreadableReviewsTreatEveryDocumentAsInScope(): void {
		$known = ['available' => false, 'reviews' => [], 'assessed' => ['2' => true]];

		$this->assertSame(['1', '3'], (new RelevanceReading())->among([1, 2, '3'], $known));
	}//end testUnreadableReviewsTreatEveryDocumentAsInScope()
}//end class
