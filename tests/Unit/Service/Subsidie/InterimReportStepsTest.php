<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#scenario-recording-and-assessing-an-interim-report
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Subsidie;

use OCA\Dossiq\Service\Subsidie\InterimReportHistory;
use OCA\Dossiq\Service\Subsidie\InterimReportSteps;
use OCA\Dossiq\Service\Subsidie\TussenrapportageService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use PHPUnit\Framework\TestCase;

/**
 * Recording and assessing a report stores it first, then writes the step on the case's history.
 */
class InterimReportStepsTest extends TestCase {

	/**
	 * Recording stores the report and then writes its arrival.
	 *
	 * @return void
	 */
	public function testRecordingWritesTheArrivalOfTheStoredReport(): void {
		$stored  = ['id' => 'r-1', 'subsidieuitvoering' => 'u-1', 'status' => 'expected'];
		$reports = $this->createMock(originalClassName: TussenrapportageService::class);
		$reports->expects($this->once())->method('createExpected')->with('u-1', ['rapportagenummer' => 'TR-1'])->willReturn(value: $stored);
		$history = $this->createMock(originalClassName: InterimReportHistory::class);
		$history->expects($this->once())->method('recorded')->with($stored)->willReturn(value: 'entry-1');

		$steps = new InterimReportSteps(reports: $reports, history: $history);

		$this->assertSame(expected: $stored, actual: $steps->createExpected(uitvoeringId: 'u-1', payload: ['rapportagenummer' => 'TR-1']));
	}//end testRecordingWritesTheArrivalOfTheStoredReport()

	/**
	 * Assessing stores the assessment and then writes it, naming the report by its id.
	 *
	 * @return void
	 */
	public function testAssessingWritesTheAssessment(): void {
		$approved = ['status' => 'approved', 'beoordelingsoordeel' => 'voldoende'];
		$reports  = $this->createMock(originalClassName: TussenrapportageService::class);
		$reports->method('approveReport')->willReturn(value: $approved);
		$history = $this->createMock(originalClassName: InterimReportHistory::class);
		$history->expects($this->once())->method('assessed')->with($approved + ['id' => 'r-1']);

		$steps = new InterimReportSteps(reports: $reports, history: $history);

		$this->assertSame(expected: $approved, actual: $steps->approveReport(reportId: 'r-1', beoordelingsoordeel: 'voldoende'));
	}//end testAssessingWritesTheAssessment()

	/**
	 * A refused write reaches the caller and writes nothing on the history.
	 *
	 * @return void
	 */
	public function testARefusedWriteWritesNoHistory(): void {
		$reports = $this->createMock(originalClassName: TussenrapportageService::class);
		$reports->method('createExpected')->willThrowException(exception: new OCSBadRequestException('Kon tussenrapportage niet aanmaken'));
		$history = $this->createMock(originalClassName: InterimReportHistory::class);
		$history->expects($this->never())->method('recorded');

		$this->expectException(exception: OCSBadRequestException::class);
		(new InterimReportSteps(reports: $reports, history: $history))->createExpected(uitvoeringId: 'u-1', payload: []);
	}//end testARefusedWriteWritesNoHistory()
}//end class
