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
use OCA\Dossiq\Service\Archival\RetentionFigures;
use OCA\Dossiq\Service\Archival\RetentionReport;
use OCA\Dossiq\Service\SettingsService;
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
	 * Counts the chosen year's actions, the cases per year and the overdue ones.
	 *
	 * @return void
	 */
	public function testTheYearsDestroyedAndTransferredCases(): void {
		$figures = (new RetentionFigures())->compute(
			cases: [
				$this->closed(id: 'sep', nomination: 'blijvend_bewaren', date: '2026-09-01', status: 'nog_te_archiveren'),
				$this->closed(id: 'mar', nomination: 'vernietigen', date: '2026-03-01', status: 'archived'),
				$this->closed(id: 'jun', nomination: 'vernietigen', date: '2026-06-01T00:00:00+00:00', status: 'archived'),
				$this->closed(id: 'old', nomination: 'vernietigen', date: '2025-01-01', status: 'nog_te_archiveren'),
				$this->closed(id: 'next', nomination: 'vernietigen', date: '2031-05-01', status: 'nog_te_archiveren'),
				$this->closed(id: 'none', nomination: '', date: '2026-02-01', status: 'nog_te_archiveren'),
				$this->closed(id: 'undated', nomination: 'vernietigen', date: '', status: 'nog_te_archiveren'),
			],
			year: 2026,
			today: '2026-12-08'
		);

		$this->assertSame(expected: [2026, 2, 1], actual: [$figures['year'], $figures['toDestroy'], $figures['toTransfer']]);
		$this->assertSame(expected: ['mar', 'jun', 'sep'], actual: array_column($figures['cases'], 'id'));
		$this->assertSame(expected: '2026-06-01', actual: $figures['cases'][1]['archiveActionDate']);
		// Past its date and still waiting: 'sep' (1 September) and 'old'; 'mar' and 'jun' are archived.
		$this->assertSame(expected: 2, actual: $figures['overdue']);
		$this->assertSame(
			expected: [
				['year' => 2025, 'toDestroy' => 1, 'toTransfer' => 0, 'total' => 1],
				['year' => 2026, 'toDestroy' => 2, 'toTransfer' => 1, 'total' => 3],
				['year' => 2031, 'toDestroy' => 1, 'toTransfer' => 0, 'total' => 1],
			],
			actual: $figures['byYear']
		);
		$this->assertSame(expected: ['CaseDetail', 'mar'], actual: [$figures['cases'][0]['routeName'], $figures['cases'][0]['routeId']]);
	}//end testTheYearsDestroyedAndTransferredCases()

	/**
	 * A waiting case whose action date is today is not overdue yet; one a day past it is.
	 *
	 * @return void
	 */
	public function testACaseDueTodayIsNotOverdue(): void {
		$figures = (new RetentionFigures())->compute(
			cases: [
				$this->closed(id: 'today', nomination: 'vernietigen', date: '2026-12-08', status: 'nog_te_archiveren'),
				$this->closed(id: 'yesterday', nomination: 'vernietigen', date: '2026-12-07', status: 'nog_te_archiveren'),
			],
			year: 2026,
			today: '2026-12-08'
		);

		$this->assertSame(expected: 1, actual: $figures['overdue']);
	}//end testACaseDueTodayIsNotOverdue()

	/**
	 * The service reads the closed cases; without OpenRegister the report is empty.
	 *
	 * @return void
	 */
	public function testTheServiceReadsTheClosedCases(): void {
		$store = new class() {
			/**
			 * The queries asked.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Answers one closed case.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>> The cases.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return [['id' => 'c', 'archiveNomination' => 'vernietigen', 'archiveActionDate' => '2026-04-01']];
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => '1', 'case_schema' => '2'][$key] ?? $default
		);

		$report = (new RetentionReport(settingsService: $settings))->forYear(year: 2026, today: new DateTimeImmutable('2026-12-08'));
		$this->assertSame(expected: 1, actual: $report['toDestroy']);
		$this->assertTrue(condition: $store->queries[0]['isFinalStatus']);

		$absent = $this->createMock(SettingsService::class);
		$absent->method('getObjectService')->willReturn(null);
		$empty = (new RetentionReport(settingsService: $absent))->forYear(year: 2026, today: new DateTimeImmutable('2026-12-08'));
		$this->assertSame(expected: [0, 0, [], []], actual: [$empty['toDestroy'], $empty['overdue'], $empty['byYear'], $empty['cases']]);
	}//end testTheServiceReadsTheClosedCases()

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
			$report = $this->createMock(originalClassName: RetentionReportInterface::class);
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
	 * A closed case.
	 *
	 * @param string $id         The id.
	 * @param string $nomination The archive nomination.
	 * @param string $date       The archive action date.
	 * @param string $status     The archive status.
	 *
	 * @return array<string, mixed> The case.
	 */
	private function closed(string $id, string $nomination, string $date, string $status): array {
		return [
			'id' => $id,
			'identifier' => 'Z-'.$id,
			'title' => 'Zaak '.$id,
			'archiveNomination' => $nomination,
			'archiveActionDate' => $date,
			'archiveStatus' => $status,
		];
	}//end closed()
}//end class
