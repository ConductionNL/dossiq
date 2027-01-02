<?php
/**
 * Parity test for the consultation report template on OpenRegister's report engine.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/consultation-template/specs/consultation-management/spec.md#requirement-the-consultation-report-is-a-report-template
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use DateTimeImmutable;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped consultation template's sections, applies them to a fixture the way
 * the engine documents them (a condition per row, the render period on the section's
 * date field, a count per group), and compares each figure with what ConsultationTerms
 * computes for the same fixture.
 */
#[CoversNothing]
class ConsultationTemplateParityTest extends TestCase {

	private const TODAY = '2026-12-10';

	/**
	 * Advice requests: body, status, deadline, created and closed day.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const REQUESTS = [
		'r1' => ['adviceAuthority' => 'A', 'status' => 'open', 'latestResponseDate' => '2026-12-05', 'createdAt' => '2026-11-20', 'closedAt' => ''],
		'r2' => ['adviceAuthority' => 'A', 'status' => 'advice_given', 'latestResponseDate' => '2026-12-01', 'createdAt' => '2026-11-15', 'closedAt' => '2026-12-03'],
		'r3' => ['adviceAuthority' => 'A', 'status' => 'closed', 'latestResponseDate' => '2026-12-01', 'createdAt' => '2026-11-12', 'closedAt' => '2026-11-30'],
		'r4' => ['adviceAuthority' => 'A', 'status' => 'open', 'latestResponseDate' => '2026-12-20', 'createdAt' => '2026-11-28', 'closedAt' => ''],
		'r5' => ['adviceAuthority' => 'B', 'status' => 'open', 'latestResponseDate' => '2026-12-12', 'createdAt' => '2026-11-25', 'closedAt' => ''],
		'r6' => ['adviceAuthority' => 'B', 'status' => 'received', 'latestResponseDate' => '2026-12-14', 'createdAt' => '2026-12-01', 'closedAt' => ''],
		'r7' => ['adviceAuthority' => 'C', 'status' => 'open', 'latestResponseDate' => '2026-10-20', 'createdAt' => '2026-10-01', 'closedAt' => ''],
	];

	/**
	 * The shipped template's section by key.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(string $key): array {
		$path = __DIR__ . '/../../../../lib/Settings/register.d/99-consultation-report-template.json';
		$fragment = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		foreach ($fragment['components']['objects'][0]['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		self::fail('The template has no section ' . $key);
	}//end section()

	/**
	 * The terms over the fixture's day and the default settings.
	 *
	 * @return ConsultationTerms
	 */
	private function terms(): ConsultationTerms {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => $default
		);

		return new ConsultationTerms(settingsService: $settings, today: new DateTimeImmutable(self::TODAY));
	}//end terms()

	/**
	 * Whether a request waits for advice, as the template's status condition reads it.
	 *
	 * @param array<string, string> $request The request.
	 *
	 * @return bool
	 */
	private static function waits(array $request): bool {
		return in_array($request['status'], ['open', 'received', 'in_handling'], true);
	}//end waits()

	/**
	 * The template's late condition, evaluated on one request the way the engine compares days.
	 *
	 * @param array<string, string> $request The request.
	 *
	 * @return bool
	 */
	private static function late(array $request): bool {
		if ($request['latestResponseDate'] === '') {
			return false;
		}

		if (self::waits($request) === true) {
			return $request['latestResponseDate'] < self::TODAY;
		}

		return in_array($request['status'], ['advice_given', 'closed'], true) && $request['closedAt'] > $request['latestResponseDate'];
	}//end late()

	/**
	 * The requests created on or after a day, up to today: the period of the render.
	 *
	 * @param string $since The first day.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function createdSince(string $since): array {
		return array_filter(
			self::REQUESTS,
			static fn (array $request): bool => $request['createdAt'] >= $since && $request['createdAt'] <= self::TODAY
		);
	}//end createdSince()

	/**
	 * The template's conditions are the ones this test evaluates.
	 *
	 * @return void
	 */
	public function testTheTemplateStatesTheConditionsTheTestEvaluates(): void {
		$waiting = "status = 'open' OR status = 'received' OR status = 'in_handling'";
		$this->assertSame($waiting, self::section(key: 'dueSoon')['condition']);
		$this->assertSame('latestResponseDate', self::section(key: 'dueSoon')['dateField']);
		$this->assertSame(
			"latestResponseDate IS NOT NULL AND (((" . $waiting . ") AND latestResponseDate < TODAY) OR ((status = 'advice_given' OR status = 'closed') AND closedAt > latestResponseDate))",
			self::section(key: 'lateRequestsPerBody')['condition']
		);
		$this->assertSame('adviceAuthority', self::section(key: 'requestsPerBody')['groupBy']);
		$this->assertSame('count', self::section(key: 'requestsPerBody')['metric']);
	}//end testTheTemplateStatesTheConditionsTheTestEvaluates()

	/**
	 * A render for today until the warning offset lists the requests the old list holds.
	 *
	 * @return void
	 */
	public function testTheDueSoonRowsEqualTheOldList(): void {
		$terms = $this->terms();
		$until = (new DateTimeImmutable(self::TODAY))->modify('+' . $terms->warningOffsetDays() . ' days')->format('Y-m-d');

		$engine = [];
		foreach (self::REQUESTS as $id => $request) {
			$deadline = $request['latestResponseDate'];
			if (self::waits($request) === true && $deadline >= self::TODAY && $deadline <= $until) {
				$engine[] = $id;
			}
		}

		$old = array_map(
			static fn (array $request): string => (string) array_search($request, self::REQUESTS, true),
			$terms->dueSoon(consultations: array_values(self::REQUESTS))
		);

		$this->assertSame($old, $engine);
		$this->assertSame(['r5', 'r6'], $engine);
	}//end testTheDueSoonRowsEqualTheOldList()

	/**
	 * A render for the 30 days before today counts per body what the old report counts.
	 *
	 * @return void
	 */
	public function testTheCountsPerBodyEqualTheOldReport(): void {
		$since = (new DateTimeImmutable(self::TODAY))->modify('-' . ConsultationTerms::BOTTLENECK_WINDOW_DAYS . ' days')->format('Y-m-d');
		$inPeriod = self::createdSince(since: $since);

		$total = [];
		$lateCount = [];
		foreach ($inPeriod as $request) {
			$body = $request['adviceAuthority'];
			$total[$body] = ($total[$body] ?? 0) + 1;
			$lateCount[$body] = ($lateCount[$body] ?? 0) + (self::late(request: $request) === true ? 1 : 0);
		}

		$old = $this->terms()->bottlenecks(consultations: array_values(self::REQUESTS));
		$oldTotal = [];
		$oldLate = [];
		foreach ($old['bodies'] as $row) {
			$oldTotal[$row['adviceAuthority']] = $row['total'];
			$oldLate[$row['adviceAuthority']] = $row['late'];
		}

		$this->assertSame($oldTotal, $total);
		$this->assertSame($oldLate, $lateCount);
		$this->assertSame(['A' => 4, 'B' => 2], $total);
		$this->assertSame(['A' => 2, 'B' => 0], $lateCount);
	}//end testTheCountsPerBodyEqualTheOldReport()
}//end class
