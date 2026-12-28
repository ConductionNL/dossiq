<?php

/**
 * CaseDefinitionExportService package-naming and first-export tests.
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseDefinitionExportService;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use ZipArchive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../Support/function-shadows.php';

/**
 * The slug a package is named after, and the manifest of a first export.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDefinitionExportService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinitionContents::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinitionExport::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class CaseDefinitionExportServiceCoverageTest extends TestCase {

	/**
	 * Archives written by the test, removed afterwards.
	 *
	 * @var string[]
	 */
	private array $paths = [];

	/**
	 * Remove the written archives.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->paths as $path) {
			@unlink($path);
		}
	}//end tearDown()

	/**
	 * Export the metadata component of a case type.
	 *
	 * @param array<string, mixed> $caseType The stored case type.
	 * @param string               $stored   The stored previous export version.
	 * @param IAppConfig|null      $config   The app config, when the test inspects it.
	 *
	 * @return array{path: string, filename: string}
	 */
	private function export(array $caseType, string $stored = '1.0', ?IAppConfig $config = null): array {
		if ($config === null) {
			$config = $this->createMock(originalClassName: IAppConfig::class);
			$config->method('getValueString')->willReturn($stored);
		}

		$store = $this->getMockBuilder(className: CaseTypeStore::class)
			->disableOriginalConstructor()
			->onlyMethods(methods: ['readCaseType', 'rowsOfType', 'rowId'])
			->getMock();
		$store->method('readCaseType')->willReturn($caseType);
		$store->method('rowsOfType')->willReturn([]);
		$store->method('rowId')->willReturn('');

		$service = new CaseDefinitionExportService(appConfig: $config, logger: new NullLogger(), caseTypes: $store);
		$package = $service->exportCaseDefinition(caseTypeId: 'ct-uuid', components: ['metadata']);
		$this->paths[] = $package['path'];

		return $package;
	}//end export()

	/**
	 * The manifest inside an exported package.
	 *
	 * @param string $path The archive.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(string $path): array {
		$zip = new ZipArchive();
		$zip->open(filename: $path);
		$manifest = json_decode(json: (string)$zip->getFromName(name: 'manifest.json'), associative: true);
		$zip->close();

		return $manifest;
	}//end manifest()

	/**
	 * The case type's own slug names the package.
	 *
	 * @return void
	 */
	public function testOwnSlugNamesThePackage(): void {
		$package = $this->export(caseType: ['slug' => ' bezwaar ', '@self' => ['slug' => 'other'], 'identifier' => 'ID']);

		$this->assertSame(expected: 'case-definition-bezwaar-v1.1.zip', actual: $package['filename']);
	}//end testOwnSlugNamesThePackage()

	/**
	 * Without its own slug the store's slug wins over the identifier.
	 *
	 * @return void
	 */
	public function testStoreSlugWinsOverIdentifier(): void {
		$package = $this->export(caseType: ['@self' => ['slug' => 'store-slug'], 'identifier' => 'ID']);

		$this->assertSame(expected: 'case-definition-store-slug-v1.1.zip', actual: $package['filename']);
	}//end testStoreSlugWinsOverIdentifier()

	/**
	 * Without any slug the identifier names the package, and without that the id.
	 *
	 * @return void
	 */
	public function testIdentifierThenIdNameThePackage(): void {
		$this->assertSame(
			expected: 'case-definition-ZT-01-v1.1.zip',
			actual: $this->export(caseType: ['@self' => ['slug' => ''], 'identifier' => 'ZT-01'])['filename']
		);
		$this->assertSame(
			expected: 'case-definition-ct-uuid-v1.1.zip',
			actual: $this->export(caseType: ['title' => 'Bezwaar', '@self' => 'not-a-list'])['filename']
		);
	}//end testIdentifierThenIdNameThePackage()

	/**
	 * A first export records its version and has no previous version.
	 *
	 * @return void
	 */
	public function testFirstExportHasNoPreviousVersion(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$config->expects($this->once())->method('setValueString')->with('dossiq', 'export_version_ct-uuid', '0.1');

		$package  = $this->export(caseType: ['slug' => 'bezwaar'], config: $config);
		$manifest = $this->manifest(path: $package['path']);

		$this->assertSame(expected: '0.1', actual: $manifest['version']);
		$this->assertNull(actual: $manifest['previousVersion']);
	}//end testFirstExportHasNoPreviousVersion()

	/**
	 * No temporary file, or one the archive cannot be written to, fails the export by name.
	 *
	 * @return void
	 */
	public function testAnArchiveThatCannotBeWrittenFailsTheExport(): void {
		$caseType = ['slug' => 'bezwaar'];
		$failures = [];
		foreach ([static fn (string $dir, string $prefix): false => false, static fn (string $dir, string $prefix): string => $dir] as $tempnam) {
			try {
				FunctionShadow::with('tempnam', $tempnam, fn (): array => $this->export(caseType: $caseType));
				$failures[] = 'exported';
			} catch (RuntimeException $e) {
				$failures[] = $e->getMessage();
			}
		}

		$this->assertSame('Failed to create temporary file for export', $failures[0]);
		$this->assertStringStartsWith('Failed to create ZIP archive: error code ', $failures[1]);
		$this->assertSame([], $this->paths);
	}//end testAnArchiveThatCannotBeWrittenFailsTheExport()
}//end class
