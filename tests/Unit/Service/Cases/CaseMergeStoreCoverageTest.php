<?php

/**
 * CaseMergeStore guard coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Cases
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use OCA\Dossiq\Service\Cases\CaseMergeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The merge store's answers without a store, and when a case cannot be read.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Cases\CaseMergeStore::class)]
class CaseMergeStoreCoverageTest extends TestCase {

	/**
	 * The store over an object service.
	 *
	 * @param object|null     $service The object service.
	 * @param LoggerInterface $logger  The logger.
	 *
	 * @return CaseMergeStore
	 */
	private function store(?object $service, LoggerInterface $logger): CaseMergeStore {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($service);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default)
		);

		return new CaseMergeStore(settingsService: $settings, logger: $logger);
	}//end store()

	/**
	 * Without an object service no merge target is known and no row is patched.
	 *
	 * @return void
	 */
	public function testWithoutStoreNothingIsReadOrPatched(): void {
		$store = $this->store(service: null, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: '', actual: $store->mergedIntoOf(caseId: 'case-1'));
		$this->assertFalse(condition: $store->patchRow(schemaId: 'task', id: 'task-1', changes: ['case' => 'case-2']));
	}//end testWithoutStoreNothingIsReadOrPatched()

	/**
	 * A case that cannot be read is logged and has no merge target.
	 *
	 * @return void
	 */
	public function testUnreadableCaseIsLoggedAndHasNoMergeTarget(): void {
		$service = new class {
			/**
			 * Fail.
			 *
			 * @param string                 $id             The id.
			 * @param ObjectFindOptions|null $options        The options.
			 * @param boolean                $_rbac          RBAC.
			 * @param boolean                $_multitenancy  Multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				throw new RuntimeException('row locked');
			}//end find()
		};
		$logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Dossiq: case "case-1" could not be read: row locked');

		$this->assertSame(expected: '', actual: $this->store(service: $service, logger: $logger)->mergedIntoOf(caseId: 'case-1'));
	}//end testUnreadableCaseIsLoggedAndHasNoMergeTarget()
}//end class
