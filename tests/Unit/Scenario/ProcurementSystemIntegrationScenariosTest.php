<?php

/**
 * Procurement system integration stays declarative: no webhook controller, no connector or KvK service,
 * no failure-log register of its own, and an admin-only Integrations entry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dossiq-procurement-system-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Scenario;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scenarios of REQ-PSI-002 to REQ-PSI-006 that a scan of the repository can prove.
 */
class ProcurementSystemIntegrationScenariosTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * Every PHP file under a directory of the repository, relative path to path.
	 *
	 * @param string $dir The directory below the repository root.
	 *
	 * @return list<string> The relative paths.
	 */
	private static function phpFiles(string $dir): array {
		$files = [];
		$base  = self::root() . '/' . $dir;
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base)) as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$files[] = substr($file->getPathname(), (strlen(self::root()) + 1));
			}
		}

		return $files;
	}//end phpFiles()

	/**
	 * The schema names of the register and all its fragments.
	 *
	 * @return list<string> The schema names.
	 */
	private static function schemaNames(): array {
		$paths = array_merge(
			[self::root() . '/lib/Settings/dossiq_register.json'],
			(glob(self::root() . '/lib/Settings/register.d/*.json') ?: [])
		);
		$names = [];
		foreach ($paths as $path) {
			$register = json_decode((string)file_get_contents($path), true);
			foreach (array_keys($register['components']['schemas'] ?? []) as $name) {
				$names[] = (string)$name;
			}
		}

		return $names;
	}//end schemaNames()

	/**
	 * The manifest entries that point at the Integrations page, by section.
	 *
	 * @return array{menu: array<string, mixed>, page: array<string, mixed>} The menu entry and the page.
	 */
	private static function integrationsEntries(): array {
		$manifest = json_decode((string)file_get_contents(self::root() . '/src/manifest.json'), true);
		$menu     = [];
		foreach ($manifest['menu'] as $entry) {
			if (($entry['route'] ?? '') === 'Integrations') {
				$menu = $entry;
			}
		}

		$page = [];
		foreach ($manifest['pages'] as $candidate) {
			if (($candidate['id'] ?? '') === 'Integrations') {
				$page = $candidate;
			}
		}

		return ['menu' => $menu, 'page' => $page];
	}//end integrationsEntries()

	/**
	 * Scenario: A Mercell bid-received event updates the Tender (no dossiq webhook controller is invoked).
	 *
	 * @return void
	 */
	public function testNoControllerOrRouteReceivesExternalProcurementWebhooks(): void {
		$systems = '(mercell|negometrix|tenderned|peppol|ghx|kvk|esign|signature|placsp|procurement)';
		foreach (self::phpFiles('lib/Controller') as $path) {
			$this->assertDoesNotMatchRegularExpression(
				'/' . $systems . '.*webhook|webhook.*' . $systems . '/i',
				basename($path),
				$path . ' is a webhook controller for an external procurement system'
			);
		}

		$routes = (string)file_get_contents(self::root() . '/appinfo/routes.php');
		$this->assertDoesNotMatchRegularExpression('/\'url\'\s*=>\s*\'[^\']*' . $systems . '[^\']*webhook/i', $routes);
		$this->assertDoesNotMatchRegularExpression('/\'url\'\s*=>\s*\'[^\']*webhook[^\']*' . $systems . '/i', $routes);
	}//end testNoControllerOrRouteReceivesExternalProcurementWebhooks()

	/**
	 * Scenario: A slot mapping is editable in the register file alone (no connector-registry service).
	 *
	 * @return void
	 */
	public function testNoServiceResolvesConnectorSlotsInCode(): void {
		foreach (self::phpFiles('lib') as $path) {
			$this->assertDoesNotMatchRegularExpression('/ConnectorRegistry/i', $path, $path . ' resolves connector slots');
			$this->assertStringNotContainsString(
				'class ConnectorRegistry',
				(string)file_get_contents(self::root() . '/' . $path),
				$path . ' declares a connector registry'
			);
		}
	}//end testNoServiceResolvesConnectorSlotsInCode()

	/**
	 * Scenario: Entering a KvK number auto-populates the supplier (no hand-rolled lookup service).
	 *
	 * @return void
	 */
	public function testNoKvkLookupServiceWrapsTheCompanySource(): void {
		foreach (self::phpFiles('lib') as $path) {
			$this->assertDoesNotMatchRegularExpression('/Kvk(Lookup|Client|Http)/i', $path, $path . ' wraps the KvK source');
		}
	}//end testNoKvkLookupServiceWrapsTheCompanySource()

	/**
	 * Scenario: A failed TenderNed publication surfaces as a task (no parallel failure-log register).
	 *
	 * @return void
	 */
	public function testIntegrationFailuresHaveNoRegisterOfTheirOwn(): void {
		foreach (self::schemaNames() as $name) {
			$this->assertDoesNotMatchRegularExpression('/^integration[-_]?failure/i', $name, $name . ' is a failure log register');
		}
	}//end testIntegrationFailuresHaveNoRegisterOfTheirOwn()

	/**
	 * Scenario: Non-admin users do not see the Integrations entry.
	 *
	 * @return void
	 */
	public function testIntegrationsEntryIsAdminOnly(): void {
		$entries = self::integrationsEntries();

		$this->assertNotSame([], $entries['menu'], 'the menu has no Integrations entry');
		$this->assertSame('admin', $entries['menu']['permission'] ?? null);
		$this->assertSame('settings', $entries['menu']['section'] ?? null);
		$this->assertSame('admin', $entries['page']['permission'] ?? null);
	}//end testIntegrationsEntryIsAdminOnly()

	/**
	 * Scenario: Admin users land on the shared integration UI (no dossiq-side admin component).
	 *
	 * @return void
	 */
	public function testIntegrationsPageIsTheSharedIndexPageNotAComponentOfDossiq(): void {
		$page = self::integrationsEntries()['page'];

		$this->assertNotSame([], $page, 'the manifest has no Integrations page');
		$this->assertSame('index', $page['type'] ?? null);
		$this->assertArrayNotHasKey('component', $page);
		$this->assertSame('integriq', $page['requiresApp']['id'] ?? null);
	}//end testIntegrationsPageIsTheSharedIndexPageNotAComponentOfDossiq()
}//end class
