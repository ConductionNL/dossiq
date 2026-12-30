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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\Dossiq\Repair\MoveDecisionStatusOntoCurrentStatus::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\DecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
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
	 * @param bool                 $configured Whether the grant decision schema is configured.
	 * @param LoggerInterface|null $logger     The logger, or a null logger.
	 * @param IOutput|null         $output     The output, or a mock that accepts anything.
	 *
	 * @return void
	 */
	private function runStep(bool $configured = true, ?LoggerInterface $logger = null, ?IOutput $output = null): void {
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

		(new MoveDecisionStatusOntoCurrentStatus(settingsService: $settings, appConfig: $appConfig, logger: ($logger ?? new NullLogger()), statuses: self::statuses()))
			->run($output ?? $this->createMock(IOutput::class));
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

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepNamesWhatItDoes(): void {
		$this->assertSame(expected: 'Give stored grant decisions their lifecycle status (currentStatus)', actual: $this->step()->getName());
	}//end testTheStepNamesWhatItDoes()

	/**
	 * A run already marked done reads and writes nothing.
	 *
	 * @return void
	 */
	public function testAMarkedRunDoesNothing(): void {
		$this->config[MoveDecisionStatusOntoCurrentStatus::CONFIG_KEY] = MoveDecisionStatusOntoCurrentStatus::VERSION;
		$this->store->seed(schema: 'beschikking', uuid: 'b-draft', row: ['status' => 'draft']);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->runStep(output: $output);

		$this->assertArrayNotHasKey(key: 'currentStatus', array: $this->store->row(schema: 'beschikking', uuid: 'b-draft'));
		$this->assertSame(expected: 0, actual: $this->store->writes);
	}//end testAMarkedRunDoesNothing()

	/**
	 * A failed read is logged, and the run stays unmarked so it runs again.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterIsLoggedAndNotMarked(): void {
		$this->store->missingSchemas = ['beschikking'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the grant decision status move could not read the decisions',
			$this->callback(static fn (array $context): bool => str_contains((string)$context['error'], 'beschikking'))
		);

		$this->runStep(logger: $logger);

		$this->assertSame(expected: [], actual: $this->config);
	}//end testAnUnreadableRegisterIsLoggedAndNotMarked()

	/**
	 * A refused write counts as failed, is logged with the decision id, and leaves the run unmarked.
	 *
	 * @return void
	 */
	public function testARefusedWriteIsLoggedAndNotMarked(): void {
		$this->store->seed(schema: 'beschikking', uuid: 'b-draft', row: ['status' => 'draft']);
		$this->store->refusedSchemas = ['beschikking'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the grant decision status move could not write a decision',
			$this->callback(static fn (array $context): bool => $context['decisionId'] === 'b-draft')
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Grant decision status move: 0 moved, 0 already moved, 1 failed.');

		$this->runStep(logger: $logger, output: $output);

		$this->assertSame(expected: [], actual: $this->config);
	}//end testARefusedWriteIsLoggedAndNotMarked()

	/**
	 * A decision without any id cannot be written: it counts as failed and the run stays unmarked.
	 *
	 * @return void
	 */
	public function testADecisionWithoutAnIdFails(): void {
		$this->store->seed(schema: 'beschikking', uuid: '', row: ['status' => 'draft']);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Grant decision status move: 0 moved, 0 already moved, 1 failed.');

		$this->runStep(output: $output);

		$this->assertSame(expected: 0, actual: $this->store->writes);
		$this->assertSame(expected: [], actual: $this->config);
	}//end testADecisionWithoutAnIdFails()
}//end class
