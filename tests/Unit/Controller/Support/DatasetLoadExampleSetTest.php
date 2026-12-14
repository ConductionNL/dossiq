<?php

/**
 * The setup wizard loads the OpenRegister example sets dossiq ships.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\DatasetLoad;
use OCA\Dossiq\Kernel\Contracts\CaseTypePackageChoiceInterface;
use OCA\Dossiq\Kernel\Contracts\DemoDataServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ExampleSetLoaderInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

class DatasetLoadExampleSetTest extends TestCase {

	private array $written = [];

	private DemoDataServiceInterface $demo;

	private ExampleSetLoaderInterface $sets;

	protected function setUp(): void {
		$this->written = [];
		$this->demo    = $this->createMock(DemoDataServiceInterface::class);
		$this->demo->method('listChoices')->willReturn([['id' => 'demo'], ['id' => 'none']]);
		$this->sets = $this->createMock(ExampleSetLoaderInterface::class);
		$this->sets->method('listChoices')->willReturn([['id' => 'kvk', 'label' => 'Kvk', 'description' => '', 'objectCount' => 84, 'icon' => 'DatabaseOutline']]);
		$this->sets->method('isKnown')->willReturnCallback(static fn (string $set): bool => $set === 'kvk');
	}

	private function loader(bool $withSets = true): DatasetLoad {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->written[$key] = $value;
				return true;
			}
		);

		return new DatasetLoad(
			appConfig: $appConfig,
			demoDataService: $this->demo,
			caseTypes: $this->createMock(CaseTypePackageChoiceInterface::class),
			exampleSets: $withSets ? $this->sets : null,
		);
	}

	public function testOffersTheExampleSetsAfterTheOwnChoices(): void {
		$this->assertSame(['demo', 'none', 'kvk'], array_column($this->loader()->choices(), 'id'));
		$this->assertSame(['demo', 'none'], array_column($this->loader(false)->choices(), 'id'));
	}

	public function testLoadsTheSetAndShowsNewPasswordsOnce(): void {
		$this->demo->expects($this->never())->method('install');
		$this->sets->expects($this->once())->method('load')->with('kvk')->willReturn([
			'success' => true, 'message' => 'Example set "kvk" loaded.', 'passwords' => ['jan' => 'Secret-1'], 'refusals' => [],
		]);

		$data = $this->loader()->load(actionId: 'load-demo-data', posted: 'kvk')->getData();

		$this->assertTrue($data['success']);
		$this->assertSame(['jan' => 'Secret-1'], $data['passwords']);
		$this->assertStringContainsString('jan: Secret-1', $data['message']);
		$this->assertSame('kvk', $this->written[DatasetLoad::DATASET_KEY]);
		$this->assertSame(DemoDataServiceInterface::DECIDED_INSTALLED, $this->written[DatasetLoad::DECIDED_KEY]);
	}

	public function testARefusedSetRecordsNothing(): void {
		$this->sets->method('load')->willReturn([
			'success' => false, 'message' => 'The example set was refused, so nothing was written: bad date', 'passwords' => [], 'refusals' => ['bad date'],
		]);

		$data = $this->loader()->load(actionId: 'load-demo-data', posted: 'kvk')->getData();

		$this->assertFalse($data['success']);
		$this->assertSame([], $this->written);
	}

	public function testWithoutALoaderASetIsAnUnknownDataset(): void {
		$data = $this->loader(false)->load(actionId: 'load-demo-data', posted: 'kvk')->getData();

		$this->assertFalse($data['success']);
		$this->assertSame([], $this->written);
	}
}
