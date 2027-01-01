<?php

/**
 * Tests for RenameDutchConfigKeyReferences.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\RenameDutchConfigKeyReferences;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An install that applied the bezwaar-beroep package before the rename is pointed at the new keys.
 */
#[CoversClass(RenameDutchConfigKeyReferences::class)]
final class RenameDutchConfigKeyReferencesTest extends TestCase {

	/**
	 * The stored app config, as key => value.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The step over an in-memory app config.
	 *
	 * @return RenameDutchConfigKeyReferences
	 */
	private function step(): RenameDutchConfigKeyReferences {
		$config = $this->createStub(IAppConfig::class);
		$config->method('hasKey')->willReturnCallback(fn (string $app, string $key): bool => ($app === 'dossiq' && array_key_exists($key, $this->stored)));
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default));
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$config->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->stored[$key]);
			}
		);

		return new RenameDutchConfigKeyReferences(appConfig: $config, logger: $this->createStub(LoggerInterface::class));
	}//end step()

	/**
	 * Settings as the bezwaar-beroep package stored them before the rename, plus the old keys.
	 *
	 * @return void
	 */
	private function seedPreRenameInstall(): void {
		$this->stored = [
			'link_marker_rules'       => json_encode([['source' => 'beroep_schema', 'field' => 'sourceObjection', 'target' => 'bezwaar_schema', 'marker' => 'dwingendStatus']]),
			'link_cascades'           => json_encode(['reopen_objection' => ['target' => 'beroep_schema', 'steps' => [['set' => ['cascadeAction' => 'reopen_objection']]]]]),
			'beroep_schema'           => '12',
			'handhavingsactie_schema' => '14',
			'appeal_schema'           => '12',
			'bezwaar_schema'          => '11',
		];
	}//end seedPreRenameInstall()

	/**
	 * The stored names point at the new keys and nothing else changes.
	 *
	 * @return void
	 */
	public function testStoredPackageSettingsFollowTheNewKeys(): void {
		$this->seedPreRenameInstall();

		$this->step()->run($this->createStub(IOutput::class));

		$this->assertSame(
			[['source' => 'appeal_schema', 'field' => 'sourceObjection', 'target' => 'bezwaar_schema', 'marker' => 'dwingendStatus']],
			json_decode($this->stored['link_marker_rules'], true)
		);
		$this->assertSame(
			['reopen_objection' => ['target' => 'appeal_schema', 'steps' => [['set' => ['cascadeAction' => 'reopen_objection']]]]],
			json_decode($this->stored['link_cascades'], true)
		);
		$this->assertSame('12', $this->stored['appeal_schema']);
		$this->assertSame('11', $this->stored['bezwaar_schema']);
	}//end testStoredPackageSettingsFollowTheNewKeys()

	/**
	 * The old keys are dropped after the rewrite, and a second run changes nothing.
	 *
	 * @return void
	 */
	public function testOldKeysAreDroppedAndASecondRunChangesNothing(): void {
		$this->seedPreRenameInstall();

		$this->step()->run($this->createStub(IOutput::class));
		$this->assertArrayNotHasKey('beroep_schema', $this->stored);
		$this->assertArrayNotHasKey('handhavingsactie_schema', $this->stored);

		$afterFirst = $this->stored;
		$output     = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->step()->run($output);
		$this->assertSame($afterFirst, $this->stored);
	}//end testOldKeysAreDroppedAndASecondRunChangesNothing()

	/**
	 * A setting that is not JSON keeps the old keys, so the next run can still rewrite.
	 *
	 * @return void
	 */
	public function testAnUnreadableSettingKeepsTheOldKeys(): void {
		$this->stored = ['link_marker_rules' => 'not json', 'beroep_schema' => '12'];

		$this->step()->run($this->createStub(IOutput::class));

		$this->assertSame(['link_marker_rules' => 'not json', 'beroep_schema' => '12'], $this->stored);
	}//end testAnUnreadableSettingKeepsTheOldKeys()

	/**
	 * An empty stored setting has nothing to rewrite, so the old keys still go.
	 *
	 * @return void
	 */
	public function testAnEmptySettingDoesNotHoldBackTheOldKeys(): void {
		$this->stored = ['link_marker_rules' => '', 'beroep_schema' => '12'];

		$this->step()->run($this->createStub(IOutput::class));

		$this->assertSame(['link_marker_rules' => '', 'appeal_schema' => '12'], $this->stored);
	}//end testAnEmptySettingDoesNotHoldBackTheOldKeys()

	/**
	 * Every old key in the map is renamed, and a value that only contains one is left alone.
	 *
	 * @return void
	 */
	public function testEveryOldKeyIsRenamedAndALongerValueIsNot(): void {
		$names        = array_keys(RenameDutchConfigKeyReferences::RENAMED_KEYS);
		$this->stored = ['link_cascades' => json_encode(['targets' => $names, 'other' => 'beroep_schema_extra'])];

		$this->step()->run($this->createStub(IOutput::class));

		$this->assertSame(
			['targets' => array_values(RenameDutchConfigKeyReferences::RENAMED_KEYS), 'other' => 'beroep_schema_extra'],
			json_decode($this->stored['link_cascades'], true)
		);
	}//end testEveryOldKeyIsRenamedAndALongerValueIsNot()

	/**
	 * An install that only has the old key keeps its schema id under the new key.
	 *
	 * @return void
	 */
	public function testAnOldKeyWithoutItsNewKeyIsCarriedBeforeItGoes(): void {
		$this->stored = ['beroep_schema' => '12', 'inspectie_rapport_schema' => '30', 'inspection_report_schema' => '31'];

		$this->step()->run($this->createStub(IOutput::class));

		$this->assertSame(['inspection_report_schema' => '31', 'appeal_schema' => '12'], $this->stored);
	}//end testAnOldKeyWithoutItsNewKeyIsCarriedBeforeItGoes()
}//end class
