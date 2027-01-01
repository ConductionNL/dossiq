<?php

/**
 * Tests for the complaint patterns: the quarter, the counts, the notes, the
 * answer and its PDF. None of them carries an employee.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Complaint;

use DateTimeImmutable;
use OCA\Dossiq\Service\Complaint\ComplaintCaseRows;
use OCA\Dossiq\Service\Complaint\ComplaintPatternFigures;
use OCA\Dossiq\Service\Complaint\ComplaintPatterns;
use OCA\Dossiq\Service\Complaint\ComplaintPatternsPdf;
use OCA\Dossiq\Service\Complaint\QuarterParam;
use OCA\Dossiq\Service\Complaint\QuarterPeriod;
use OCA\Dossiq\Service\Export\PlainTextPdf;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Tests for QuarterPeriod, ComplaintCaseRows, ComplaintPatternFigures, ComplaintPatterns and ComplaintPatternsPdf.
 *
 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 */
class ComplaintPatternsTest extends TestCase {

	/**
	 * A category rose 200 percent, so a flag at 250 percent leaves it out and
	 * a flag at 100 percent keeps it.
	 *
	 * @return void
	 */
	public function testTheRiseFlagIsTheShareTheCallerNames(): void {
		$rows = (new ComplaintCaseRows())->complaints(cases: $this->complaints());
		$period = new QuarterPeriod(year: 2026, quarter: 3);

		$strict = (new ComplaintPatternFigures())->withRiseFlag(percent: 250)->compute(period: $period, complaints: $rows, dispositions: []);
		$loose = (new ComplaintPatternFigures())->withRiseFlag(percent: 100)->compute(period: $period, complaints: $rows, dispositions: []);
		$default = (new ComplaintPatternFigures())->compute(period: $period, complaints: $rows, dispositions: []);

		$this->assertSame(expected: [null, null], actual: $strict['byCategory']['risePercent']);
		$this->assertSame(expected: [200, null], actual: $loose['byCategory']['risePercent']);
		$this->assertSame(expected: [200, null], actual: $default['byCategory']['risePercent']);
	}//end testTheRiseFlagIsTheShareTheCallerNames()

	/**
	 * An empty parameter is the last full quarter; a named one is read as named.
	 *
	 * @return void
	 */
	public function testQuarterFromParam(): void {
		$last = (new QuarterParam())->period(param: '', now: new DateTimeImmutable('2026-01-15'));
		$this->assertSame(expected: [2025, 4], actual: [$last->year, $last->quarter]);
		$this->assertSame(expected: ['2025-10-01', '2025-12-31'], actual: [$last->firstDay(), $last->lastDay()]);

		$named = (new QuarterParam())->period(param: '2026-Q3', now: new DateTimeImmutable());
		$this->assertSame(expected: '2026-04-01', actual: $named->previous()->firstDay());
		$this->assertSame(expected: ['2025-10', '2026-09'], actual: [$named->trailingMonths()[0], $named->trailingMonths()[11]]);

		$this->assertNull(actual: (new QuarterParam())->period(param: '2026-Q5'));
	}//end testQuarterFromParam()

	/**
	 * The counts per category flag a rise above half; the handling figures
	 * count only final dispositions.
	 *
	 * @return void
	 */
	public function testFiguresCountTheQuarterAgainstTheOneBefore(): void {
		$figures = (new ComplaintPatternFigures())->compute(
			period: new QuarterPeriod(year: 2026, quarter: 3),
			complaints: (new ComplaintCaseRows())->complaints(cases: $this->complaints()),
			dispositions: [
				'a1' => ['closureDate' => '2026-07-20', 'opinion' => 'upheld'],
				'a2' => ['closureDate' => '2026-09-30', 'opinion' => 'dismissed'],
			],
		);

		$this->assertSame(expected: ['Wachttijd balie', 'Bejegening'], actual: $figures['byCategory']['labels']);
		$this->assertSame(expected: [3, 1], actual: $figures['byCategory']['counts']);
		$this->assertSame(expected: [200, null], actual: $figures['byCategory']['risePercent']);
		$this->assertSame(expected: ['labels' => ['email'], 'counts' => [4]], actual: $figures['byChannel']);
		$this->assertSame(expected: 4, actual: $figures['count']);
		$this->assertSame(expected: [2, 1, 1], actual: array_slice($figures['byMonth']['counts'], 9));
		$this->assertSame(expected: 2, actual: $figures['handling']['handled']);
		$this->assertSame(expected: 50, actual: $figures['handling']['withinAwbPercent']);
		$this->assertSame(expected: 50, actual: $figures['handling']['upheldPercent']);
		$this->assertSame(
			expected: ['category' => 'Wachttijd balie', 'count' => 3, 'averageDays' => 54, 'upheldPercent' => 50],
			actual: $figures['handling']['resolutionByCategory'][0]
		);
	}//end testFiguresCountTheQuarterAgainstTheOneBefore()

	/**
	 * The answer carries the board's keys, the notes against the targets, the
	 * system report, and no employee anywhere.
	 *
	 * @return void
	 */
	public function testTheAnswerCarriesNoEmployee(): void {
		$store = new class($this->complaints()) {
			/**
			 * @param list<array<string, mixed>> $rows The complaints.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 * @return list<array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				return $this->rows;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => [
			'register' => '1',
			'case_schema' => '2',
			'complaint_target_per_month' => '0',
		][$key] ?? $default);

		$answer = (new ComplaintPatterns(
			settingsService: $settings,
			l10n: $this->l10n(),
			figures: new ComplaintPatternFigures()
		))->forQuarter(period: new QuarterPeriod(year: 2026, quarter: 3));

		$this->assertTrue(condition: $answer['available']);
		$this->assertSame(expected: 'Third quarter 2026', actual: $answer['quarterLabel']);
		$this->assertSame(expected: 'Target: at most 0. Above target', actual: $answer['kpis']['perMonthNote']);
		$this->assertSame(expected: 'No complaint was handled this quarter', actual: $answer['kpis']['upheldNote']);
		$this->assertSame(expected: array_fill(0, 12, 0), actual: $answer['byMonth']['target']);
		// The channel breakdown names each intake channel in words, not by its stored code.
		$this->assertNotContains(needle: 'email', haystack: $answer['byChannel']['labels']);
		$this->assertContains(needle: 'Email', haystack: $answer['byChannel']['labels']);
		$this->assertStringContainsString(needle: 'Wachttijd balie (3 complaints, from 1 to 3)', haystack: $answer['findings'][0]['text']);
		$this->assertSame(expected: '1 category rose by more than 50 percent in the third quarter 2026', actual: $answer['findings'][0]['title']);
		$this->assertNotSame(expected: '', actual: $answer['findings'][0]['action']);
		$this->assertStringNotContainsString(needle: 'j.jansen', haystack: json_encode($answer));
		$this->assertArrayNotHasKey(key: 'employeeAlerts', array: $answer);

		$pdf = (new ComplaintPatternsPdf(l10n: $this->l10n(), writer: new PlainTextPdf()))->render(patterns: $answer);
		$this->assertStringStartsWith(prefix: '%PDF-1.4', string: $pdf);
		$this->assertStringEndsWith(suffix: "%%EOF\n", string: $pdf);
		$this->assertStringContainsString(needle: '(Third quarter 2026) Tj', haystack: $pdf);
		$this->assertStringContainsString(needle: 'Look at what these complaints have in common', haystack: $pdf);
	}//end testTheAnswerCarriesNoEmployee()

	/**
	 * Without the object service the answer says it is not available.
	 *
	 * @return void
	 */
	public function testUnavailableWithoutTheComplaintSchema(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);

		$answer = (new ComplaintPatterns(
			settingsService: $settings,
			l10n: $this->l10n(),
			figures: new ComplaintPatternFigures()
		))->forQuarter(period: new QuarterPeriod(year: 2026, quarter: 3));

		$this->assertSame(expected: ['available' => false], actual: $answer);
	}//end testUnavailableWithoutTheComplaintSchema()

	/**
	 * Final dispositions feed the handling figures; one awaiting approval does not count.
	 *
	 * A numeric target replaces its default, a non-numeric one keeps the default,
	 * and the PDF lists the handling time per category.
	 *
	 * @return void
	 */
	public function testFinalDispositionsAndConfiguredTargetsShapeTheAnswer(): void {
		$closed = [
			'a1' => '2026-07-11',
			'a3' => 'unknown',
			'a4' => '2026-09-20',
		];
		$cases = array_map(static fn (array $case): array => $case + ['endDate' => ($closed[$case['id']] ?? '')], $this->complaints());
		$findings = [
			['case' => 'a1', 'verdict' => 'upheld', 'recordedAt' => '2026-07-10T09:00:00+00:00'],
			['case' => 'a1', 'verdict' => 'dismissed', 'recordedAt' => '2026-07-02T09:00:00+00:00'],
			['case' => 'a2', 'verdict' => 'upheld', 'recordedAt' => '2026-07-04T09:00:00+00:00'],
			['case' => 'a3', 'verdict' => 'upheld', 'recordedAt' => '2026-08-11T09:00:00+00:00'],
			['case' => 'a4', 'verdict' => 'dismissed', 'recordedAt' => '2026-09-19T09:00:00+00:00'],
			['case' => 'zz', 'verdict' => 'upheld', 'recordedAt' => '2026-09-19T09:00:00+00:00'],
		];
		$store = new class($cases, $findings) {
			/** @var list<array<string, mixed>> */
			public array $queries = [];

			/**
			 * @param list<array<string, mixed>> $cases    The complaint cases.
			 * @param list<array<string, mixed>> $findings The findings.
			 */
			public function __construct(private array $cases, private array $findings) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 * @return list<array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return $this->cases;
			}

			/**
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 * @return list<array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->queries[] = ['register' => $register, 'schema' => $schema] + $filters;

				return $this->findings;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => [
			'register' => '1',
			'case_schema' => '2',
			'complaint_target_per_month' => ' 7 ',
			'complaint_target_within_awb' => 'many',
		][$key] ?? $default);

		$answer = (new ComplaintPatterns(
			settingsService: $settings,
			l10n: $this->l10n(),
			figures: new ComplaintPatternFigures()
		))->forQuarter(period: new QuarterPeriod(year: 2026, quarter: 3));

		$this->assertSame(expected: ['register' => 1, 'schema' => 2], actual: $store->queries[0]['@self']);
		$this->assertSame(expected: 'klacht-behandeling', actual: $store->queries[0]['caseTypeIdentifier']);
		$this->assertSame(expected: ['gte' => '2025-10-01', 'lte' => '2026-09-30'], actual: $store->queries[0]['startDate']);
		$this->assertSame(expected: ['register' => 'dossiq', 'schema' => 'finding', '_limit' => 10000], actual: $store->queries[1]);
		$this->assertSame(expected: array_fill(0, 12, 7), actual: $answer['byMonth']['target']);
		$this->assertSame(expected: 'Target: at most 7. On target', actual: $answer['kpis']['perMonthNote']);
		$this->assertSame(
			expected: [
				['category' => 'Wachttijd balie', 'count' => 3, 'averageDays' => $answer['resolutionByCategory'][0]['averageDays'], 'upheldPercent' => 100],
				['category' => 'Bejegening', 'count' => 1, 'averageDays' => $answer['resolutionByCategory'][1]['averageDays'], 'upheldPercent' => 0],
			],
			actual: $answer['resolutionByCategory']
		);
		$this->assertGreaterThan(0, actual: $answer['resolutionByCategory'][0]['averageDays']);
		$this->assertSame(expected: 50, actual: $answer['kpis']['upheldPercent']);

		$pdf = (new ComplaintPatternsPdf(l10n: $this->l10n(), writer: new PlainTextPdf()))->render(patterns: $answer);
		$days = (string)$answer['resolutionByCategory'][1]['averageDays'];
		$this->assertStringContainsString(needle: '(  Bejegening: 1 complaints, '.$days.' days on average, 0 % well-founded) Tj', haystack: $pdf);
	}//end testFinalDispositionsAndConfiguredTargetsShapeTheAnswer()

	/**
	 * A quarter in which no category rose has no finding.
	 *
	 * @return void
	 */
	public function testAQuarterWithoutARiseHasNoFinding(): void {
		$rows = [
			['id' => 'c1', 'startDate' => '2026-07-02', 'properties' => [['name' => 'klachtCategorie', 'value' => 'Bejegening']]],
			['id' => 'p1', 'startDate' => '2026-04-02', 'properties' => [['name' => 'klachtCategorie', 'value' => 'Bejegening']]],
			['id' => 'p2', 'startDate' => '2026-05-02', 'properties' => [['name' => 'klachtCategorie', 'value' => 'Bejegening']]],
		];
		$store = new class($rows) {
			/**
			 * @param list<array<string, mixed>> $rows The complaints.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 * @return list<array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				return $this->rows;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => [
			'register' => '1',
			'case_schema' => '2',
		][$key] ?? $default);

		$answer = (new ComplaintPatterns(
			settingsService: $settings,
			l10n: $this->l10n(),
			figures: new ComplaintPatternFigures()
		))->forQuarter(period: new QuarterPeriod(year: 2026, quarter: 3));

		$this->assertTrue(condition: $answer['available']);
		$this->assertSame(expected: [], actual: $answer['findings']);
		$this->assertSame(expected: array_fill(0, 12, 10), actual: $answer['byMonth']['target']);
	}//end testAQuarterWithoutARiseHasNoFinding()

	/**
	 * Complaint cases over the third quarter of 2026 and the quarter before.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function complaints(): array {
		$row = static fn (string $id, string $date, string $category): array => [
			'id' => $id,
			'startDate' => $date,
			'intakeChannel' => 'email',
			'assignee' => 'j.jansen',
			'properties' => [
				['name' => 'klachtCategorie', 'value' => $category],
				['name' => 'afdeling', 'value' => 'Publiekszaken'],
			],
		];

		return [
			$row('a1', '2026-07-01', 'Wachttijd balie'),
			$row('a2', '2026-07-03', 'Wachttijd balie'),
			$row('a3', '2026-08-10', 'Wachttijd balie'),
			$row('a4', '2026-09-10', 'Bejegening'),
			$row('p1', '2026-05-02', 'Wachttijd balie'),
			$row('p2', '2026-05-03', 'Bejegening'),
		];
	}//end complaints()

	/**
	 * A translator that formats the source text.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count, array $parameters = []): string {
				$text = $many;
				if ($count === 1) {
					$text = $one;
				}

				return vsprintf(str_replace('%n', (string)$count, $text), $parameters);
			}
		);

		return $l10n;
	}//end l10n()
}//end class
