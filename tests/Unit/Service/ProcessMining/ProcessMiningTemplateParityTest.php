<?php
/**
 * Parity test for the process-mining report template on OpenRegister's report engine.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\ProcessMining
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/process-mining-template/specs/process-mining-bottlenecks/spec.md#requirement-process-mining-figures-are-a-report-template
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\ProcessMining;

use DateTimeImmutable;
use OCA\Dossiq\Service\ProcessMining\ThroughputTrendCalculator;
use OCA\Dossiq\Service\ProcessMining\TransitionMatrixBuilder;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Evaluates the shipped process-mining template's sections over a fixture the way
 * the engine documents them (docs/Features/report-template-status-history.md in
 * OpenRegister: every change of the status field is one transition, the value a
 * case is created with is not one), and compares each figure with what the old
 * process mining classes compute for the same fixture.
 */
#[UsesClass(TransitionMatrixBuilder::class)]
#[UsesClass(ThroughputTrendCalculator::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\ProcessMining\TransitionTally::class)]
#[UsesClass(\OCA\Dossiq\Service\ProcessMining\StatusLabels::class)]
class ProcessMiningTemplateParityTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * Cases with their statuses in the order they were set, and their end date.
	 * Case c3 goes back to intake (rework), c4 is still open.
	 *
	 * @var array<string, array{statuses: array<int, string>, endDate: ?string}>
	 */
	private const CASES = [
		'c1' => ['statuses' => ['intake', 'review', 'decision'], 'endDate' => '2026-12-02T10:00:00+00:00'],
		'c2' => ['statuses' => ['intake', 'review', 'decision'], 'endDate' => '2026-12-09T10:00:00+00:00'],
		'c3' => ['statuses' => ['intake', 'review', 'intake', 'review', 'decision'], 'endDate' => '2026-12-10T10:00:00+00:00'],
		'c4' => ['statuses' => ['intake', 'review'], 'endDate' => null],
		'c5' => ['statuses' => ['intake'], 'endDate' => '2026-11-20T10:00:00+00:00'],
	];

	/**
	 * The shipped template, decoded from its register.d fragment.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		$path = __DIR__ . '/../../../../lib/Settings/register.d/99-process-mining-report-template.json';
		$fragment = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['objects'][0];
	}//end template()

	/**
	 * One section of the template by key.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(string $key): array {
		foreach (self::template()['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		self::fail('The template has no section ' . $key);
	}//end section()

	/**
	 * The engine's transitions: one per change of the status, as [from, to].
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function engineTransitions(): array {
		$out = [];
		foreach (self::CASES as $case) {
			$statuses = $case['statuses'];
			for ($i = 1; $i < count($statuses); $i++) {
				$out[] = [$statuses[$i - 1], $statuses[$i]];
			}
		}

		return $out;
	}//end engineTransitions()

	/**
	 * The engine's grouped count for a status history section.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, int>
	 */
	private static function engineGroupedCount(array $section): array {
		self::assertSame('status', $section['statusHistory']);
		self::assertSame('count', $section['metric']);
		$rows = [];
		foreach (self::engineTransitions() as [$from, $to]) {
			$key = match ($section['groupBy']) {
				'status', 'from' => $from,
				'to' => $to,
				'transition' => $from . ' → ' . $to,
			};
			$rows[$key] = ($rows[$key] ?? 0) + 1;
		}

		ksort($rows);

		return $rows;
	}//end engineGroupedCount()

	/**
	 * The old code's records per case, in the shape TransitionMatrixBuilder reads.
	 *
	 * @return array<string, array<int, array<string, string>>>
	 */
	private static function oldRecords(): array {
		$out = [];
		foreach (self::CASES as $id => $case) {
			$out[$id] = array_map(static fn (string $status): array => ['statusType' => $status], $case['statuses']);
		}

		return $out;
	}//end oldRecords()

	/**
	 * The transition counts of the template equal the old transition matrix.
	 *
	 * @return void
	 */
	public function testTransitionsEqualTheOldMatrix(): void {
		$old = (new TransitionMatrixBuilder())->computeTransitionMatrix(recordsByCase: self::oldRecords(), statusTypeIndex: []);
		$oldRows = [];
		foreach ($old['matrix'] as $row) {
			$oldRows[$row['from'] . ' → ' . $row['to']] = $row['count'];
		}

		ksort($oldRows);

		$engine = self::engineGroupedCount(section: self::section(key: 'transitions'));
		$this->assertSame($oldRows, $engine);
		$this->assertSame($old['totalCount'], array_sum($engine));
		$this->assertSame(['intake → review' => 5, 'review → decision' => 3, 'review → intake' => 1], $engine);
	}//end testTransitionsEqualTheOldMatrix()

	/**
	 * The visits per status count each finished visit: the status the old matrix
	 * leaves. The current status of an open case is the named difference.
	 *
	 * @return void
	 */
	public function testVisitsPerStatusCountTheVisitsThatEnded(): void {
		$old = (new TransitionMatrixBuilder())->computeTransitionMatrix(recordsByCase: self::oldRecords(), statusTypeIndex: []);
		$left = [];
		foreach ($old['matrix'] as $row) {
			$left[$row['from']] = ($left[$row['from']] ?? 0) + $row['count'];
		}

		ksort($left);

		$this->assertSame($left, self::engineGroupedCount(section: self::section(key: 'visitsPerStatus')));
		$this->assertSame(['intake' => 5, 'review' => 4], $left);
	}//end testVisitsPerStatusCountTheVisitsThatEnded()

	/**
	 * The cases closed per week equal the old weekly throughput trend.
	 *
	 * @return void
	 */
	public function testClosedPerWeekEqualsTheOldTrend(): void {
		$section = self::section(key: 'closedPerWeek');
		$this->assertSame(['series', 'endDate', 'week', 'count'], [$section['type'], $section['dateField'], $section['interval'], $section['metric']]);

		$from = new DateTimeImmutable('2026-12-01T00:00:00+00:00');
		$to = new DateTimeImmutable('2026-12-13T23:59:59+00:00');
		$cases = array_map(static fn (array $case): array => ['endDate' => $case['endDate']], array_values(self::CASES));

		$old = [];
		foreach ((new ThroughputTrendCalculator(dates: $this->caseDates()))->computeThroughputTrend(cases: $cases, from: $from, to: $to) as $row) {
			$old[$row['week']] = $row['count'];
		}

		// The engine counts objects whose endDate falls in the period, per ISO week.
		$engine = ['2026-W49' => 0, '2026-W50' => 0];
		foreach ($cases as $case) {
			if ($case['endDate'] === null) {
				continue;
			}

			$end = new DateTimeImmutable($case['endDate']);
			if ($end >= $from && $end <= $to) {
				$engine[$end->format('o-\WW')]++;
			}
		}

		$this->assertSame($old, $engine);
		$this->assertSame(['2026-W49' => 1, '2026-W50' => 2], $engine);
	}//end testClosedPerWeekEqualsTheOldTrend()

	/**
	 * The template reads the case's status history for one case type.
	 *
	 * @return void
	 */
	public function testTheTemplateReadsTheCaseStatusForOneCaseType(): void {
		$template = self::template();
		$this->assertSame(['register' => 'dossiq', 'schema' => 'case', 'filters' => ['caseType' => ['$param' => 'caseType']]], $template['dataSource']);
		$this->assertSame([['name' => 'caseType', 'type' => 'string', 'required' => true]], $template['parameters']);
		$this->assertSame('process-mining', $template['@self']['slug']);
		$this->assertSame('report-templates', $template['@self']['register']);
	}//end testTheTemplateReadsTheCaseStatusForOneCaseType()
	/**
	 * The hours per status and the throughput sections keep their settings.
	 *
	 * @return void
	 */
	public function testTheHourAndThroughputSectionsKeepTheirSettings(): void {
		$hours = self::section(key: 'hoursPerStatus');
		$this->assertSame(['grouped', 'status', 'status', 'avg', 'hours'], [$hours['type'], $hours['statusHistory'], $hours['groupBy'], $hours['metric'], $hours['durationUnit']]);

		$expected = [
			'meanThroughputHours'   => "DATEDIFF(endDate, startDate, 'hours')",
			'medianThroughputHours' => "MEDIAN(DATEDIFF(endDate, startDate, 'hours'))",
			'p90ThroughputHours'    => "P90(DATEDIFF(endDate, startDate, 'hours'))",
		];
		foreach ($expected as $key => $expression) {
			$section = self::section(key: $key);
			$this->assertSame(['metric', 'endDate', $expression, 1, 'h'], [$section['type'], $section['dateField'], $section['expression'], $section['decimals'], $section['unit']], $key);
		}
	}//end testTheHourAndThroughputSectionsKeepTheirSettings()
}//end class
