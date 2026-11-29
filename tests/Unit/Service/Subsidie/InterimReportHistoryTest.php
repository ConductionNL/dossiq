<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Subsidie;

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Subsidie\InterimReportHistory;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\TestCase;

/**
 * An interim report's two steps land on the history of the case its grant belongs to.
 */
class InterimReportHistoryTest extends TestCase {

	private InMemoryRegister $store;

	/** @var list<array<string, mixed>> */
	private array $written = [];

	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(schema: 'subsidieUitvoering', uuid: 'u-1', row: ['subsidieaanvraag' => 'a-1']);
		$this->store->seed(schema: 'subsidieAanvraag', uuid: 'a-1', row: ['case' => 'case-1']);
		$this->written = [];
	}//end setUp()

	private function history(): InterimReportHistory {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $this->store);

		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->method('record')->willReturnCallback(
			callback: function (string $caseId, string $kind, string $message, array $fields = []): string {
				$this->written[] = ['caseId' => $caseId, 'kind' => $kind, 'message' => $message, 'fields' => $fields];
				return 'entry-' . count($this->written);
			}
		);

		return new InterimReportHistory(settings: $settings, timeline: $timeline);
	}//end history()

	public function testARecordedReportIsADocumentAddedOnItsCase(): void {
		$entry = $this->history()->recorded(report: ['id' => 'r-1', 'rapportagenummer' => 'TR-1', 'subsidieuitvoering' => 'u-1']);

		$this->assertSame(expected: 'entry-1', actual: $entry);
		$this->assertSame(
			expected: [[
				'caseId' => 'case-1',
				'kind' => TimelineKindsInterface::DOCUMENT,
				'message' => 'Interim report received',
				'fields' => ['act' => 'added', 'documentId' => 'r-1', 'title' => 'TR-1'],
			]],
			actual: $this->written
		);
	}//end testARecordedReportIsADocumentAddedOnItsCase()

	public function testAnAssessedReportIsReviewedWithItsOpinion(): void {
		$this->history()->assessed(report: ['id' => 'r-1', 'rapportagenummer' => 'TR-1', 'subsidieuitvoering' => 'u-1', 'beoordelingsoordeel' => 'voldoende']);

		$this->assertSame(expected: 'Interim report assessed as voldoende', actual: $this->written[0]['message']);
		$this->assertSame(expected: 'reviewed', actual: $this->written[0]['fields']['act']);
		$this->assertSame(expected: 'case-1', actual: $this->written[0]['caseId']);
	}//end testAnAssessedReportIsReviewedWithItsOpinion()

	public function testAnAssessmentWithoutOpinionSaysAssessed(): void {
		$this->history()->assessed(report: ['id' => 'r-1', 'subsidieuitvoering' => 'u-1']);

		$this->assertSame(expected: 'Interim report assessed', actual: $this->written[0]['message']);
		$this->assertSame(expected: 'r-1', actual: $this->written[0]['fields']['title'], message: 'a report without a number is named by its id');
	}//end testAnAssessmentWithoutOpinionSaysAssessed()

	public function testNothingIsWrittenWhenTheChainDoesNotReachACase(): void {
		$history = $this->history();

		$this->assertSame(expected: '', actual: $history->recorded(report: ['id' => 'r-1', 'subsidieuitvoering' => 'unknown']));
		$this->assertSame(expected: '', actual: $history->recorded(report: ['id' => 'r-2']));
		$this->assertSame(expected: [], actual: $this->written);
	}//end testNothingIsWrittenWhenTheChainDoesNotReachACase()

	public function testNothingIsWrittenWithoutOpenRegister(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: null);
		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->expects($this->never())->method('record');

		$history = new InterimReportHistory(settings: $settings, timeline: $timeline);

		$this->assertSame(expected: '', actual: $history->recorded(report: ['id' => 'r-1', 'subsidieuitvoering' => 'u-1']));
	}//end testNothingIsWrittenWithoutOpenRegister()
}//end class
