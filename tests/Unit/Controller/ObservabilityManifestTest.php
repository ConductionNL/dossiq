<?php

/**
 * The observability block of the manifest declares the metrics and health checks the engine serves.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/specs/prometheus-metrics/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * The engine reads `observability` from src/manifest.json at request time, so
 * the metric names, labels, filters and health checks the scenarios describe
 * hold exactly as long as that block declares them.
 */
class ObservabilityManifestTest extends TestCase {

	/**
	 * The observability block of the shipped manifest.
	 *
	 * @var array<string, mixed>
	 */
	private array $observability;

	/**
	 * Load the observability block of the manifest.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$manifest = json_decode(
			json: (string) file_get_contents(filename: __DIR__.'/../../../src/manifest.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
		$this->observability = $manifest['observability'];
	}//end setUp()

	/**
	 * Find a declared metric by name.
	 *
	 * @param string $name The metric name without the engine's dossiq_ prefix.
	 *
	 * @return array<string, mixed>
	 */
	private function metric(string $name): array {
		foreach ($this->observability['metrics'] as $metric) {
			if ($metric['name'] === $name) {
				return $metric;
			}
		}

		$this->fail(message: 'Metric '.$name.' is not declared.');
	}//end metric()

	/**
	 * Find a declared health check by id.
	 *
	 * @param string $id The check id.
	 *
	 * @return array<string, mixed>
	 */
	private function check(string $id): array {
		foreach ($this->observability['health']['checks'] as $check) {
			if ($check['id'] === $id) {
				return $check;
			}
		}

		$this->fail(message: 'Health check '.$id.' is not declared.');
	}//end check()

	/**
	 * @return void
	 */
	public function testCasesAreCountedByStatusAndCaseType(): void {
		$metric = $this->metric(name: 'cases_total');

		$this->assertSame(expected: 'gauge', actual: $metric['type']);
		$this->assertSame(expected: 'Total cases by status and case_type', actual: $metric['help']);
		$this->assertSame(expected: 'objectCount', actual: $metric['source']['kind']);
		$this->assertSame(expected: 'dossiq', actual: $metric['source']['register']);
		$this->assertSame(expected: 'case', actual: $metric['source']['schema']);
		$this->assertSame(expected: ['status', 'caseType'], actual: $metric['source']['groupBy']);
	}//end testCasesAreCountedByStatusAndCaseType()

	/**
	 * @return void
	 */
	public function testCasesCreatedTodayCountsFromTheStartOfToday(): void {
		$metric = $this->metric(name: 'cases_created_today');

		$this->assertSame(expected: 'gauge', actual: $metric['type']);
		$this->assertSame(expected: 'Cases created today', actual: $metric['help']);
		$this->assertSame(expected: 'case', actual: $metric['source']['schema']);
		$this->assertSame(expected: ['startDate' => ['gte' => 'today']], actual: $metric['source']['filter']);
		$this->assertArrayNotHasKey(key: 'groupBy', array: $metric['source']);
	}//end testCasesCreatedTodayCountsFromTheStartOfToday()

	/**
	 * @return void
	 */
	public function testOverdueCasesAreTheOnesPastTheirDeadline(): void {
		$metric = $this->metric(name: 'cases_overdue_total');

		$this->assertSame(expected: 'gauge', actual: $metric['type']);
		$this->assertSame(expected: 'Cases past their deadline', actual: $metric['help']);
		$this->assertSame(expected: 'case', actual: $metric['source']['schema']);
		$this->assertSame(expected: ['uiterlijkeEinddatumAfdoening' => ['lt' => 'now']], actual: $metric['source']['filter']);
		$this->assertArrayNotHasKey(key: 'groupBy', array: $metric['source']);
	}//end testOverdueCasesAreTheOnesPastTheirDeadline()

	/**
	 * @return void
	 */
	public function testCaseCountsAreCachedSoAScrapeDoesNotRecountEveryTime(): void {
		$this->assertSame(expected: 30, actual: $this->metric(name: 'cases_total')['cacheTtl']);
		$this->assertSame(expected: 60, actual: $this->metric(name: 'cases_overdue_total')['cacheTtl']);
		$this->assertSame(expected: 30, actual: $this->metric(name: 'cases_created_today')['cacheTtl']);
	}//end testCaseCountsAreCachedSoAScrapeDoesNotRecountEveryTime()

	/**
	 * @return void
	 */
	public function testNoMetricCountsAnObjectSchemaThatDoesNotExist(): void {
		$names = array_column(array: $this->observability['metrics'], column_key: 'name');

		$this->assertNotContains(needle: 'tasks_total', haystack: $names);
		$this->assertNotContains(needle: 'tasks_overdue_total', haystack: $names);
		foreach ($this->observability['metrics'] as $metric) {
			$this->assertSame(expected: 'case', actual: $metric['source']['schema'], message: $metric['name']);
		}
	}//end testNoMetricCountsAnObjectSchemaThatDoesNotExist()

	/**
	 * @return void
	 */
	public function testAnUnwritableFilesystemOnlyDegradesTheHealth(): void {
		$check = $this->check(id: 'filesystem');

		$this->assertSame(expected: 'filesystem', actual: $check['type']);
		$this->assertSame(expected: 'degraded', actual: $check['severity']);
	}//end testAnUnwritableFilesystemOnlyDegradesTheHealth()

	/**
	 * @return void
	 */
	public function testAnUnreachableDatabaseIsACriticalFailure(): void {
		$check = $this->check(id: 'database');

		$this->assertSame(expected: 'database', actual: $check['type']);
		$this->assertSame(expected: 'critical', actual: $check['severity']);
	}//end testAnUnreachableDatabaseIsACriticalFailure()

	/**
	 * @return void
	 */
	public function testADisabledOpenRegisterIsACriticalFailure(): void {
		$check = $this->check(id: 'openregister');

		$this->assertSame(expected: 'appEnabled', actual: $check['type']);
		$this->assertSame(expected: 'openregister', actual: $check['app']);
		$this->assertSame(expected: 'critical', actual: $check['severity']);
	}//end testADisabledOpenRegisterIsACriticalFailure()

	/**
	 * @return void
	 */
	public function testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse(): void {
		$names = array_column(array: $this->observability['metrics'], column_key: 'name');

		$this->assertSame(expected: ['cases_total', 'cases_overdue_total', 'cases_created_today'], actual: $names);
		foreach ($names as $name) {
			$this->assertStringNotContainsString(needle: 'http', haystack: $name);
			$this->assertStringNotContainsString(needle: 'zgw', haystack: $name);
			$this->assertStringNotContainsString(needle: 'stuf', haystack: $name);
			$this->assertStringNotContainsString(needle: 'sla', haystack: $name);
		}

		$checks = array_column(array: $this->observability['health']['checks'], column_key: 'id');
		$this->assertSame(expected: ['database', 'openregister', 'filesystem'], actual: $checks);
	}//end testTheManifestDeclaresTheThreeCaseMetricsAndNothingElse()
}//end class
