<?php

/**
 * ComplaintPatternsPdf Unit Tests
 *
 * The recurring-patterns report as the lines handed to the PDF writer: the
 * quarter, the four figures with their notes, every finding, the count per
 * category and the handling time per category.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Complaint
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Complaint;

use OCA\Dossiq\Service\Complaint\ComplaintPatternsPdf;
use OCA\Dossiq\Service\Export\PlainTextPdf;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ComplaintPatternsPdf.
 */
#[CoversClass(\OCA\Dossiq\Service\Complaint\ComplaintPatternsPdf::class)]
final class ComplaintPatternsPdfTest extends TestCase {

	/**
	 * The PDF writer that receives the lines.
	 *
	 * @var PlainTextPdf&MockObject
	 */
	private $writer;

	/**
	 * The subject, over a translator that fills in its parameters.
	 *
	 * @var ComplaintPatternsPdf
	 */
	private ComplaintPatternsPdf $pdf;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf(format: $text, values: $parameters)
		);

		$this->writer = $this->createMock(PlainTextPdf::class);
		$this->pdf = new ComplaintPatternsPdf(l10n: $l10n, writer: $this->writer);
	}//end setUp()

	/**
	 * The report's patterns for one quarter.
	 *
	 * @return array<string, mixed>
	 */
	private function patterns(): array {
		return [
			'quarterLabel' => 'Q3 2026',
			'kpis' => [
				'perMonth' => 12,
				'perMonthNote' => 'Up from 9.',
				'withinAwbPercent' => 91,
				'withinAwbNote' => 'Target is 95.',
				'upheldPercent' => 34,
				'upheldNote' => 'Stable.',
				'averageDays' => 18,
				'averageDaysNote' => 'Two days faster.',
			],
			'findings' => [
				['title' => 'Parking permits', 'text' => 'Most complaints name the wait for a permit.'],
				['title' => 'Waste', 'text' => 'Missed pickups cluster in July.'],
			],
			'byCategory' => ['labels' => ['Parking', 'Waste'], 'counts' => [7, 5]],
			'resolutionByCategory' => [
				['category' => 'Parking', 'count' => 7, 'averageDays' => 21, 'upheldPercent' => 40],
				['category' => 'Waste', 'count' => 5, 'averageDays' => 14, 'upheldPercent' => 25],
			],
		];
	}//end patterns()

	/**
	 * The writer gets the title and every section's lines in the report's order.
	 *
	 * @return void
	 */
	public function testTheWriterGetsTheTitleAndEverySectionInOrder(): void {
		$this->writer->expects($this->once())
			->method('render')
			->with(
				'Complaints: recurring patterns',
				[
					'Q3 2026',
					'',
					'Complaints per month: 12. Up from 9.',
					'Handled within the Awb term: 91 %. Target is 95.',
					'Well-founded: 34 %. Stable.',
					'Average handling time: 18 days. Two days faster.',
					'',
					'Parking permits',
					'Most complaints name the wait for a permit.',
					'',
					'Waste',
					'Missed pickups cluster in July.',
					'',
					'Complaints per category',
					'  Parking: 7',
					'  Waste: 5',
					'',
					'Average handling time per category',
					'  Parking: 7 complaints, 21 days on average, 40 % well-founded',
					'  Waste: 5 complaints, 14 days on average, 25 % well-founded',
				]
			)
			->willReturn('%PDF-1.4');

		$this->assertSame(expected: '%PDF-1.4', actual: $this->pdf->render(patterns: $this->patterns()));
	}//end testTheWriterGetsTheTitleAndEverySectionInOrder()

	/**
	 * A finding's suggested action is written on its own line below the finding's text.
	 *
	 * @return void
	 */
	public function testAFindingsSuggestedActionFollowsItsText(): void {
		$patterns = $this->patterns();
		$patterns['findings'][0]['action'] = 'Shorten the permit term.';

		$this->writer->expects($this->once())
			->method('render')
			->with(
				'Complaints: recurring patterns',
				$this->callback(callback: 
					static fn (array $lines): bool => array_slice(array: $lines, offset: 7, length: 7) === [
						'Parking permits',
						'Most complaints name the wait for a permit.',
						'Shorten the permit term.',
						'',
						'Waste',
						'Missed pickups cluster in July.',
						'',
					]
				)
			)
			->willReturn('%PDF-1.4');

		$this->assertSame(expected: '%PDF-1.4', actual: $this->pdf->render(patterns: $patterns));
	}//end testAFindingsSuggestedActionFollowsItsText()

	/**
	 * A quarter without findings or categories still gets its figures and section headings.
	 *
	 * @return void
	 */
	public function testAQuietQuarterKeepsItsFiguresAndHeadings(): void {
		$patterns = $this->patterns();
		$patterns['findings'] = [];
		$patterns['byCategory'] = ['labels' => [], 'counts' => []];
		$patterns['resolutionByCategory'] = [];

		$captured = null;
		$this->writer->method('render')->willReturnCallback(
			static function (string $title, array $lines) use (&$captured): string {
				$captured = $lines;
				return 'pdf';
			}
		);

		$this->pdf->render(patterns: $patterns);

		$this->assertSame(
			expected: [
				'Q3 2026',
				'',
				'Complaints per month: 12. Up from 9.',
				'Handled within the Awb term: 91 %. Target is 95.',
				'Well-founded: 34 %. Stable.',
				'Average handling time: 18 days. Two days faster.',
				'',
				'Complaints per category',
				'',
				'Average handling time per category',
			],
			actual: $captured
		);
	}//end testAQuietQuarterKeepsItsFiguresAndHeadings()
}//end class
