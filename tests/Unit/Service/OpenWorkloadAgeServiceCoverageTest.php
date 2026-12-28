<?php

/**
 * OpenWorkloadAgeService edge-row tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-reporting/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\OpenWorkloadAgeService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers the rows OpenWorkloadAgeTest does not seed.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\OpenWorkloadAgeService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class OpenWorkloadAgeServiceCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the service over a store answering the given rows, or no store.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The rows, or null for no OpenRegister.
	 *
	 * @return OpenWorkloadAgeService
	 */
	private function service(?array $rows): OpenWorkloadAgeService {
		$store = null;
		if ($rows !== null) {
			$store = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
			$store->method('searchObjectsBySlug')->willReturn($rows);
		}

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? ''
		);

		return new OpenWorkloadAgeService(settingsService: $settings, logger: $this->logger);
	}//end service()

	/**
	 * Without OpenRegister the report is empty, not an error.
	 *
	 * @return void
	 */
	public function testWithoutAStoreTheReportIsEmpty(): void {
		$report = $this->service(rows: null)->report(now: new DateTimeImmutable('2026-09-15 13:00'));

		self::assertSame(expected: ['generatedAt' => '2026-09-15', 'openCases' => 0, 'truncated' => false, 'perStatus' => []], actual: $report);
	}//end testWithoutAStoreTheReportIsEmpty()

	/**
	 * A statusless case is grouped as unknown, a future start counts as age zero.
	 *
	 * @return void
	 */
	public function testStatuslessAndFutureCases(): void {
		$report = $this->service(
			rows: [
				['status' => '  ', 'startDate' => '2026-09-20'],
				['status' => ['name' => ''], 'registrationDate' => '2026-09-25'],
			]
		)->report(now: new DateTimeImmutable('2026-09-15'));

		self::assertSame(expected: 2, actual: $report['openCases']);
		self::assertSame(
			expected: [['status' => 'unknown', 'cases' => 2, 'averageDays' => 0, 'medianDays' => 0, 'oldestDays' => 0]],
			actual: $report['perStatus']
		);
	}//end testStatuslessAndFutureCases()

	/**
	 * An unreadable start date leaves the case out and says so.
	 *
	 * @return void
	 */
	public function testAnUnreadableStartDateIsLeftOutAndLogged(): void {
		$this->logger->expects(self::once())->method('warning')->with(
			'Dossiq workload age: a case carries a start date nothing can read, so it is left out',
			['value' => 'not a date']
		);

		$report = $this->service(rows: [['status' => 'Open', 'startDate' => 'not a date']])
			->report(now: new DateTimeImmutable('2026-09-15'));

		self::assertSame(expected: 1, actual: $report['openCases']);
		self::assertSame(expected: [], actual: $report['perStatus']);
	}//end testAnUnreadableStartDateIsLeftOutAndLogged()
}//end class
