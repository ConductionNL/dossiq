<?php

/**
 * ObligationService open-rows tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Obligations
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
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Obligations;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\Obligations\ObligationDeclaration;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The open obligations are one search on state, capped; a failing search reads as none.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Obligations\ObligationService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class ObligationServiceCoverageTest extends TestCase {

	/**
	 * The service over an object service.
	 *
	 * @param object          $objectService The object service.
	 * @param LoggerInterface $logger        The logger.
	 *
	 * @return ObligationService The service.
	 */
	private function service(object $objectService, LoggerInterface $logger): ObligationService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$config = ['register' => '3', 'obligation_schema' => '9'];
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new ObligationService(
			settingsService: $settings,
			declaration: $this->createMock(originalClassName: ObligationDeclaration::class),
			dates: $this->createMock(originalClassName: CaseDateNormaliser::class),
			logger: $logger,
		);
	}//end service()

	/**
	 * The open rows are searched by state with the given cap.
	 *
	 * @return void
	 */
	public function testOpenRowsSearchesOpenStateWithTheLimit(): void {
		$objects = new class {
			/**
			 * The queries asked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * The rows.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;

				return [['id' => 'ob-1', 'state' => 'open']];
			}
		};

		$rows = $this->service(objectService: $objects, logger: $this->createMock(originalClassName: LoggerInterface::class))->openRows(limit: 25);

		self::assertSame(expected: [['id' => 'ob-1', 'state' => 'open']], actual: $rows);
		self::assertSame(expected: [['state' => 'open', '_limit' => 25, '@self' => ['register' => 3, 'schema' => 9]]], actual: $objects->queries);
	}//end testOpenRowsSearchesOpenStateWithTheLimit()

	/**
	 * A failing search is logged and reads as no open obligations.
	 *
	 * @return void
	 */
	public function testAFailingSearchReadsAsNone(): void {
		$objects = new class {
			/**
			 * Every search fails.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return never
			 */
			public function searchObjects(array $query): never {
				throw new RuntimeException('index rebuilding');
			}
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Dossiq obligations: the open obligations could not be read', ['error' => 'index rebuilding']);

		self::assertSame(expected: [], actual: $this->service(objectService: $objects, logger: $logger)->openRows(limit: 25));
	}//end testAFailingSearchReadsAsNone()
}//end class
