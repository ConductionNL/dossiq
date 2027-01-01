<?php

/**
 * Unit tests for DecisionDocumentRepository::findByCase(): the case's beschikkingen
 * read under the configured register and schema, filtered on the case;
 * nothing (no read at all) without storage, configuration or a case; a failed
 * read is thrown, not answered as no beschikkingen.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class DecisionDocumentRepositoryByCaseTest extends TestCase {

	/**
	 * The settings double.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService&MockObject $settings;

	/**
	 * Config values returned by the settings double.
	 *
	 * @var array<string, string>
	 */
	private array $config = ['register' => '7', 'beschikking_schema' => '12'];

	/**
	 * Set up the settings double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
	}//end setUp()

	/**
	 * The repository under test.
	 *
	 * @return DecisionDocumentRepository
	 */
	private function repository(): DecisionDocumentRepository {
		return new DecisionDocumentRepository(
			settingsService: $this->settings,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end repository()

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
			/**
			 * The queries asked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $rows    What the search answers.
			 * @param \Throwable|null                  $failure Thrown instead.
			 *
			 * @return void
			 */
			public function __construct(private array $rows, private ?\Throwable $failure) {
			}//end __construct()

			/**
			 * Record the query and answer the rows, or throw.
			 *
			 * @param array<string, mixed> $query The search query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;
				if ($this->failure !== null) {
					throw $this->failure;
				}

				return $this->rows;
			}//end searchObjects()
		};
	}//end objectService()

	/**
	 * The read filters on the case under the configured register and schema.
	 *
	 * @return void
	 */
	public function testItReadsTheCasesBeschikkingenUnderTheConfiguredRegisterAndSchema(): void {
		$service = $this->objectService(rows: [['id' => 'b1', 'caseId' => 'case-1']]);
		$this->settings->method('getObjectService')->willReturn($service);

		$rows = $this->repository()->findByCase(caseId: 'case-1');

		$this->assertSame(expected: 'b1', actual: $rows[0]['id']);
		$this->assertSame(expected: 'case-1', actual: $service->queries[0]['caseId']);
		$this->assertSame(expected: 100, actual: $service->queries[0]['_limit']);
		$this->assertSame(expected: 7, actual: $service->queries[0]['@self']['register']);
		$this->assertSame(expected: 12, actual: $service->queries[0]['@self']['schema']);
	}//end testItReadsTheCasesBeschikkingenUnderTheConfiguredRegisterAndSchema()

	/**
	 * Without a case or a configured schema nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutACaseOrASchemaNothingIsRead(): void {
		$service = $this->objectService(rows: [['id' => 'b1']]);
		$this->settings->method('getObjectService')->willReturn($service);
		$repository = $this->repository();

		$this->assertSame(expected: [], actual: $repository->findByCase(caseId: ''));

		$this->config['beschikking_schema'] = '';
		$this->assertSame(expected: [], actual: $repository->findByCase(caseId: 'case-1'));
		$this->assertSame(expected: [], actual: $service->queries);
	}//end testWithoutACaseOrASchemaNothingIsRead()

	/**
	 * Without storage there is nothing to read.
	 *
	 * @return void
	 */
	public function testWithoutStorageThereIsNoChain(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->assertSame(expected: [], actual: $this->repository()->findByCase(caseId: 'case-1'));
	}//end testWithoutStorageThereIsNoChain()

	/**
	 * A failed read is thrown, never answered as a case without beschikkingen.
	 *
	 * @return void
	 */
	public function testAFailingReadIsNotReadAsACaseWithoutBeschikkingen(): void {
		$this->settings->method('getObjectService')->willReturn($this->objectService(failure: new RuntimeException(message: 'down')));

		$this->expectException(exception: RuntimeException::class);
		$this->repository()->findByCase(caseId: 'case-1');
	}//end testAFailingReadIsNotReadAsACaseWithoutBeschikkingen()

	/**
	 * An unknown id is no beschikking: OpenRegister's null answer is not_found, never an empty row to save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function testAnUnknownIdIsNotFound(): void {
		$this->config = ['register' => 'dossiq', 'beschikking_schema' => 'beschikking'];
		$this->settings->method('getObjectService')->willReturn(new class {
			/**
			 * OpenRegister's answer for an id it does not hold.
			 *
			 * @param string $id      The id.
			 * @param object $options The options.
			 *
			 * @return null
			 */
			public function find(string $id, object $options): mixed {
				return null;
			}
		});

		self::assertNull($this->repository()->find(decisionId: '00000000-0000-4000-8000-000000000000'));

		$this->expectExceptionMessage('not_found');
		$this->repository()->requireBeschikking(decisionId: '00000000-0000-4000-8000-000000000000');
	}//end testAnUnknownIdIsNotFound()
}//end class
