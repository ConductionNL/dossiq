<?php

/**
 * RemoveDocumentRecordTwins unconfigured and failed-removal tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec openspec/specs/document-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\RemoveDocumentRecordTwins;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The step's name, an unconfigured register and a removal the store refuses.
 */
#[UsesClass(\OCA\Dossiq\Repair\Support\RepairSchema::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[CoversClass(\OCA\Dossiq\Repair\RemoveDocumentRecordTwins::class)]
class RemoveDocumentRecordTwinsCoverageTest extends TestCase {

	/**
	 * The record store.
	 *
	 * @var DocumentRecordStore&MockObject
	 */
	private DocumentRecordStore $store;

	/**
	 * The version gate.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the step over the given records and configuration.
	 *
	 * @param array<int, array<string, mixed>> $records The stored records.
	 * @param array<string, string>            $config  The app configuration.
	 *
	 * @return RemoveDocumentRecordTwins
	 */
	private function step(array $records, array $config): RemoveDocumentRecordTwins {
		$objects = new class($records) {
			/**
			 * @param array<int, array<string, mixed>> $records The records, one page.
			 */
			public function __construct(private array $records) {
			}

			/**
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				if ((int)($filters['_page'] ?? 1) > 1) {
					return [];
				}

				return $this->records;
			}
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$this->store = $this->createMock(originalClassName: DocumentRecordStore::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturn('');
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new RemoveDocumentRecordTwins(
			settingsService: $settings,
			store: $this->store,
			appConfig: $this->appConfig,
			logger: $this->logger,
		);
	}//end step()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		$this->assertSame(expected: 'Keep one Dossiq document record per file', actual: $this->step(records: [], config: [])->getName());
	}//end testName()

	/**
	 * Without a configured register nothing is removed and the step is not marked done.
	 *
	 * @return void
	 */
	public function testUnconfiguredRegisterLeavesRecords(): void {
		$step = $this->step(records: [], config: ['register' => 'dossiq']);
		$this->store->expects($this->never())->method('deleteRecord');
		$this->appConfig->expects($this->never())->method('setValueString');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())
			->method('info')
			->with('Dossiq documents: dossier schemas not configured; document records stay as they are.');

		$step->run(output: $output);
	}//end testUnconfiguredRegisterLeavesRecords()

	/**
	 * A removal the store refuses is logged and the record counted as kept.
	 *
	 * A non-scalar `@self.folder` reads as no folder, so the record is a removal candidate.
	 *
	 * @return void
	 */
	public function testRefusedRemovalIsLoggedAndKept(): void {
		$step = $this->step(
			records: [
				['@self' => ['id' => 'first', 'created' => '2026-10-25T14:55:30+00:00'], 'fileId' => 7],
				['@self' => ['id' => 'second', 'created' => '2026-10-25T14:55:31+00:00', 'folder' => ['x']], 'fileId' => 7],
			],
			config: ['register' => 'dossiq', 'dossier_informatieobject_schema' => 'informatieobject']
		);
		$this->store->expects($this->once())->method('deleteJoins')->with('second')->willThrowException(new RuntimeException('locked'));
		$this->store->expects($this->never())->method('deleteRecord');
		$this->logger->expects($this->once())
			->method('warning')
			->with('Dossiq documents: second record second of file 7 could not go: locked', $this->anything());
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: 'removed 0 second record(s) of a file, kept 1'));

		$step->run(output: $output);
	}//end testRefusedRemovalIsLoggedAndKept()
}//end class
