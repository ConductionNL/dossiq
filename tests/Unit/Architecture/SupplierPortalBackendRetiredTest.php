<?php

/**
 * The in-app supplier portal backend is gone: Portaliq is the supplier surface.
 *
 * The supplier-portal spec keeps its scenarios for history. Its controllers,
 * services, middleware and routes were removed when the supplier audience moved
 * to Portaliq, and only the OpenRegister schemas stayed. This test pins that, so
 * the scenarios that describe the removed endpoints can say they are superseded
 * and a class that quietly comes back fails here.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/supplier-portal/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @coversNothing
 */
class SupplierPortalBackendRetiredTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * The classes of the retired in-app supplier portal backend.
	 *
	 * @var array<int, string>
	 */
	private const RETIRED = [
		'SupplierPortalController',
		'SupplierProfileController',
		'ContractController',
		'SupplierAuthMiddleware',
		'ContractRenewalService',
		'ScanExpiringContractsJob',
		'SupplierSessionService',
		'SupplierMessageService',
		'SupplierScopeService',
		'SupplierDashboardService',
		'TenderVisibilityService',
		'InvoicePaymentForecastService',
	];

	/**
	 * The file names under lib/.
	 *
	 * @return array<int, string> The base names without extension.
	 */
	private function libClassNames(): array {
		$names    = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT.'/lib'));
		foreach ($iterator as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$names[] = $file->getBasename('.php');
			}
		}

		return $names;
	}//end libClassNames()

	/**
	 * None of the retired supplier portal classes exists under lib/.
	 *
	 * @return void
	 */
	public function testNoRetiredSupplierPortalClassExists(): void {
		$names = $this->libClassNames();

		$this->assertContains(needle: 'PortalContributionProvider', haystack: $names, message: 'the scan found lib/, so an empty result proves something');
		$this->assertSame(expected: [], actual: array_values(array_intersect(self::RETIRED, $names)));
	}//end testNoRetiredSupplierPortalClassExists()

	/**
	 * No route is registered under the retired supplier portal prefix.
	 *
	 * @return void
	 */
	public function testNoRouteServesTheRetiredSupplierPortalApi(): void {
		$routes = (string) file_get_contents(self::ROOT.'/appinfo/routes.php');

		$this->assertStringContainsString(needle: 'metrics#index', haystack: $routes, message: 'the route file was read');
		$this->assertStringNotContainsString(needle: 'leverancier-portaal', haystack: $routes);
		$this->assertStringNotContainsStringIgnoringCase(needle: 'supplierPortal#', haystack: $routes);
	}//end testNoRouteServesTheRetiredSupplierPortalApi()
}//end class
