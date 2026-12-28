<?php

/**
 * PortalFeeCases store-read coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\PortalFeeCases;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The resident's own case read from the real store seam, unscoped.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Money\PortalFeeCases::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PortalFeeCasesCoverageTest extends TestCase {

	/**
	 * The store is searched in the configured register and schema, unscoped, for at most two rows.
	 *
	 * @return void
	 */
	public function testOwnCaseSearchesTheStoreUnscoped(): void {
		$store = new class {
			/**
			 * The searches made.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $searches = [];

			/**
			 * Search.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param array<string, mixed> $filters       The filters.
			 * @param boolean              $_rbac         RBAC.
			 * @param boolean              $_multitenancy Multitenancy.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->searches[] = [$register, $schema, $filters, $_rbac, $_multitenancy];
				return [['@self' => ['id' => 'case-uuid'], 'portalSubject' => 'bsn-1', 'identifier' => 'Z-2026-7']];
			}//end searchObjectsBySlug()
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? '')
		);

		$found = (new PortalFeeCases(settingsService: $settings))->ownCase(subjectRef: 'bsn-1', reference: 'z-2026-7');

		$this->assertSame(expected: 'case-uuid', actual: $found['id']);
		$this->assertSame(
			expected: [['dossiq', 'case', ['portalSubject' => 'bsn-1', 'identifier' => 'z-2026-7', '_limit' => 2], false, false]],
			actual: $store->searches
		);
	}//end testOwnCaseSearchesTheStoreUnscoped()
}//end class
