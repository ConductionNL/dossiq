<?php

/**
 * Tests for reading the default ZGW mappings from their configuration files.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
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

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Repair\Support\DefaultMappingTables;
use OCA\Dossiq\Repair\Support\ZgwMappingFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The four shipped files, and what a broken or incomplete file does.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\ZgwMappingFiles::class)]
class ZgwMappingFilesTest extends TestCase {

	/**
	 * Directories the test wrote, removed afterwards.
	 *
	 * @var list<string>
	 */
	private array $dirs = [];

	/**
	 * Remove the directories the test wrote.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->dirs as $dir) {
			foreach ((array)glob($dir.'/*') as $file) {
				unlink((string)$file);
			}

			rmdir($dir);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Every resource of SCHEMA_SETTINGS sits in exactly one shipped file, and no file holds another.
	 *
	 * @return void
	 */
	public function testEveryResourceSitsInExactlyOneFile(): void {
		$files = new ZgwMappingFiles();
		$keys  = array_merge(
			array_keys($files->loadZaakMappings()),
			array_keys($files->loadDocumentMappings()),
			array_keys($files->loadBesluitMappings()),
			array_keys($files->loadCatalogiMappings())
		);

		sort($keys);
		$expected = array_keys(DefaultMappingTables::SCHEMA_SETTINGS);
		sort($expected);
		$this->assertSame(expected: $expected, actual: $keys);
	}//end testEveryResourceSitsInExactlyOneFile()

	/**
	 * Each category holds its own resources, every mapping names its ZGW resource, and every file is version 1.
	 *
	 * @return void
	 */
	public function testEachCategoryHoldsItsOwnResources(): void {
		$files = new ZgwMappingFiles();

		$this->assertSame(expected: ['decision', 'besluitinformatieobject'], actual: $files->resourceKeysOf(category: 'besluit'));
		$this->assertContains(needle: 'zaak', haystack: $files->resourceKeysOf(category: 'zaak'));
		$this->assertContains(needle: 'zaaktypeinformatieobjecttype', haystack: $files->resourceKeysOf(category: 'catalogi'));
		$this->assertContains(needle: 'enkelvoudiginformatieobject', haystack: $files->resourceKeysOf(category: 'documents'));
		$this->assertSame(expected: ['zaak' => 1, 'documents' => 1, 'besluit' => 1, 'catalogi' => 1], actual: $files->versions());
		foreach ($files->byResource() as $resourceKey => $entry) {
			$this->assertIsString(actual: ($entry['mapping']['zgwResource'] ?? null), message: $resourceKey);
		}
	}//end testEachCategoryHoldsItsOwnResources()

	/**
	 * The resources come out in SCHEMA_SETTINGS order, each with its own schema setting.
	 *
	 * @return void
	 */
	public function testByResourceKeepsTheOrderAndTheSchemaSetting(): void {
		$entries = (new ZgwMappingFiles())->byResource();

		$this->assertSame(expected: array_keys(DefaultMappingTables::SCHEMA_SETTINGS), actual: array_keys($entries));
		$this->assertSame(expected: 'case_schema', actual: $entries['zaak']['schemaSetting']);
		$this->assertNull(actual: $entries['applicatie']['schemaSetting']);
		$this->assertSame(expected: 'zaak', actual: $entries['zaak']['mapping']['zgwResource']);
	}//end testByResourceKeepsTheOrderAndTheSchemaSetting()

	/**
	 * A resource no file holds is refused by name.
	 *
	 * @return void
	 */
	public function testAResourceNoFileHoldsIsRefused(): void {
		$dir = $this->directory(files: ['zaak' => ['zaak' => ['zgwResource' => 'zaak']]]);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: "No default ZGW mapping file holds the resource 'catalogus'.");
		(new ZgwMappingFiles(directory: $dir))->byResource();
	}//end testAResourceNoFileHoldsIsRefused()

	/**
	 * A file without a version, or that is not JSON, or that is missing, is refused.
	 *
	 * @return void
	 */
	public function testAFileWithoutAVersionIsRefused(): void {
		$dir = $this->directory(files: []);
		file_put_contents($dir.'/zaak_mappings.json', '{"mappings": {}}');
		file_put_contents($dir.'/besluit_mappings.json', 'not json');
		unlink($dir.'/catalogi_mappings.json');

		$refused = [];
		foreach (['loadZaakMappings', 'loadBesluitMappings', 'loadCatalogiMappings'] as $method) {
			try {
				(new ZgwMappingFiles(directory: $dir))->$method();
			} catch (RuntimeException $e) {
				$refused[$method] = str_contains($e->getMessage(), 'has no version and mappings');
			}
		}

		$this->assertSame(expected: ['loadZaakMappings' => true, 'loadBesluitMappings' => true, 'loadCatalogiMappings' => true], actual: $refused);
	}//end testAFileWithoutAVersionIsRefused()

	/**
	 * A directory of mapping files, one per category given.
	 *
	 * @param array<string, array<string, mixed>> $files The mappings by category.
	 *
	 * @return string The directory.
	 */
	private function directory(array $files): string {
		$dir = sys_get_temp_dir().'/zgw-mapping-files-'.bin2hex(random_bytes(6));
		mkdir($dir);
		$this->dirs[] = $dir;
		foreach (ZgwMappingFiles::FILES as $category => $name) {
			$mappings = ($files[$category] ?? []);
			file_put_contents($dir.'/'.$name, (string)json_encode(['version' => 1, 'mappings' => (object)$mappings]));
		}

		return $dir;
	}//end directory()
}//end class
