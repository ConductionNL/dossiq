<?php

/**
 * Dossiq ZgwDefaultMappings.
 *
 * The default ZGW mappings for a register, and the re-import of a mapping file whose version moved.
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

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;

/**
 * Builds the default mappings from the files in lib/Settings/zgw_mappings/ and keeps installed ones in step with them.
 *
 * The version of each file this instance imported is kept in the app setting SETTING. A category with no
 * remembered version is a baseline, not a change: an instance that already holds its mappings (written
 * before the files carried a version, or by the repair step's missing-mapping load on this very run) keeps
 * them as they are, operator edits included. Only a version that differs from the remembered one asks
 * for a re-import, which replaces the stored mapping of each resource of that file by resource key.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class ZgwDefaultMappings {
	/**
	 * The app setting that holds the imported version by category, as JSON.
	 */
	public const SETTING = 'zgw_default_mapping_versions';

	/**
	 * The mapping files.
	 *
	 * @var ZgwMappingFiles
	 */
	private readonly ZgwMappingFiles $files;

	/**
	 * Construct the defaults.
	 *
	 * @param SettingsServiceInterface $settings The settings: the source schemas and the imported versions.
	 * @param ZgwMappingFiles|null     $files    The mapping files; null for the shipped ones.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settings,
		?ZgwMappingFiles $files = null,
	) {
		$this->files = ($files ?? new ZgwMappingFiles());
	}//end __construct()

	/**
	 * Every default mapping for a register, by resource key, each sourced one pointed at its configured schema.
	 *
	 * @param string $registerId The Dossiq register ID
	 *
	 * @return array<string, array<string, mixed>> Mapping configurations keyed by resource key
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function forRegister(string $registerId): array {
		$settings = $this->settings->getSettings();
		$mappings = [];
		foreach ($this->files->byResource() as $resourceKey => $entry) {
			$mappings[$resourceKey] = $entry['mapping'];
			if ($entry['schemaSetting'] !== null) {
				$mappings[$resourceKey] = [
					'zgwResource' => $entry['mapping']['zgwResource'],
					'zgwApiVersion' => '1',
					'sourceRegister' => $registerId,
					'sourceSchema' => ($settings[$entry['schemaSetting']] ?? ''),
					'enabled' => true,
					'propertyMapping' => (DefaultMappingTables::RECORD_IDENTITY + $entry['mapping']['propertyMapping']),
				] + $entry['mapping'];
			}
		}

		return $mappings;
	}//end forRegister()

	/**
	 * Write the defaults of every file whose version changed, then remember every file's current version.
	 *
	 * @param ZgwMappingServiceInterface          $store    The stored mappings.
	 * @param array<string, array<string, mixed>> $defaults The defaults by resource key.
	 *
	 * @return array<string, int> How many mappings each re-imported category wrote.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function reimportChanged(ZgwMappingServiceInterface $store, array $defaults): array {
		$written = [];
		foreach ($this->changed() as $category) {
			$keys = array_intersect($this->files->resourceKeysOf(category: $category), array_keys($defaults));
			foreach ($keys as $resourceKey) {
				$store->saveMapping(resourceKey: $resourceKey, config: $defaults[$resourceKey]);
			}

			$written[$category] = count($keys);
		}

		$this->settings->setConfigValue(key: self::SETTING, value: (string)json_encode($this->files->versions()));

		return $written;
	}//end reimportChanged()

	/**
	 * The categories whose file version differs from the version this instance imported.
	 *
	 * @return list<string> The categories to re-import.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function changed(): array {
		$imported = $this->imported();
		$changed  = [];
		foreach ($this->files->versions() as $category => $version) {
			if (isset($imported[$category]) === true && $imported[$category] !== $version) {
				$changed[] = $category;
			}
		}

		return $changed;
	}//end changed()

	/**
	 * The imported version by category, none when nothing was recorded or the value is unreadable.
	 *
	 * @return array<string, int> The versions.
	 */
	private function imported(): array {
		$decoded = json_decode($this->settings->getConfigValue(key: self::SETTING, default: ''), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_filter($decoded, static fn ($version): bool => is_int($version));
	}//end imported()
}//end class
