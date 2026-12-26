<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use DateTimeImmutable;
use OCA\Dossiq\Controller\SupervisionPlanController;
use OCA\Dossiq\Service\Inspection\SupervisionPlanProgress;
use OCA\Dossiq\Service\Inspection\SupervisionPlanReader;
use OCA\Dossiq\Service\Inspection\SupervisionScheduleProposal;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The plan's figures and its proposal answer what the reader read, and refuse with its status.
 */
class SupervisionPlanControllerTest extends TestCase {

	/**
	 * The controller over a reader that answers the given read.
	 *
	 * @param array<string, mixed> $read The reader's answer.
	 * @param string               $from The `from` parameter.
	 * @param array<string, mixed> $year   The reader's answer to the year lookup.
	 * @param string               $format The `format` parameter.
	 * @param string               $period The `period` parameter.
	 *
	 * @return SupervisionPlanController The controller.
	 */
	private function controller(
		array $read,
		string $from='',
		array $year=['status' => 404],
		string $format='json',
		string $period=''
	): SupervisionPlanController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default=null) use ($from, $format, $period): mixed {
				if ($key === 'from') {
					return $from;
				}

				if ($key === 'period' && $period !== '') {
					return $period;
				}

				if ($key === 'format') {
					return $format;
				}

				return $default;
			}
		);

		$reader = $this->createMock(originalClassName: SupervisionPlanReader::class);
		$reader->method('read')->willReturn($read);
		$reader->method('idForYear')->willReturn($year);

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-11-24T10:00:00+01:00'));

		$progress = new SupervisionPlanProgress();

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, $params=[]): string {
				if ($params === []) {
					return str_replace('%%', '%', $text);
				}

				return vsprintf($text, (array)$params);
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count, array $params=[]): string {
				$text = $many;
				if ($count === 1) {
					$text = $one;
				}

				return vsprintf(str_replace('%n', (string)$count, $text), $params);
			}
		);
		$l10n->method('getLanguageCode')->willReturn('en');
		$l10n->method('getLocaleCode')->willReturn('en_GB');

		return new SupervisionPlanController(
			request: $request,
			reader: $reader,
			progress: $progress,
			proposal: new SupervisionScheduleProposal(progress: $progress, time: $time),
			l10n: $l10n
		);
	}//end controller()

	/**
	 * A found plan with two categories and one completed inspection.
	 *
	 * @return array<string, mixed> The read.
	 */
	private function found(): array {
		return [
			'status'      => SupervisionPlanReader::FOUND,
			'plan'        => ['id' => 'plan-2026', 'year' => 2026, 'capacityHours' => 1600],
			'categories'  => [
				['id' => 'hos', 'name' => 'Hospitality', 'planned' => 40, 'order' => 1, 'hoursPerInspection' => 6],
				['id' => 'con', 'name' => 'Construction', 'planned' => 60, 'order' => 2, 'hoursPerInspection' => 12],
			],
			'inspections' => [['planCategory' => 'hos', 'scheduledAt' => '2026-03-02', 'completedAt' => '2026-03-02']],
		];
	}//end found()

	/**
	 * The figures are the measure of what was read.
	 *
	 * @return void
	 */
	public function testProgressAnswersTheFigures(): void {
		$response = $this->controller(read: $this->found())->progress(id: 'plan-2026');
		$data     = $response->getData();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 100, actual: $data['scheduled']);
		$this->assertSame(expected: 1, actual: $data['completed']);
		$this->assertSame(expected: ['1 of 40', '0 of 60'], actual: array_column($data['categories'], 'label'));
		$this->assertStringStartsWith(prefix: 'Annual supervision plan: 100 inspections across hospitality and construction', string: $data['description']);
	}//end testProgressAnswersTheFigures()

	/**
	 * `period=quarter` (the board's Kwartaal) is passed to the measure and named in the answer, with the
	 * completion's caption for a quarter; without it the figures count the year.
	 *
	 * @return void
	 */
	public function testTheQuarterIsAskedWithPeriod(): void {
		$year    = $this->controller(read: $this->found())->progress(id: 'plan-2026')->getData();
		$quarter = $this->controller(read: $this->found(), period: 'quarter')->progress(id: 'plan-2026')->getData();
		$other   = $this->controller(read: $this->found(), period: 'week')->progress(id: 'plan-2026')->getData();

		$this->assertSame(expected: 'year', actual: $year['period']);
		$this->assertSame(expected: 'of the annual target', actual: $year['targetLine']);
		$this->assertSame(expected: 'quarter', actual: $quarter['period']);
		$this->assertSame(expected: "of the quarter's target", actual: $quarter['targetLine']);
		$this->assertSame(expected: 'year', actual: $other['period']);
	}//end testTheQuarterIsAskedWithPeriod()

	/**
	 * Each risk profile carries the line the board's Next inspection column reads.
	 *
	 * @return void
	 */
	public function testEachRiskProfileSaysWhenItsObjectsComeUpNext(): void {
		$read = $this->found();
		$read['categories'][0]['riskFrequency'] = [['profile' => 'high', 'objects' => 10, 'visitsPerYear' => 4]];

		$rows = $this->controller(read: $read)->progress(id: 'plan-2026')->getData()['riskProfiles'];

		$this->assertSame(expected: 'high', actual: $rows[0]['profile']);
		$this->assertMatchesRegularExpression(pattern: '/^\d+ in \w+, \d+ in \w+$/u', string: $rows[0]['nextInspections']);
		$this->assertSame(expected: 7, actual: array_sum(array_column($rows[0]['nextVisits'], 'count')));
	}//end testEachRiskProfileSaysWhenItsObjectsComeUpNext()

	/**
	 * The proposal starts on the `from` day, or today, and says nothing was written.
	 *
	 * @return void
	 */
	public function testTheProposalStartsOnTheGivenDayOrToday(): void {
		$given = $this->controller(read: $this->found(), from: '2026-01-05')->scheduleProposal(id: 'plan-2026')->getData();
		$today = $this->controller(read: $this->found())->scheduleProposal(id: 'plan-2026')->getData();

		$this->assertFalse(condition: $given['written']);
		$this->assertSame(expected: '2026-01-05', actual: $given['categories'][0]['visits'][0]['date']);
		$this->assertSame(expected: '2026-11-24', actual: $today['categories'][0]['visits'][0]['date']);
	}//end testTheProposalStartsOnTheGivenDayOrToday()

	/**
	 * A refusal of the reader is answered with its status and a sentence.
	 *
	 * @return void
	 */
	public function testRefusalsKeepTheReadersStatus(): void {
		foreach ([Http::STATUS_NOT_FOUND, Http::STATUS_SERVICE_UNAVAILABLE, Http::STATUS_INTERNAL_SERVER_ERROR] as $status) {
			$progress = $this->controller(read: ['status' => $status])->progress(id: 'plan-2026');
			$proposal = $this->controller(read: ['status' => $status])->scheduleProposal(id: 'plan-2026');

			$this->assertSame(expected: $status, actual: $progress->getStatus());
			$this->assertSame(expected: $status, actual: $proposal->getStatus());
			$this->assertNotSame(expected: '', actual: $progress->getData()['error']);
		}
	}//end testRefusalsKeepTheReadersStatus()

	/**
	 * The plan of a year answers its figures; a year with no plan, or no year, is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function testTheFiguresOfAYear(): void {
		$found = $this->controller(read: $this->found(), year: ['status' => 200, 'id' => 'plan-2026'])->progressForYear(year: '2026');
		$this->assertSame(expected: Http::STATUS_OK, actual: $found->getStatus());
		$this->assertSame(expected: 100, actual: $found->getData()['scheduled']);

		$none = $this->controller(read: $this->found())->progressForYear(year: '2031');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $none->getStatus());

		$down = $this->controller(read: $this->found(), year: ['status' => 503])->progressForYear(year: '2026');
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $down->getStatus());

		$word = $this->controller(read: $this->found(), year: ['status' => 200, 'id' => 'plan-2026'])->progressForYear(year: 'next');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $word->getStatus());
	}//end testTheFiguresOfAYear()

	/**
	 * The plan of a year answers its proposed schedule, which writes nothing; a year with no plan, or no year, is
	 * refused with the reader's status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-3
	 */
	public function testTheProposalOfAYear(): void {
		$found = $this->controller(read: $this->found(), from: '2026-01-05', year: ['status' => 200, 'id' => 'plan-2026'])
			->scheduleProposalForYear(year: '2026');
		$this->assertSame(expected: Http::STATUS_OK, actual: $found->getStatus());
		$this->assertFalse(condition: $found->getData()['written']);
		$this->assertSame(expected: '2026-01-05', actual: $found->getData()['categories'][0]['firstDate']);

		$none = $this->controller(read: $this->found())->scheduleProposalForYear(year: '2031');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $none->getStatus());

		$down = $this->controller(read: $this->found(), year: ['status' => 503])->scheduleProposalForYear(year: '2026');
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $down->getStatus());

		$word = $this->controller(read: $this->found(), year: ['status' => 200, 'id' => 'plan-2026'])->scheduleProposalForYear(year: 'next');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $word->getStatus());
	}//end testTheProposalOfAYear()

	/**
	 * Download: the year's figures as a CSV, a row per category and the total; a refusal stays a refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function testTheFiguresOfAYearDownloadAsCsv(): void {
		$csv = $this->controller(read: $this->found(), year: ['status' => 200, 'id' => 'plan-2026'], format: 'csv')
			->progressForYear(year: '2026');
		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $csv);
		$this->assertSame(expected: 'text/csv; charset=utf-8', actual: $csv->getHeaders()['Content-Type']);
		$this->assertStringContainsString(needle: 'supervision-plan-2026.csv', haystack: $csv->getHeaders()['Content-Disposition']);

		$rows = $this->rowsOf(csv: $csv);
		$header = ['Category', 'Planned', 'Completed', 'Cancelled', 'Still to do', 'Completion (%)', 'Inspectors', 'Hours needed by risk'];
		$this->assertSame(expected: $header, actual: $rows[0]);
		$this->assertSame(expected: ['Hospitality', '40', '1', '0', '39', '3', '0'], actual: array_slice($rows[1], 0, 7));
		$this->assertSame(expected: ['Construction', '60', '0', '0', '60', '0', '0'], actual: array_slice($rows[2], 0, 7));
		$this->assertSame(expected: ['Total', '100', '1', '0', '99', '1', ''], actual: array_slice($rows[3], 0, 7));
		$this->assertCount(expectedCount: 4, haystack: $rows);

		$none = $this->controller(read: $this->found(), format: 'csv')->progressForYear(year: '2031');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $none->getStatus());
		$this->assertNotInstanceOf(expected: DataDownloadResponse::class, actual: $none);
	}//end testTheFiguresOfAYearDownloadAsCsv()

	/**
	 * Suggest a schedule: the proposal downloads as one row per proposed visit and still writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function testTheProposalOfAYearDownloadsAsCsv(): void {
		$json = $this->controller(read: $this->found(), from: '2026-01-05', year: ['status' => 200, 'id' => 'plan-2026'])
			->scheduleProposalForYear(year: '2026')->getData();
		$visits = 0;
		foreach ($json['categories'] as $category) {
			$visits += count($category['visits']);
		}

		$csv = $this->controller(read: $this->found(), from: '2026-01-05', year: ['status' => 200, 'id' => 'plan-2026'], format: 'csv')
			->scheduleProposalForYear(year: '2026');
		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $csv);
		$this->assertStringContainsString(needle: 'supervision-schedule-proposal-2026.csv', haystack: $csv->getHeaders()['Content-Disposition']);

		$rows = $this->rowsOf(csv: $csv);
		$this->assertSame(expected: ['Category', 'Proposed date', 'Risk profile'], actual: $rows[0]);
		$this->assertGreaterThan(expected: 0, actual: $visits);
		$this->assertCount(expectedCount: $visits + 1, haystack: $rows);
		$this->assertSame(expected: [$json['categories'][0]['name'], $json['categories'][0]['firstDate']], actual: array_slice($rows[1], 0, 2));
		$this->assertSame(expected: (string)$json['categories'][0]['visits'][0]['riskProfile'], actual: $rows[1][2]);
		$this->assertNotSame(expected: $rows[1][1], actual: $rows[1][2]);
	}//end testTheProposalOfAYearDownloadsAsCsv()

	/**
	 * The rows of a CSV download, its byte order mark checked and dropped.
	 *
	 * @param DataDownloadResponse $csv The download.
	 *
	 * @return list<list<string>> The rows, the header first.
	 */
	private function rowsOf(DataDownloadResponse $csv): array {
		$body = $csv->render();
		$this->assertStringStartsWith(prefix: "\u{FEFF}", string: $body);

		$rows = [];
		foreach (explode("\n", trim(str_replace("\r", '', substr($body, 3)))) as $line) {
			$rows[] = str_getcsv($line, ',', '"', '');
		}

		return $rows;
	}//end rowsOf()
}//end class
