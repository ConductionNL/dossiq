<?php

/**
 * Dossiq ZgwMappingFiles.
 *
 * Reads the default ZGW mappings from their configuration files in lib/Settings/zgw_mappings/.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use RuntimeException;

/**
 * The default ZGW mappings, one configuration file per mapping category.
 *
 * Each file is `{"version": <int>, "mappings": {<resource key>: <mapping>}}`.
 * Which setting names a resource's source schema, and the order the resources
 * are written in, stay in {@see DefaultMappingTables::SCHEMA_SETTINGS}.
 * A file is read once per process.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class ZgwMappingFiles {
	/**
	 * The mapping categories and the file each one is read from.
	 *
	 * @var array<string, string>
	 */
	public const FILES = [
		'zaak' => 'zaak_mappings.json',
		'documents' => 'documents_mappings.json',
		'besluit' => 'besluit_mappings.json',
		'catalogi' => 'catalogi_mappings.json',
	];

	/**
	 * The decoded files, by file name, for this process.
	 *
	 * @var array<string, array{version: int, mappings: array<string, array<string, mixed>>}>
	 */
	private static array $decoded = [];

	/**
	 * Construct the reader.
	 *
	 * @param string|null $directory The directory the files sit in; null for lib/Settings/zgw_mappings.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?string $directory = null,
	) {
	}//end __construct()

	/**
	 * The default mappings of a case and what it records.
	 *
	 * @return array<string, array<string, mixed>> The mappings by resource key.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function loadZaakMappings(): array {
		return $this->read(category: 'zaak')['mappings'];
	}//end loadZaakMappings()

	/**
	 * The default mappings of the document resources, and the consumer and notification ones.
	 *
	 * @return array<string, array<string, mixed>> The mappings by resource key.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function loadDocumentMappings(): array {
		return $this->read(category: 'documents')['mappings'];
	}//end loadDocumentMappings()

	/**
	 * The default mappings of a decision and its documents.
	 *
	 * @return array<string, array<string, mixed>> The mappings by resource key.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function loadBesluitMappings(): array {
		return $this->read(category: 'besluit')['mappings'];
	}//end loadBesluitMappings()

	/**
	 * The default mappings of the catalogue resources: the catalogue and its types.
	 *
	 * @return array<string, array<string, mixed>> The mappings by resource key.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function loadCatalogiMappings(): array {
		return $this->read(category: 'catalogi')['mappings'];
	}//end loadCatalogiMappings()

	/**
	 * The version of each category's file.
	 *
	 * @return array<string, int> The version by category.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function versions(): array {
		$versions = [];
		foreach (array_keys(self::FILES) as $category) {
			$versions[$category] = $this->read(category: $category)['version'];
		}

		return $versions;
	}//end versions()

	/**
	 * The resource keys of one category's file.
	 *
	 * @param string $category A key of FILES.
	 *
	 * @return list<string> The resource keys.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function resourceKeysOf(string $category): array {
		return array_keys($this->read(category: $category)['mappings']);
	}//end resourceKeysOf()

	/**
	 * Every default mapping with the setting that names its source schema, in the order they are written.
	 *
	 * @return array<string, array{schemaSetting: string|null, mapping: array<string, mixed>}> By resource key.
	 *
	 * @throws RuntimeException When a resource has no mapping in any file.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function byResource(): array {
		$mappings = array_merge(
			$this->loadCatalogiMappings(),
			$this->loadZaakMappings(),
			$this->loadBesluitMappings(),
			$this->loadDocumentMappings()
		);

		$entries = [];
		foreach (DefaultMappingTables::SCHEMA_SETTINGS as $resourceKey => $schemaSetting) {
			if (isset($mappings[$resourceKey]) === false) {
				throw new RuntimeException("No default ZGW mapping file holds the resource '{$resourceKey}'.");
			}

			$entries[$resourceKey] = ['schemaSetting' => $schemaSetting, 'mapping' => $mappings[$resourceKey]];
		}

		return $entries;
	}//end byResource()

	/**
	 * One category's file, decoded and checked.
	 *
	 * @param string $category A key of FILES.
	 *
	 * @return array{version: int, mappings: array<string, array<string, mixed>>} The decoded file.
	 *
	 * @throws RuntimeException When the file is missing or not a versioned mapping file.
	 */
	private function read(string $category): array {
		$path = ($this->directory ?? __DIR__ . '/../../Settings/zgw_mappings') . '/' . self::FILES[$category];
		if (isset(self::$decoded[$path]) === true) {
			return self::$decoded[$path];
		}

		$data = null;
		if (is_readable($path) === true) {
			$data = json_decode((string)file_get_contents($path), true);
		}

		if (is_array($data) === false || is_int($data['version'] ?? null) === false || is_array($data['mappings'] ?? null) === false) {
			throw new RuntimeException("The ZGW mapping file {$path} is missing or has no version and mappings.");
		}

		self::$decoded[$path] = ['version' => $data['version'], 'mappings' => $data['mappings']];

		return self::$decoded[$path];
	}//end read()
}//end class
