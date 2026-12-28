<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Inspection\SupervisionPlanProgress;
use OCA\Dossiq\Service\Inspection\SupervisionPlanReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The locations of a plan's cases: one search per distinct case, a failing case skipped.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\SupervisionPlanReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionPlanProgress::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class SupervisionPlanReaderCoverageTest extends TestCase {

	/**
	 * A register double whose location search answers per case, and throws for `broken`.
	 *
	 * @return object The double.
	 */
	private function objectService(): object {
		return new class {
			/**
			 * The searches, as [schema, filters].
			 *
			 * @var list<array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Search a schema by slug.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 * @param mixed                ...$scope The scope flags.
			 *
			 * @return list<array<string, mixed>> The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters=[], mixed ...$scope): array {
				$this->calls[] = [$schema, $filters];
				if (($filters['case'] ?? '') === 'broken') {
					throw new RuntimeException('down');
				}

				return [['id' => 'loc-' . $filters['case'], 'case' => $filters['case']]];
			}
		};
	}//end objectService()

	/**
	 * The reader over a double.
	 *
	 * @param object|null          $objectService The register double.
	 * @param string               $schema        The location schema config value.
	 * @param LoggerInterface|null $logger        The logger.
	 *
	 * @return SupervisionPlanReader The reader.
	 */
	private function reader(?object $objectService, string $schema='location', ?LoggerInterface $logger=null): SupervisionPlanReader {
		$config = ['register' => 'dossiq', 'location_schema' => $schema];

		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new SupervisionPlanReader(
			settings: $settings,
			progress: new SupervisionPlanProgress(),
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end reader()

	/**
	 * Each distinct, non-empty case is searched once; a failing one is logged and left out.
	 *
	 * @return void
	 */
	public function testTheLocationsOfEachCaseAreRead(): void {
		$objects = $this->objectService();
		$logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'dossiq: the location of a case could not be read',
			$this->callback(static fn (array $context): bool => $context['case'] === 'broken' && $context['exception'] instanceof RuntimeException)
		);

		$locations = $this->reader(objectService: $objects, logger: $logger)->locationsOfCases(caseIds: ['c-1', '', 'broken', 'c-1', 'c-2']);

		$this->assertSame(
			expected: [
				'c-1' => [['id' => 'loc-c-1', 'case' => 'c-1']],
				'c-2' => [['id' => 'loc-c-2', 'case' => 'c-2']],
			],
			actual: $locations
		);
		$this->assertSame(
			expected: [['location', ['case' => 'c-1']], ['location', ['case' => 'broken']], ['location', ['case' => 'c-2']]],
			actual: $objects->calls
		);
	}//end testTheLocationsOfEachCaseAreRead()

	/**
	 * Without OpenRegister or without a location schema there are no locations.
	 *
	 * @return void
	 */
	public function testUnconfiguredLocationsAreEmpty(): void {
		$objects = $this->objectService();

		$this->assertSame(expected: [], actual: $this->reader(objectService: null)->locationsOfCases(caseIds: ['c-1']));
		$this->assertSame(expected: [], actual: $this->reader(objectService: $objects, schema: '')->locationsOfCases(caseIds: ['c-1']));
		$this->assertSame(expected: [], actual: $objects->calls);
	}//end testUnconfiguredLocationsAreEmpty()
}//end class
