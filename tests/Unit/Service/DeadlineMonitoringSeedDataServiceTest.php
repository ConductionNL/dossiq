<?php

/**
 * Unit tests for DeadlineMonitoringSeedDataService.
 *
 * Exercises the seed pipeline against an in-memory ObjectService fake,
 * asserts idempotency, and verifies the documented seed shape
 * (Omgevingsvergunning-regulier 56d, Wmo-aanvraag 42d, Woo-verzoek 28d
 * with €15/day max €500 regime).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DeadlineMonitoringSeedDataService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../Support/function-shadows.php';

#[CoversClass(\OCA\Dossiq\Service\DeadlineMonitoringSeedDataService::class)]
#[CoversClass(\OCA\Dossiq\Service\DefinitionSeedRun::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class DeadlineMonitoringSeedDataServiceTest extends TestCase {
	private FakeTermijnObjectService $objects;

	private DeadlineMonitoringSeedDataService $service;

	protected function setUp(): void {
		$this->objects = new FakeTermijnObjectService();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key): string {
				return match ($key) {
					'register' => 'dossiq',
					'termijn_definitie_schema' => 'deadlineDefinition',
					default => '',
				};
			},
		);

		$this->service = new DeadlineMonitoringSeedDataService(
			$settings,
			$this->createMock(LoggerInterface::class),
		);
	}

	/**
	 * How many definitions the shipped seed file actually declares.
	 *
	 * READ, NOT HARDCODED. These assertions used to say `3`, so adding the
	 * definitions that bind the SHIPPED case types — the fix for a fresh
	 * install arming no timer at all — reddened three tests that were only
	 * ever restating the file's current length.
	 *
	 * @return int The shipped row count.
	 */
	private function shippedDefinitionCount(): int {
		$seed = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/termijnbewaking_seed_data.json'),
			true
		);
		self::assertIsArray($seed, 'The shipped termijnbewaking seed must parse.');

		return count($seed['termijnDefinities'] ?? []);
	}

	/**
	 * @return void
	 */
	public function testSeedCreatesEveryShippedDefinition(): void {
		$result = $this->service->seed();

		self::assertSame(true, $result['success']);
		self::assertSame($this->shippedDefinitionCount(), $result['definities']);
		self::assertSame(0, $result['skipped']);
		self::assertCount($this->shippedDefinitionCount(), $this->objects->store['deadlineDefinition']);
	}

	/**
	 * @return void
	 */
	public function testSeedIsIdempotent(): void {
		$this->service->seed();
		$second = $this->service->seed();

		self::assertSame(true, $second['success']);
		self::assertSame(0, $second['definities']);
		self::assertSame($this->shippedDefinitionCount(), $second['skipped']);
		self::assertCount($this->shippedDefinitionCount(), $this->objects->store['deadlineDefinition']);
	}

	/**
	 * @return void
	 */
	public function testWooSeedHasCustomRegime(): void {
		$this->service->seed();

		$woo = $this->objects->store['deadlineDefinition']['td-woo-verzoek'];
		self::assertSame('woo-verzoek', $woo['caseType']);
		self::assertSame(28, $woo['standardDurationDays']);
		self::assertSame(1500, $woo['deviatingPenaltyPaymentRegime']['dailyTariff']);
		self::assertSame(50000, $woo['deviatingPenaltyPaymentRegime']['plafond']);
	}

	/**
	 * The Woo term tells its handler a week before the end and when it runs
	 * out, through the generic term notice: that is configuration on the
	 * definition, not a Woo job (termijnbewaking 2.1, decision 182).
	 *
	 * @return void
	 */
	public function testWooSeedTellsTheHandlerAtSevenDaysAndAtTheEnd(): void {
		$this->service->seed();

		self::assertSame([7, 0], $this->objects->store['deadlineDefinition']['td-woo-verzoek']['tellHandlerAt']);
	}

	/**
	 * A definition seeded by an earlier release gets the keys a later seed
	 * adds, and keeps the values an administrator set.
	 *
	 * @return void
	 */
	public function testAStoredDefinitionGetsTheMissingKeysAndKeepsItsOwn(): void {
		$this->service->seed();
		$stored = $this->objects->store['deadlineDefinition']['td-woo-verzoek'];
		unset($stored['tellHandlerAt']);
		$stored['standardDurationDays'] = 21;
		$this->objects->store['deadlineDefinition']['td-woo-verzoek'] = $stored;

		$second = $this->service->seed();

		$woo = $this->objects->store['deadlineDefinition']['td-woo-verzoek'];
		self::assertSame(1, $second['backfilled']);
		self::assertSame($this->shippedDefinitionCount() - 1, $second['skipped']);
		self::assertSame([7, 0], $woo['tellHandlerAt']);
		self::assertSame(21, $woo['standardDurationDays']);
	}

	/**
	 * A refused row is COUNTED, so the caller can refuse a success-shaped
	 * report. This is the "0 definities (0 overgeslagen)" defect: every row
	 * failed under Anonymous RBAC and the summary still looked like success.
	 *
	 * @return void
	 */
	public function testRefusedRowsAreCountedAsFailed(): void {
		$objects = new RefusingTermijnObjectService();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key): string {
				return match ($key) {
					'register' => 'dossiq',
					'termijn_definitie_schema' => 'deadlineDefinition',
					default => '',
				};
			},
		);

		$service = new DeadlineMonitoringSeedDataService(
			$settings,
			$this->createMock(LoggerInterface::class),
		);

		$result = $service->seed();

		self::assertSame(0, $result['definities']);
		self::assertSame(0, $result['skipped']);
		self::assertSame($this->shippedDefinitionCount(), $result['failed']);
	}

	/**
	 * A store that cannot be listed (no findObjects, or a failing search) gives no
	 * existing rows, so every shipped definition is written rather than skipped.
	 *
	 * @return void
	 */
	public function testAnUnlistableStoreSkipsNothing(): void {
		$writeOnly = new class {
			public int $saves = 0;

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->saves++;
				return $object + ['id' => 'row-' . $this->saves];
			}
		};
		$failingSearch = new class {
			public int $saves = 0;

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->saves++;
				return $object + ['id' => 'row-' . $this->saves];
			}

			public function findObjects(string $register, string $schema, array $filters = []): array {
				throw new \RuntimeException('search down');
			}

			public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters = []): array {
				throw new \RuntimeException('search down');
			}

			public function searchObjects(array $query = []): array {
				throw new \RuntimeException('search down');
			}
		};

		foreach ([$writeOnly, $failingSearch] as $objects) {
			$settings = $this->createMock(SettingsService::class);
			$settings->method('getObjectService')->willReturn($objects);
			$settings->method('getConfigValue')->willReturnCallback(
				static fn (string $key): string => ['register' => 'dossiq', 'termijn_definitie_schema' => 'deadlineDefinition'][$key] ?? ''
			);
			$service = new DeadlineMonitoringSeedDataService($settings, $this->createMock(LoggerInterface::class));

			$service->seed();
			$second = $service->seed();

			self::assertTrue($second['success']);
			self::assertSame(0, $second['skipped']);
			self::assertSame($this->shippedDefinitionCount(), $second['definities']);
			self::assertSame(2 * $this->shippedDefinitionCount(), $objects->saves);
		}
	}

	/**
	 * Without OpenRegister, or without the schema configured, nothing is seeded and the reason is given.
	 *
	 * @return void
	 */
	public function testSeedSaysWhyItCannotRun(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$service = new DeadlineMonitoringSeedDataService($settings, $this->createMock(LoggerInterface::class));
		self::assertSame(['success' => false, 'message' => 'OpenRegister is not available'], $service->seed());

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'register') ? 'dossiq' : ''
		);
		$service = new DeadlineMonitoringSeedDataService($settings, $this->createMock(LoggerInterface::class));
		self::assertSame(['success' => false, 'message' => 'Termijn schemas not configured'], $service->seed());
	}

	/**
	 * A missing or malformed seed file fails the seed with its reason, and nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnusableSeedFileSaysWhy(): void {
		$isSeed = static fn (string $path): bool => str_ends_with($path, 'termijnbewaking_seed_data.json');

		$missing = FunctionShadow::with(
			'file_exists',
			static fn (string $path): bool => $isSeed($path) === false && \file_exists($path),
			$this->service->seed(...)
		);
		$malformed = FunctionShadow::with(
			'file_get_contents',
			static fn (string $path): string|false => $isSeed($path) === true ? 'not json' : \file_get_contents($path),
			$this->service->seed(...)
		);

		self::assertSame(['success' => false, 'message' => 'Seed file not found'], $missing);
		self::assertSame(['success' => false, 'message' => 'Invalid seed JSON'], $malformed);
		self::assertSame([], $this->objects->store);
	}

	/**
	 * Every refused row is logged with its id and the error, and the summary is logged once.
	 *
	 * @return void
	 */
	public function testRefusedRowsAreLoggedWithTheirId(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(new RefusingTermijnObjectService());
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'termijn_definitie_schema' => 'deadlineDefinition',
				default => '',
			},
		);
		$warnings = [];
		$infos = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, array_keys($context), (string)$context['id']];
			}
		);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context = []) use (&$infos): void {
				$infos[] = [$message, $context];
			}
		);

		$result = (new DeadlineMonitoringSeedDataService($settings, $logger))->seed();

		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/termijnbewaking_seed_data.json'), true);
		$expected = array_map(
			static fn (array $row): array => ['Dossiq termijnbewaking seed: row failed', ['id', 'error'], (string)($row['id'] ?? '')],
			$seed['termijnDefinities']
		);
		self::assertSame($expected, $warnings);
		self::assertSame(
			[['Dossiq termijnbewaking: seed complete', ['definities' => 0, 'skipped' => 0, 'backfilled' => 0, 'failed' => count($expected)]]],
			$infos
		);
		self::assertTrue($result['success']);
	}

	/**
	 * @return void
	 */
	public function testWmoSeedHas42DayDuration(): void {
		$this->service->seed();

		$wmo = $this->objects->store['deadlineDefinition']['td-wmo-aanvraag'];
		self::assertSame('wmo-melding', $wmo['caseType']);
		self::assertSame(42, $wmo['standardDurationDays']);
		self::assertSame(0, $wmo['countExtensions']);
	}
}

/**
 * In-memory ObjectService fake supporting only the calls the seed pipeline needs.
 */
class FakeTermijnObjectService {
	/** @var array<string, array<string, array<string, mixed>>> */
	public array $store = [];

	/**
	 * Real ObjectService::saveObject() signature: `$object` FIRST. A caller
	 * still using the retired `($register, $schema, $object)` order fatals
	 * here as it does live.
	 *
	 * @param array<string, mixed> $object Object.
	 * @param array|null $extend Relations to expand (ignored).
	 * @param string|int|null $register Register id.
	 * @param string|int|null $schema Schema id.
	 * @param string|null $uuid UUID to update, null to create.
	 * @return array<string, mixed>
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): array {
		$extend = $options->extend ?? [];
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		$schema = (string)$schema;
		$id = (string)($uuid ?? $object['id'] ?? ('row-' . count($this->store[$schema] ?? [])));
		$object['id'] = $id;
		$this->store[$schema][$id] = $object;
		return $object;
	}

	/**
	 * @param string $register Register id.
	 * @param string $schema Schema id.
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function findObjects(string $register, string $schema, array $filters = []): array {
		return array_values($this->store[$schema] ?? []);
	}

	/**
	 * Slug-aware search bridge mirroring ObjectService::searchObjectsBySlug().
	 *
	 * The seed service routes idempotency lookups through the SearchesObjects
	 * trait, which calls this method for slug-form register/schema config.
	 *
	 * @param string $registerSlug Register slug.
	 * @param string $schemaSlug Schema slug.
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters = []): array {
		return $this->findObjects($registerSlug, $schemaSlug, $filters);
	}

	/**
	 * Numeric-ID search bridge mirroring ObjectService::searchObjects().
	 *
	 * @param array<string, mixed> $query Query carrying `@self` register/schema.
	 * @return array<int, array<string, mixed>>
	 */
	public function searchObjects(array $query = []): array {
		$schema = (string)(($query['@self'] ?? [])['schema'] ?? '');
		return $this->findObjects('', $schema);
	}
}

/**
 * Fake that refuses every write, the way OpenRegister RBAC refuses Anonymous.
 */
class RefusingTermijnObjectService extends FakeTermijnObjectService {
	/**
	 * @param array<string, mixed> $object Object.
	 * @param array|null $extend Relations to expand (ignored).
	 * @param string|int|null $register Register id.
	 * @param string|int|null $schema Schema id.
	 * @param string|null $uuid UUID to update, null to create.
	 * @return array<string, mixed>
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): array {
		$extend = $options->extend ?? [];
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		throw new \RuntimeException("User 'Anonymous' does not have permission to 'create'");
	}
}
