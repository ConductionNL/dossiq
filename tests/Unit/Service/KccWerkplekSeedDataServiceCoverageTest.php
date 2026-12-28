<?php

/**
 * Coverage tests for KccWerkplekSeedDataService's failure paths.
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
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/specs.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\KccWerkplekSeedDataService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\FakeKccSeedObjectService;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../Support/function-shadows.php';

/**
 * Missing OpenRegister, missing schemas and an unreadable schema.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\KccWerkplekSeedDataService::class)]
#[UsesClass(\OCA\Dossiq\Service\KccSeedTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class KccWerkplekSeedDataServiceCoverageTest extends TestCase {

	/**
	 * The service over this object service and config.
	 *
	 * @param object|null           $objects The object service.
	 * @param array<string, string> $config  Config values by key.
	 * @param LoggerInterface|null  $logger  The logger.
	 *
	 * @return KccWerkplekSeedDataService
	 */
	private function service(?object $objects, array $config, ?LoggerInterface $logger = null): KccWerkplekSeedDataService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($config[$key] ?? '')
		);

		return new KccWerkplekSeedDataService($settings, $logger ?? $this->createMock(originalClassName: LoggerInterface::class));
	}

	/**
	 * Without OpenRegister the seed refuses with a reason.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheSeedFails(): void {
		self::assertSame(
			['success' => false, 'message' => 'OpenRegister is not available'],
			$this->service(null, ['register' => 'dossiq'])->seed()
		);
	}

	/**
	 * A configured register without both schemas is reported as such.
	 *
	 * @return void
	 */
	public function testMissingSchemasAreReported(): void {
		$objects = new FakeKccSeedObjectService();
		self::assertSame(
			['success' => false, 'message' => 'KCC-werkplek schemas not configured'],
			$this->service($objects, ['register' => 'dossiq', 'kcc_quick_action_schema' => 'kccQuickAction'])->seed()
		);
		self::assertSame(
			['success' => false, 'message' => 'Dossiq register not configured'],
			$this->service($objects, ['kcc_quick_action_schema' => 'kccQuickAction', 'belplan_schema' => 'belplan'])->seed()
		);
		self::assertSame([], $objects->store);
	}

	/**
	 * An unreadable schema is logged and treated as empty, so every row is written.
	 *
	 * @return void
	 */
	public function testUnreadableSchemaIsLoggedAndTreatedAsEmpty(): void {
		$objects = new class extends FakeKccSeedObjectService {
			/**
			 * Refuse every read.
			 *
			 * @param string               $registerSlug Register slug.
			 * @param string               $schemaSlug   Schema slug.
			 * @param array<string, mixed> $filters      Filters.
			 *
			 * @return array<int, array<string, mixed>>
			 *
			 * @throws RuntimeException Always.
			 */
			public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters = []): array {
				throw new RuntimeException('read refused');
			}

			/**
			 * Refuse every read.
			 *
			 * @param array<string, mixed> $query Query.
			 *
			 * @return array<int, array<string, mixed>>
			 *
			 * @throws RuntimeException Always.
			 */
			public function searchObjects(array $query = []): array {
				throw new RuntimeException('read refused');
			}
		};
		$warned = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warned): void {
				$warned[] = [$message, $context];
			}
		);

		$result = $this->service(
			$objects,
			['register' => 'dossiq', 'kcc_quick_action_schema' => 'kccQuickAction', 'belplan_schema' => 'belplan'],
			$logger
		)->seed();

		self::assertSame(true, $result['success']);
		self::assertSame(0, $result['skipped']);
		self::assertSame(count($objects->store['kccQuickAction']), $result['quickActions']);
		self::assertGreaterThan(0, $result['quickActions']);
		self::assertCount(2, $warned);
		self::assertSame(
			['schema' => 'kccQuickAction', 'error' => 'read refused'],
			$warned[0][1]
		);
		self::assertSame('belplan', $warned[1][1]['schema']);
	}

	/**
	 * The seed over the given file content, or with the file missing when $content is null.
	 *
	 * @param string|null              $content The seed file content.
	 * @param FakeKccSeedObjectService $objects The object service.
	 *
	 * @return array<string, mixed> The seed result.
	 */
	private function seedFrom(?string $content, FakeKccSeedObjectService $objects): array {
		$service = $this->service($objects, ['register' => 'dossiq', 'kcc_quick_action_schema' => 'kccQuickAction', 'belplan_schema' => 'belplan']);
		$isSeed = static fn (string $path): bool => str_ends_with($path, 'kcc_werkplek_seed_data.json');
		if ($content === null) {
			return FunctionShadow::with('file_exists', static fn (string $path): bool => $isSeed($path) === false && \file_exists($path), $service->seed(...));
		}

		return FunctionShadow::with('file_get_contents', static fn (string $path): string|false => $isSeed($path) === true ? $content : \file_get_contents($path), $service->seed(...));
	}

	/**
	 * A missing or malformed seed file fails the seed and writes nothing; rows that are not objects are passed over.
	 *
	 * @return void
	 */
	public function testTheSeedFileIsReadOrTheSeedFails(): void {
		$objects = new FakeKccSeedObjectService();

		self::assertSame(['success' => false, 'message' => 'Seed file not found'], $this->seedFrom(null, $objects));
		self::assertSame(['success' => false, 'message' => 'Invalid seed JSON'], $this->seedFrom('{"kccQuickActions": [', $objects));
		self::assertSame([], $objects->store);

		$result = $this->seedFrom('{"kccQuickActions": ["not a row", {"id": "qa-1", "title": "Bel terug"}], "belplannen": [42]}', $objects);

		self::assertSame(['success' => true, 'quickActions' => 1, 'belplannen' => 0, 'skipped' => 0, 'failed' => 0], $result);
		self::assertSame(['qa-1'], array_keys($objects->store['kccQuickAction']));
		self::assertArrayNotHasKey('belplan', $objects->store);
	}
}
