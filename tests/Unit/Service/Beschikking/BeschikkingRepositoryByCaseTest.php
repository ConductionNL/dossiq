<?php

/**
 * Unit tests for BeschikkingRepository::findByCase(): the case's beschikkingen
 * read under the configured register and schema, filtered on the case;
 * nothing (no read at all) without storage, configuration or a case; a failed
 * read is thrown, not answered as no beschikkingen.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Beschikking;

use OCA\Dossiq\Service\Beschikking\BeschikkingRepository;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\Beschikking\BeschikkingRepository
 * @uses \OCA\Dossiq\Service\Support\SearchesObjects
 * @uses \OCA\Dossiq\Service\Support\ObjectSearch
 */
class BeschikkingRepositoryByCaseTest extends TestCase {

	private SettingsService&MockObject $settings;

	private LoggerInterface&MockObject $logger;

	/**
	 * Config values returned by the settings mock.
	 *
	 * @var array<string, string>
	 */
	private array $config = ['register' => '7', 'beschikking_schema' => '12'];

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A fake ObjectService recording its searches.
	 *
	 * @param array<int, array<string, mixed>> $rows    What the search answers.
	 * @param \Throwable|null                  $failure Thrown by the search instead.
	 *
	 * @return object
	 */
	private function objectService(array $rows = [], ?\Throwable $failure = null): object {
		return new class($rows, $failure) {
			/** @var array<int, array<string, mixed>> */
			public array $queries = [];

			public function __construct(private array $rows, private ?\Throwable $failure) {
			}

			public function searchObjects(array $query): array {
				$this->queries[] = $query;
				if ($this->failure !== null) {
					throw $this->failure;
				}
				return $this->rows;
			}
		};
	}//end objectService()

	public function testItReadsTheCasesBeschikkingenUnderTheConfiguredRegisterAndSchema(): void {
		$service = $this->objectService(rows: [['id' => 'b1', 'caseId' => 'case-1']]);
		$this->settings->method('getObjectService')->willReturn($service);

		$rows = (new BeschikkingRepository($this->settings, $this->logger))->findByCase(caseId: 'case-1');

		self::assertSame('b1', $rows[0]['id']);
		self::assertSame('case-1', $service->queries[0]['caseId']);
		self::assertSame(100, $service->queries[0]['_limit']);
		self::assertSame(7, $service->queries[0]['@self']['register']);
		self::assertSame(12, $service->queries[0]['@self']['schema']);
	}//end testItReadsTheCasesBeschikkingenUnderTheConfiguredRegisterAndSchema()

	public function testWithoutACaseOrASchemaNothingIsRead(): void {
		$service = $this->objectService(rows: [['id' => 'b1']]);
		$this->settings->method('getObjectService')->willReturn($service);
		$repository = new BeschikkingRepository($this->settings, $this->logger);

		self::assertSame([], $repository->findByCase(caseId: ''));

		$this->config['beschikking_schema'] = '';
		self::assertSame([], $repository->findByCase(caseId: 'case-1'));
		self::assertSame([], $service->queries);
	}//end testWithoutACaseOrASchemaNothingIsRead()

	public function testWithoutStorageThereIsNoChain(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		self::assertSame([], (new BeschikkingRepository($this->settings, $this->logger))->findByCase(caseId: 'case-1'));
	}//end testWithoutStorageThereIsNoChain()

	public function testAFailingReadIsNotReadAsACaseWithoutBeschikkingen(): void {
		$this->settings->method('getObjectService')->willReturn($this->objectService(failure: new RuntimeException('down')));

		$this->expectException(RuntimeException::class);
		(new BeschikkingRepository($this->settings, $this->logger))->findByCase(caseId: 'case-1');
	}//end testAFailingReadIsNotReadAsACaseWithoutBeschikkingen()
}//end class
