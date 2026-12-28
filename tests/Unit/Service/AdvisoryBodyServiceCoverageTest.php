<?php

/**
 * AdvisoryBodyService edge tests.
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
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AdvisoryBodyService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unconfigured registers, entity results and malformed specialisations.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\AdvisoryBodyService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class AdvisoryBodyServiceCoverageTest extends TestCase {

	/**
	 * The service over `$objects` with `$config`.
	 *
	 * @param object|null           $objects The object store.
	 * @param array<string, string> $config  The app config.
	 *
	 * @return AdvisoryBodyService
	 */
	private function service(?object $objects, array $config = ['register' => 'dossiq', 'advisory_body_schema' => 'advisoryBody']): AdvisoryBodyService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new AdvisoryBodyService(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end service()

	/**
	 * Without OpenRegister no advisory body is found.
	 *
	 * @return void
	 */
	public function testNothingIsFoundWithoutAStore(): void {
		$this->assertNull(actual: $this->service(objects: null)->findById(id: 'ab-1'));
	}//end testNothingIsFoundWithoutAStore()

	/**
	 * Deleting without a configured schema is refused.
	 *
	 * @return void
	 */
	public function testDeletingWithoutASchemaIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Advisory body schema not configured');

		$this->service(objects: new \stdClass(), config: ['register' => 'dossiq'])->delete(id: 'ab-1');
	}//end testDeletingWithoutASchemaIsRefused()

	/**
	 * A save that answers an entity is reported by the entity's uuid.
	 *
	 * @return void
	 */
	public function testAnEntityResultIsReportedByItsUuid(): void {
		$objects = new class {
			/**
			 * Save and answer an entity.
			 *
			 * @param mixed ...$args The save arguments.
			 *
			 * @return object
			 */
			public function saveObject(mixed ...$args): object {
				return new class {
					/**
					 * The uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return 'ab-new';
					}
				};
			}
		};

		$this->assertSame(expected: ['id' => 'ab-new'], actual: $this->service(objects: $objects)->save(data: ['name' => 'Raad'], id: 'ab-old'));
	}//end testAnEntityResultIsReportedByItsUuid()

	/**
	 * A body whose specialisations are not a list never matches and keeps its place after the matches.
	 *
	 * @return void
	 */
	public function testMalformedSpecialisationsNeverMatch(): void {
		$objects = new class {
			/**
			 * The advisory bodies.
			 *
			 * @param mixed ...$query The query.
			 *
			 * @return array
			 */
			public function searchObjectsBySlug(mixed ...$query): array {
				return [
					['id' => 'ab-1', 'specializations' => 'milieu'],
					['id' => 'ab-2', 'specializations' => ['Milieu', 'Bouw']],
				];
			}
		};

		$ordered = $this->service(objects: $objects)->searchBySpecialization(query: 'milieu');

		$this->assertSame(expected: ['ab-2', 'ab-1'], actual: array_column($ordered, 'id'));
	}//end testMalformedSpecialisationsNeverMatch()
}//end class
