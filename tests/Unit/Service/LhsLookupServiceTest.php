<?php

/**
 * LhsLookupService Unit Tests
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
 * @spec openspec/changes/vth-module/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Dmn\StoredDecisionTables;
use OCA\Dossiq\Service\LhsLookupService;
use OCA\Dossiq\Tests\Support\InMemoryDecisionTableStore;
use Psr\Container\ContainerInterface;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for LhsLookupService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\LhsLookupService::class)]
#[UsesClass(\OCA\Dossiq\Service\Dmn\StoredDecisionTables::class)]
class LhsLookupServiceTest extends TestCase {

	/**
	 * @var SettingsService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @var LhsLookupService
	 */
	private LhsLookupService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// No OpenRegister available — all lookups hit fallback.
		$this->settingsService->method('getObjectService')->willReturn(null);

		$this->service = new LhsLookupService(
			settingsService: $this->settingsService,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Test that lookup returns a cell for every valid gedrag/gevolg combination.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-8
	 */
	public function testLookupReturnsCellForAllValidCombinations(): void {
		$gedragValues = ['A', 'B', 'C', 'D'];
		$gevolgValues = ['1', '2', '3', '4'];

		foreach ($gedragValues as $behaviour) {
			foreach ($gevolgValues as $gevolg) {
				$cell = $this->service->lookup(behaviour: $behaviour, gevolg: $gevolg);

				$this->assertIsArray($cell);
				$this->assertArrayHasKey(key: 'interventionStep', array: $cell);
				$this->assertNotEmpty(actual: $cell['interventionStep']);
			}
		}
	}//end testLookupReturnsCellForAllValidCombinations()

	/**
	 * Test that lookup for B+2 returns expected intervention.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-8
	 */
	public function testLookupB2ReturnsBestuurlijkeWaarschuwing(): void {
		$cell = $this->service->lookup(behaviour: 'B', gevolg: '2');

		$this->assertSame(expected: 'Bestuurlijke waarschuwing', actual: $cell['interventionStep']);
	}//end testLookupB2ReturnsBestuurlijkeWaarschuwing()

	/**
	 * Test that lookup throws for invalid gedrag.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-8
	 */
	public function testLookupThrowsForInvalidGedrag(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid gedrag value');

		$this->service->lookup(behaviour: 'X', gevolg: '1');
	}//end testLookupThrowsForInvalidGedrag()

	/**
	 * Test that lookup throws for invalid gevolg.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-8
	 */
	public function testLookupThrowsForInvalidGevolg(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid gevolg value');

		$this->service->lookup(behaviour: 'A', gevolg: '5');
	}//end testLookupThrowsForInvalidGevolg()

	/**
	 * Test that lookup is case-insensitive for gedrag.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-8
	 */
	public function testLookupNormalizeGedragToUppercase(): void {
		$cell = $this->service->lookup(behaviour: 'a', gevolg: '1');

		$this->assertSame(expected: 'A', actual: $cell['behaviourRow']);
	}//end testLookupNormalizeGedragToUppercase()

	/**
	 * Test that the fallback returns all 16 cells consistently.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-8
	 */
	public function testFallbackCoversAll16Cells(): void {
		$count = 0;
		foreach (['A', 'B', 'C', 'D'] as $g) {
			foreach (['1', '2', '3', '4'] as $v) {
				$cell = $this->service->lookup(behaviour: $g, gevolg: $v);
				$this->assertNotEmpty(actual: $cell['interventionStep'], message: "Empty interventieStep for {$g}:{$v}");
				$count++;
			}
		}

		$this->assertSame(expected: 16, actual: $count);
	}//end testFallbackCoversAll16Cells()
	/**
	 * The stored decision table answers first; a combination it does not
	 * cover falls through to the embedded table.
	 *
	 * @return void
	 * @spec openspec/specs/decision-tables/spec.md
	 */
	public function testTheStoredDecisionTableAnswersFirst(): void {
		$store = new InMemoryDecisionTableStore(
			[LhsLookupService::DECISION_TABLE => [
				'key' => LhsLookupService::DECISION_TABLE, 'name' => 'LHS', 'hitPolicy' => 'UNIQUE',
				'inputs' => [['name' => 'behaviour', 'type' => 'string'], ['name' => 'consequence', 'type' => 'string']],
				'outputs' => [['name' => 'interventionStep', 'type' => 'string']],
				'rules' => [['id' => 'A:1', 'inputEntries' => ['A', '1'], 'outputEntries' => ['Gesprek met de overtreder']]],
			],
			]
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$service = new LhsLookupService(
			settingsService: $this->settingsService,
			logger: $this->logger,
			tables: new StoredDecisionTables($this->settingsService, $container),
		);

		$cell = $service->lookup('a', '1');
		$this->assertSame('Gesprek met de overtreder', $cell['interventionStep']);
		$this->assertSame('decision-table', $cell['source']);
		$this->assertSame([LhsLookupService::DECISION_TABLE], $store->asked);

		$this->assertSame('fallback', $service->lookup('B', '2')['source']);
	}//end testTheStoredDecisionTableAnswersFirst()
}//end class
