<?php

/**
 * Tests for the retention report.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Archival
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
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Archival;

use DateTimeImmutable;
use OCA\Dossiq\Controller\RetentionReportController;
use OCA\Dossiq\Kernel\Contracts\ReportingAudienceInterface;
use OCA\Dossiq\Kernel\Contracts\RetentionReportInterface;
use OCA\Dossiq\Service\Archival\RetentionTemplateFigures;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The year's destroyed and transferred cases, the overdue ones, and the audience gate.
 *
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */
class RetentionReportTest extends TestCase {

	/**
	 * The figures the former retention code produced for the fixture, read from the engine's json of the same fixture.
	 *
	 * @return void
	 */
	public function testTheTemplateRenderGivesTheFiguresOfTheFormerCode(): void {
		$renders = [
			'retention' => [
				'sections' => [
					['key' => 'toDestroy', 'groups' => [['key' => 'Total', 'value' => 2.0]]],
					['key' => 'toTransfer', 'groups' => [['key' => 'Total', 'value' => 1.0]]],
					['key' => 'cases', 'table' => [
						'columns' => ['id', 'identifier', 'title', 'archiveNomination', 'archiveActionDate', 'archiveStatus'],
						'rows' => [
							['mar', 'Z-mar', 'Zaak mar', 'vernietigen', '2026-03-01', 'archived'],
							['jun', 'Z-jun', 'Zaak jun', 'vernietigen', '2026-06-01T00:00:00+00:00', 'archived'],
							['sep', 'Z-sep', 'Zaak sep', 'blijvend_bewaren', '2026-09-01', 'nog_te_archiveren'],
						],
					]],
				],
			],
			'retention-overdue' => ['sections' => [['key' => 'overdue', 'groups' => [['key' => 'Total', 'value' => 2.0]]]]],
			'retention-by-year' => ['sections' => [
				['key' => 'toDestroy', 'groups' => [
					['label' => '2025', 'value' => 1.0],
					['label' => '2026', 'value' => 2.0],
					['label' => '2027', 'value' => 0.0],
					['label' => '2031', 'value' => 1.0],
				]],
				['key' => 'toTransfer', 'groups' => [
					['label' => '2025', 'value' => 0.0],
					['label' => '2026', 'value' => 1.0],
					['label' => '2027', 'value' => 0.0],
					['label' => '2031', 'value' => 0.0],
				]],
				['key' => 'total', 'groups' => [
					['label' => '2025', 'value' => 1.0],
					['label' => '2026', 'value' => 3.0],
					['label' => '2027', 'value' => 0.0],
					['label' => '2031', 'value' => 1.0],
				]],
			]],
		];
		$figures = new RetentionTemplateFigures();

		$report = $figures->year(render: $renders['retention'], year: 2026);
		$report['overdue'] = $figures->overdue(render: $renders['retention-overdue']);
		$report['byYear'] = $figures->byYear(render: $renders['retention-by-year']);

		$this->assertSame(expected: [2026, 2, 1, 2], actual: [$report['year'], $report['toDestroy'], $report['toTransfer'], $report['overdue']]);
		$this->assertSame(expected: ['mar', 'jun', 'sep'], actual: array_column($report['cases'], 'id'));
		$this->assertSame(expected: '2026-06-01', actual: $report['cases'][1]['archiveActionDate']);
		$this->assertSame(expected: ['CaseDetail', 'mar'], actual: [$report['cases'][0]['routeName'], $report['cases'][0]['routeId']]);
		$this->assertSame(
			expected: [
				['year' => 2025, 'toDestroy' => 1, 'toTransfer' => 0, 'total' => 1],
				['year' => 2026, 'toDestroy' => 2, 'toTransfer' => 1, 'total' => 3],
				['year' => 2031, 'toDestroy' => 1, 'toTransfer' => 0, 'total' => 1],
			],
			actual: $report['byYear']
		);
	}//end testTheTemplateRenderGivesTheFiguresOfTheFormerCode()

	/**
	 * A render without sections gives an empty report.
	 *
	 * @return void
	 */
	public function testAnEmptyRenderGivesAnEmptyReport(): void {
		$figures = new RetentionTemplateFigures();

		$this->assertSame(expected: [], actual: $figures->byYear(render: ['sections' => []]));
		$this->assertSame(expected: 0, actual: $figures->overdue(render: []));
	}//end testAnEmptyRenderGivesAnEmptyReport()

	/**
	 * The controller answers the audience for the given year and refuses everyone else.
	 *
	 * @return void
	 */
	public function testTheControllerIsForTheReportingAudience(): void {
		$report = $this->createMock(RetentionReportInterface::class);
		$report->expects($this->once())->method('forYear')
			->with($this->identicalTo(value: 2025))
			->willReturn(['year' => 2025]);

		$answer = $this->controller(report: $report, inAudience: true)->index(year: '2025');
		$this->assertSame(expected: [Http::STATUS_OK, 2025], actual: [$answer->getStatus(), $answer->getData()['year']]);

		$refusedReport = $this->createMock(RetentionReportInterface::class);
		$refusedReport->expects($this->never())->method('forYear');
		$refused = $this->controller(report: $refusedReport, inAudience: false)->index();
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $refused->getStatus());
	}//end testTheControllerIsForTheReportingAudience()

	/**
	 * Opening the Archiving card asks for no year, so the report opens on the current year;
	 * an unreadable year is treated the same way.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-report/spec.md#requirement-the-archiving-card-opens-the-retention-report
	 */
	public function testTheCardOpensTheCurrentYear(): void {
		$thisYear = (int)(new DateTimeImmutable('today'))->format('Y');
		foreach (['', '25', 'next'] as $asked) {
			$report = $this->createMock(RetentionReportInterface::class);
			$report->expects($this->once())->method('forYear')
				->with($this->identicalTo(value: $thisYear))
				->willReturn(['year' => $thisYear]);

			$answer = $this->controller(report: $report, inAudience: true)->index(year: $asked);
			$this->assertSame(expected: $thisYear, actual: $answer->getData()['year'], message: "year '$asked'");
		}
	}//end testTheCardOpensTheCurrentYear()

	/**
	 * The controller for a signed-in reader.
	 *
	 * @param RetentionReportInterface $report     The report.
	 * @param bool                     $inAudience Whether the reader is in the reporting audience.
	 *
	 * @return RetentionReportController The controller.
	 */
	private function controller(RetentionReportInterface $report, bool $inAudience): RetentionReportController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$audience = $this->createMock(ReportingAudienceInterface::class);
		$audience->method('isInAudience')->willReturn($inAudience);

		return new RetentionReportController(
			request: $this->createMock(IRequest::class),
			userSession: $session,
			audience: $audience,
			report: $report
		);
	}//end controller()

	/**
	 * A missing report engine or template answers 503 with the message instead of a bare 500.
	 *
	 * @return void
	 */
	public function testAnUnavailableEngineAnswers503(): void {
		$report = $this->createMock(RetentionReportInterface::class);
		$report->method('forYear')->willThrowException(new \RuntimeException('reimport the dossiq register'));

		$answer = $this->controller(report: $report, inAudience: true)->index(year: '2026');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $answer->getStatus());
		$this->assertSame(expected: 'reimport the dossiq register', actual: $answer->getData()['message']);
	}//end testAnUnavailableEngineAnswers503()
}//end class
