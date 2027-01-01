<?php

/**
 * Unit tests for the ExportRetiredDecisionTables repair step.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decision-tables/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\ExportRetiredDecisionTables;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Unit\Service\Dmn\StoredDecisionTablesTest;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The rows left in the retired decisionTable schema are written to app data.
 */
class ExportRetiredDecisionTablesTest extends TestCase {

	/**
	 * A row in the retired schema.
	 *
	 * @param string $key     The table key.
	 * @param bool   $enabled Whether the table is switched on.
	 *
	 * @return array<string, mixed>
	 */
	private static function old(string $key, bool $enabled = true): array {
		return [
			'@register' => 'dossiq/decisionTable',
			'id' => 'old-' . $key,
			'key' => $key,
			'name' => 'Table ' . $key,
			'hitPolicy' => 'UNIQUE',
			'enabled' => $enabled,
		];
	}//end old()

	/**
	 * The step over a fake object service and app data folder.
	 *
	 * @param object               $objects The fake object service.
	 * @param IAppDataFactory      $appData The app data factory.
	 * @param array<string,string> $config  The app config.
	 *
	 * @return ExportRetiredDecisionTables
	 */
	private function step(object $objects, IAppDataFactory $appData, array $config=['register' => 'dossiq', 'decision_table_schema' => 'decisionTable']): ExportRetiredDecisionTables {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($config[$key] ?? '')
		);

		return new ExportRetiredDecisionTables($settings, $appData, $this->createMock(LoggerInterface::class));
	}//end step()

	/**
	 * An app data factory whose `retired` folder does not exist yet; the file written is captured.
	 *
	 * @param array<string, string> $written Receives the file name and its content.
	 *
	 * @return IAppDataFactory
	 */
	private function appData(array &$written): IAppDataFactory {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('fileExists')->willReturn(false);
		$folder->method('newFile')->willReturnCallback(
			function (string $name, $content) use (&$written): ISimpleFile {
				$written[$name] = (string)$content;
				return $this->createMock(ISimpleFile::class);
			}
		);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willThrowException(new NotFoundException());
		$appData->expects($this->once())->method('newFolder')->with(ExportRetiredDecisionTables::FOLDER)->willReturn($folder);
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->with('dossiq')->willReturn($appData);

		return $factory;
	}//end appData()

	/**
	 * Switched-off and refused tables are all written, whole, under the system identity.
	 *
	 * @return void
	 */
	public function testRemainingRowsAreWrittenToAppData(): void {
		$objects = StoredDecisionTablesTest::objectService(
			[
				self::old(key: 'off', enabled: false),
				self::old(key: 'refused'),
				['@register' => 'decision-tables/decision-table', 'id' => 'or-1', 'key' => 'dossiq.moved'],
			]
		);
		$written = [];
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('2 decision table(s)'));

		$this->step($objects, $this->appData($written))->run($output);

		self::assertArrayHasKey(ExportRetiredDecisionTables::FILE, $written);
		$exported = json_decode($written[ExportRetiredDecisionTables::FILE], true, 512, JSON_THROW_ON_ERROR);
		self::assertSame(['off', 'refused'], array_column($exported, 'key'));
		self::assertFalse($exported[0]['enabled'], 'a switched-off table keeps its state in the export');
		self::assertSame([], $objects->saved, 'the export writes nothing to OpenRegister');
	}//end testRemainingRowsAreWrittenToAppData()

	/**
	 * Nothing left: no file, one info line.
	 *
	 * @return void
	 */
	public function testNothingLeftWritesNoFile(): void {
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->expects($this->never())->method('get');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('no decision tables left'));

		$this->step(StoredDecisionTablesTest::objectService([]), $factory)->run($output);
	}//end testNothingLeftWritesNoFile()

	/**
	 * An instance that never configured the old schema has nothing to export.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaExportsNothing(): void {
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->expects($this->never())->method('get');

		$this->step(StoredDecisionTablesTest::objectService([self::old(key: 'x')]), $factory, ['register' => 'dossiq'])->run($this->createMock(IOutput::class));
	}//end testUnconfiguredSchemaExportsNothing()

	/**
	 * A failed write warns and does not throw, so the upgrade goes on.
	 *
	 * @return void
	 */
	public function testAFailedWriteWarns(): void {
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->willThrowException(new RuntimeException('disk full'));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('could not be exported'));

		$this->step(StoredDecisionTablesTest::objectService([self::old(key: 'x')]), $factory)->run($output);
	}//end testAFailedWriteWarns()
}//end class
