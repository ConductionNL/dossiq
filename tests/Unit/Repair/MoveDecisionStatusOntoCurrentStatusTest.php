<?php

/**
 * Stored grant decisions get their decision-document lifecycle status, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\MoveDecisionStatusOntoCurrentStatus;
use OCA\Dossiq\Service\Grant\DecisionStatusMoves;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\Dossiq\Repair\MoveDecisionStatusOntoCurrentStatus
 */
class MoveDecisionStatusOntoCurrentStatusTest extends TestCase {

	/**
	 * The register the step reads and writes.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * The app config the step marks.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Set up an empty register and app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->config = [];
	}//end setUp()

	/**
	 * The grant decision statuses on a bare core.
	 *
	 * @return DecisionStatusMoves The reader.
	 */
	private static function statuses(): DecisionStatusMoves {
		return new DecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make());
	}//end statuses()

	/**
	 * A step with nothing configured, for its pure answers.
	 *
	 * @return MoveDecisionStatusOntoCurrentStatus The step.
	 */
	private function step(): MoveDecisionStatusOntoCurrentStatus {
		return new MoveDecisionStatusOntoCurrentStatus(
			settingsService: $this->createMock(SettingsService::class),
			appConfig: $this->createMock(IAppConfig::class),
			logger: new NullLogger(),
			statuses: self::statuses(),
		);
	}//end step()

	/**
	 * Run the step once.
	 *
	 * @param bool $configured Whether the grant decision schema is configured.
	 *
	 * @return void
	 */
	private function runStep(bool $configured = true): void {
		$keys = ['register' => 'dossiq'];
		if ($configured === true) {
			$keys['subsidie_beschikking_schema'] = 'beschikking';
		}

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($keys[$key] ?? $default)
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		(new MoveDecisionStatusOntoCurrentStatus(settingsService: $settings, appConfig: $appConfig, logger: new NullLogger(), statuses: self::statuses()))
			->run($this->createMock(IOutput::class));
	}//end runStep()

	/**
	 * Each stored grant gets the status it is in; one that has it already keeps it; the run is marked.
	 *
	 * @return void
	 */
	public function testEachGrantGetsItsLifecycleStatus(): void {
		$this->store->seed(schema: 'beschikking', uuid: 'b-draft', row: ['status' => 'draft']);
		$this->store->seed(schema: 'beschikking', uuid: 'b-signed', row: ['status' => 'draft', 'signedBy' => 'wethouder']);
		$this->store->seed(schema: 'beschikking', uuid: 'b-granted', row: ['status' => 'granted', 'signedBy' => 'wethouder']);
		$this->store->seed(schema: 'beschikking', uuid: 'b-withdrawn', row: ['status' => 'withdrawn']);
		$this->store->seed(schema: 'beschikking', uuid: 'b-moved', row: ['status' => 'draft', 'currentStatus' => 'approved']);

		$this->runStep();

		$this->assertSame(
			expected: ['draft', 'signed', 'granted', 'withdrawn', 'approved'],
			actual: array_map(
				fn (string $uuid): string => (string)($this->store->row(schema: 'beschikking', uuid: $uuid)['currentStatus'] ?? ''),
				['b-draft', 'b-signed', 'b-granted', 'b-withdrawn', 'b-moved']
			)
		);
		$this->assertSame(expected: 'granted', actual: $this->store->row(schema: 'beschikking', uuid: 'b-granted')['status']);
		$this->assertSame(expected: MoveDecisionStatusOntoCurrentStatus::VERSION, actual: $this->config[MoveDecisionStatusOntoCurrentStatus::CONFIG_KEY]);
	}//end testEachGrantGetsItsLifecycleStatus()

	/**
	 * Without the schema nothing is read and the run is not marked, so it runs again.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSchemaIsSkippedAndNotMarked(): void {
		$this->store->seed(schema: 'beschikking', uuid: 'b-draft', row: ['status' => 'draft']);

		$this->runStep(configured: false);

		$this->assertArrayNotHasKey(key: 'currentStatus', array: $this->store->row(schema: 'beschikking', uuid: 'b-draft'));
		$this->assertSame(expected: [], actual: $this->config);
	}//end testAnUnconfiguredSchemaIsSkippedAndNotMarked()

	/**
	 * A grant that carries its status needs no change.
	 *
	 * @return void
	 */
	public function testAGrantWithItsStatusNeedsNoChange(): void {
		$this->assertSame(expected: [], actual: $this->step()->changesFor(decision: ['currentStatus' => 'signed']));
		$this->assertSame(expected: ['currentStatus' => 'signed'], actual: $this->step()->changesFor(decision: ['signedBy' => 'x']));
	}//end testAGrantWithItsStatusNeedsNoChange()
}//end class
