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

	/**
	 * The register the chain is read from.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * The entries the timeline was asked to write.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * A grant chain: execution u-1 of application a-1 of case case-1.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(schema: 'subsidieUitvoering', uuid: 'u-1', row: ['subsidieaanvraag' => 'a-1']);
		$this->store->seed(schema: 'subsidieAanvraag', uuid: 'a-1', row: ['case' => 'case-1']);
		$this->written = [];
	}//end setUp()

	/**
	 * The history over the register, with a timeline that remembers what it was asked to write.
	 *
	 * @return InterimReportHistory
	 */
	private function history(): InterimReportHistory {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			callback: static fn (string $key): string => [
				'register'                   => 'dossiq',
				'tussenrapportage_schema'    => 'interimReport',
				'subsidie_uitvoering_schema' => 'subsidieUitvoering',
				'subsidie_aanvraag_schema'   => 'subsidieAanvraag',
			][$key] ?? ''
		);

		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->method('record')->willReturnCallback(
			callback: function (string $caseId, string $kind, string $message, array $fields = []): string {
				$this->written[] = ['caseId' => $caseId, 'kind' => $kind, 'message' => $message, 'fields' => $fields];
				return 'entry-' . count(value: $this->written);
			}
		);

		return new InterimReportHistory(settings: $settings, timeline: $timeline);
	}//end history()

	/**
	 * A recorded report is a document added on the case, named by its number.
	 *
	 * @return void
	 */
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

	/**
	 * An assessed report is a document reviewed on the case, with the opinion in the sentence.
	 *
	 * @return void
	 */
	public function testAnAssessedReportIsReviewedWithItsOpinion(): void {
		$report = ['id' => 'r-1', 'rapportagenummer' => 'TR-1', 'subsidieuitvoering' => 'u-1', 'beoordelingsoordeel' => 'voldoende'];
		$this->history()->assessed(report: $report);

		$this->assertSame(expected: 'Interim report assessed as voldoende', actual: $this->written[0]['message']);
		$this->assertSame(expected: 'reviewed', actual: $this->written[0]['fields']['act']);
		$this->assertSame(expected: 'case-1', actual: $this->written[0]['caseId']);
	}//end testAnAssessedReportIsReviewedWithItsOpinion()

	/**
	 * Without an opinion the sentence says assessed, and a report without a number is named by its id.
	 *
	 * @return void
	 */
	public function testAnAssessmentWithoutOpinionSaysAssessed(): void {
		$this->history()->assessed(report: ['id' => 'r-1', 'subsidieuitvoering' => 'u-1']);

		$this->assertSame(expected: 'Interim report assessed', actual: $this->written[0]['message']);
		$this->assertSame(expected: 'r-1', actual: $this->written[0]['fields']['title']);
	}//end testAnAssessmentWithoutOpinionSaysAssessed()

	/**
	 * An assessment that answers without the execution is traced through the stored report.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutTheExecutionIsReadFromTheStoredReport(): void {
		$this->store->seed(schema: 'interimReport', uuid: 'r-1', row: ['subsidieuitvoering' => 'u-1']);

		$this->history()->assessed(report: ['id' => 'r-1', 'status' => 'approved']);

		$this->assertSame(expected: 'case-1', actual: $this->written[0]['caseId']);
	}//end testAnAnswerWithoutTheExecutionIsReadFromTheStoredReport()

	/**
	 * Nothing is written when the chain does not reach a case.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWhenTheChainDoesNotReachACase(): void {
		$history = $this->history();

		$this->assertSame(expected: '', actual: $history->recorded(report: ['id' => 'r-1', 'subsidieuitvoering' => 'unknown']));
		$this->assertSame(expected: '', actual: $history->recorded(report: ['id' => 'r-2']));
		$this->assertSame(expected: [], actual: $this->written);
	}//end testNothingIsWrittenWhenTheChainDoesNotReachACase()

	/**
	 * Nothing is written, and nothing thrown, without OpenRegister.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutOpenRegister(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: null);
		$timeline = $this->createMock(originalClassName: CaseTimelineInterface::class);
		$timeline->expects($this->never())->method('record');

		$history = new InterimReportHistory(settings: $settings, timeline: $timeline);

		$this->assertSame(expected: '', actual: $history->recorded(report: ['id' => 'r-1', 'subsidieuitvoering' => 'u-1']));
	}//end testNothingIsWrittenWithoutOpenRegister()
}//end class
