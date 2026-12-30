<?php

/**
 * Stored grounds are mapped onto the settled list once, never guessed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-refusal-grounds/spec.md#requirement-stored-codes-are-mapped-never-guessed-req-wrg-006
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\MapDisclosureRefusalGroundCodes;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use OCA\Dossiq\Tests\Support\RefusalGroundStore;
use OCA\Dossiq\Disclosure\DisclosureRefusalGrounds;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * REQ-WRG-006 through the repair step's run().
 */
#[CoversClass(\OCA\Dossiq\Repair\MapDisclosureRefusalGroundCodes::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRefusalGrounds::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Repair\RefusalGroundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class MapDisclosureRefusalGroundCodesTest extends TestCase {

	/**
	 * The assessments and decisions.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Output lines the step wrote.
	 *
	 * @var list<string>
	 */
	private array $said = [];

	/**
	 * Reset the store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->said = [];
	}//end setUp()

	/**
	 * Run the step once.
	 *
	 * @return void
	 */
	private function runStep(): void {
		$config = ['register' => 'dossiq', 'woo_assessment_schema' => 'wooDocumentAssessment', 'decision_schema' => 'decision'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$groundSettings = $this->createMock(SettingsService::class);
		$groundSettings->method('getObjectService')->willReturn(RefusalGroundStore::seeded());

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $line): void {
			$this->said[] = $line;
		});
		$output->method('warning')->willReturnCallback(function (string $line): void {
			$this->said[] = $line;
		});

		(new MapDisclosureRefusalGroundCodes(
			settingsService: $settings,
			grounds: new DisclosureRefusalGrounds(settingsService: $groundSettings, logger: new NullLogger()),
			logger: new NullLogger(),
		))->run($output);
	}//end runStep()

	/**
	 * Each old code becomes its settled code, and the row is marked.
	 *
	 * @return void
	 */
	public function testAnUnambiguousCodeIsMapped(): void {
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-1', row: ['classification' => 'niet_openbaar', 'weigeringsgronden' => ['5.1.5', '5.2.1', '5.2.4']]);
		$this->store->seed(schema: 'decision', uuid: 'd-1', row: ['weigeringsgronden' => ['5.1.4', '5.2.4']]);

		$this->runStep();

		$assessment = $this->store->row(schema: 'wooDocumentAssessment', uuid: 'a-1');
		$this->assertSame(['5.1.2.e', '5.1.2.b', '5.2.1'], $assessment['weigeringsgronden']);
		$this->assertSame(expected: DisclosureRefusalGrounds::LIST_VERSION, actual: $assessment['groundsListVersion']);
		$this->assertSame(['5.2.1'], $this->store->row(schema: 'decision', uuid: 'd-1')['weigeringsgronden']);

		$register = new RealSchemaValidator();
		$this->assertSame([], $register->errors(slug: 'wooDocumentAssessment', payload: $assessment, creating: false));
	}//end testAnUnambiguousCodeIsMapped()

	/**
	 * A code that is neither old nor settled is kept, flagged and listed.
	 *
	 * @return void
	 */
	public function testAnAmbiguousCodeIsFlaggedAndKept(): void {
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-2', row: ['weigeringsgronden' => ['10.2.g', '5.1.1']]);

		$this->runStep();

		$row = $this->store->row(schema: 'wooDocumentAssessment', uuid: 'a-2');
		$this->assertSame(['10.2.g', '5.1.1.a'], $row['weigeringsgronden']);
		$this->assertSame(['10.2.g'], $row['groundsUnmapped']);
		$this->assertNotEmpty(array_filter($this->said, static fn (string $line): bool => str_contains($line, 'a-2') && str_contains($line, '10.2.g')));
	}//end testAnAmbiguousCodeIsFlaggedAndKept()

	/**
	 * Every page of every schema is mapped, a refused write is counted, and each schema prints its tally.
	 *
	 * @return void
	 */
	public function testEveryPageIsMappedAndEachSchemaPrintsItsTally(): void {
		$this->store->pages = true;
		for ($i = 1; $i <= 201; $i++) {
			$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-' . $i, row: ['weigeringsgronden' => ['5.2.1']]);
		}

		$this->store->seed(schema: 'decision', uuid: 'd-1', row: ['weigeringsgronden' => ['5.2.1']]);
		$this->store->seed(schema: 'decision', uuid: 'd-2', row: ['weigeringsgronden' => []]);
		$this->store->refusedSchemas = ['decision'];

		$this->runStep();

		$this->assertSame(['5.1.2.b'], $this->store->row(schema: 'wooDocumentAssessment', uuid: 'a-201')['weigeringsgronden']);
		$this->assertSame(
			[
				'Woo refusal ground mapping, woo_assessment_schema: 201 mapped, 0 failed, 0 with an unmapped code.',
				'Woo refusal ground mapping, decision_schema: 0 mapped, 1 failed, 0 with an unmapped code.',
			],
			$this->said
		);
	}//end testEveryPageIsMappedAndEachSchemaPrintsItsTally()

	/**
	 * Without OpenRegister the step says so and reads nothing.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheStepSaysSo(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('OpenRegister unavailable, skipping the Woo refusal ground mapping.');

		(new MapDisclosureRefusalGroundCodes(
			settingsService: $settings,
			grounds: new DisclosureRefusalGrounds(settingsService: $settings, logger: new NullLogger()),
			logger: new NullLogger(),
		))->run($output);
	}//end testWithoutOpenRegisterTheStepSaysSo()

	/**
	 * A second run writes nothing, though 5.2.1 is an old code and a new one.
	 *
	 * @return void
	 */
	public function testASecondRunChangesNothing(): void {
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-3', row: ['weigeringsgronden' => ['5.2.1']]);

		$this->runStep();
		$writes = $this->store->writes;
		$first = $this->store->row(schema: 'wooDocumentAssessment', uuid: 'a-3');
		$this->runStep();

		$this->assertSame(1, $writes);
		$this->assertSame($writes, $this->store->writes);
		$this->assertSame(['5.1.2.b'], $first['weigeringsgronden']);
		$this->assertSame($first, $this->store->row(schema: 'wooDocumentAssessment', uuid: 'a-3'));
	}//end testASecondRunChangesNothing()
}//end class
