<?php

/**
 * Unit tests for DecisionDocumentRepository: find returns null when storage,
 * configuration or the lookup is missing; requireBeschikking refuses a missing
 * beschikking and keeps its id; save refuses without storage or schema and
 * otherwise stores under the configured register and schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use JsonSerializable;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class DecisionDocumentRepositoryTest extends TestCase {

	private SettingsService&MockObject $settings;

	private LoggerInterface&MockObject $logger;

	/**
	 * Config values returned by the settings mock.
	 *
	 * @var array<string, string>
	 */
	private array $config = ['register' => 'dossiq', 'beschikking_schema' => 'beschikking'];

	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The repository under test, over the mocked settings and logger.
	 *
	 * @return DecisionDocumentRepository The repository.
	 */
	private function repository(): DecisionDocumentRepository {
		return new DecisionDocumentRepository(settingsService: $this->settings, logger: $this->logger);
	}//end repository()

	/**
	 * A fake ObjectService recording finds and saves.
	 */
	private function objectService(mixed $found = null, ?\Throwable $failure = null): object {
		return new class($found, $failure) {
			/** @var array<int, array<int, string>> */
			public array $finds = [];

			/** @var array<int, array<int, mixed>> */
			public array $saves = [];

			public function __construct(private mixed $found, private ?\Throwable $failure) {
			}

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				$register = $options?->register ?? '';
				$schema = $options?->schema ?? '';
				$this->finds[] = [$id, $register, $schema];
				if ($this->failure !== null) {
					throw $this->failure;
				}
				return $this->found;
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				$this->saves[] = [$object, $register, $schema];
				return $object + ['id' => 'saved-1'];
			}
		};
	}//end objectService()

	public function testFindLooksUpUnderTheConfiguredRegisterAndSchema(): void {
		$objects = $this->objectService(['id' => 'b-1', 'status' => 'concept']);
		$this->settings->method('getObjectService')->willReturn($objects);

		$this->assertSame(['id' => 'b-1', 'status' => 'concept'], $this->repository()->find('b-1'));
		$this->assertSame([['b-1', 'dossiq', 'beschikking']], $objects->finds);
	}//end testFindLooksUpUnderTheConfiguredRegisterAndSchema()

	public function testFindSerialisesAnEntity(): void {
		$entity = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'b-2'];
			}
		};
		$this->settings->method('getObjectService')->willReturn($this->objectService($entity));

		$this->assertSame(['id' => 'b-2'], $this->repository()->find('b-2'));
	}//end testFindSerialisesAnEntity()

	public function testFindReturnsNullWithoutStorage(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->assertNull($this->repository()->find('b-3'));
	}//end testFindReturnsNullWithoutStorage()

	public function testFindReturnsNullWithoutAConfiguredSchemaAndDoesNotLookUp(): void {
		$this->config['beschikking_schema'] = '';
		$objects = $this->objectService(['id' => 'b-4']);
		$this->settings->method('getObjectService')->willReturn($objects);

		$this->assertNull($this->repository()->find('b-4'));
		$this->assertSame([], $objects->finds);
	}//end testFindReturnsNullWithoutAConfiguredSchemaAndDoesNotLookUp()

	public function testAFailingLookupIsLoggedAndReturnsNull(): void {
		$this->settings->method('getObjectService')->willReturn($this->objectService(null, new RuntimeException('gone')));
		$this->logger->expects($this->once())->method('error')
			->with('BeschikkingService: find failed', ['exception' => 'gone', 'decisionId' => 'b-5']);

		$this->assertNull($this->repository()->find('b-5'));
	}//end testAFailingLookupIsLoggedAndReturnsNull()

	public function testANonArrayResultIsNoBeschikking(): void {
		$this->settings->method('getObjectService')->willReturn($this->objectService('scalar'));

		// An answer that is no row is no beschikking: an update of it is 404, never a save of an empty row.
		$this->assertNull($this->repository()->find('b-6'));
	}//end testANonArrayResultIsNoBeschikking()

	public function testRequireBeschikkingRefusesAMissingOne(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not_found');
		$this->repository()->requireBeschikking('b-7');
	}//end testRequireBeschikkingRefusesAMissingOne()

	public function testRequireBeschikkingAddsTheIdWhenAbsentAndKeepsAnExistingOne(): void {
		$this->settings->method('getObjectService')->willReturnOnConsecutiveCalls(
			$this->objectService(['status' => 'concept']),
			$this->objectService(['id' => 'uuid-8', 'status' => 'concept'])
		);

		$this->assertSame(['status' => 'concept', 'id' => 'b-8'], $this->repository()->requireBeschikking('b-8'));
		$this->assertSame(['id' => 'uuid-8', 'status' => 'concept'], $this->repository()->requireBeschikking('b-8'));
	}//end testRequireBeschikkingAddsTheIdWhenAbsentAndKeepsAnExistingOne()

	public function testSaveStoresUnderTheConfiguredRegisterAndSchema(): void {
		$objects = $this->objectService();
		$this->settings->method('getObjectService')->willReturn($objects);

		$this->assertSame(['status' => 'getekend', 'id' => 'saved-1'], $this->repository()->save(['status' => 'getekend']));
		$this->assertSame([[['status' => 'getekend'], 'dossiq', 'beschikking']], $objects->saves);
	}//end testSaveStoresUnderTheConfiguredRegisterAndSchema()

	public function testSaveRefusesWithoutStorage(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('storage_unavailable');
		$this->repository()->save(['status' => 'concept']);
	}//end testSaveRefusesWithoutStorage()

	public function testSaveRefusesWithoutAConfiguredRegister(): void {
		$this->config['register'] = '';
		$objects = $this->objectService();
		$this->settings->method('getObjectService')->willReturn($objects);

		try {
			$this->repository()->save(['status' => 'concept']);
			$this->fail('save() stored without a register');
		} catch (RuntimeException $e) {
			$this->assertSame('beschikking_schema_not_configured', $e->getMessage());
		}

		$this->assertSame([], $objects->saves);
	}//end testSaveRefusesWithoutAConfiguredRegister()
}//end class
