<?php

/**
 * Dossiq ZgwMappingVersions.
 *
 * Which default ZGW mapping files changed version since this instance last imported them.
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
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;

/**
 * Remembers the version of each mapping file this instance imported, and names the files whose version moved.
 *
 * A category with no remembered version is a baseline, not a change: an instance that already holds its
 * mappings (written before the files carried a version, or by `loadMissingMappings()` on this very run)
 * keeps them as they are, operator edits included. Only a version that differs from the remembered one
 * asks for a re-import.
 *
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
final class ZgwMappingVersions {
	/**
	 * The app setting that holds the imported version by category, as JSON.
	 */
	public const SETTING = 'zgw_default_mapping_versions';

	/**
	 * Construct the version check.
	 *
	 * @param SettingsServiceInterface $settings The settings the imported versions are kept in.
	 * @param ZgwMappingFiles          $files    The mapping files.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settings,
		private readonly ZgwMappingFiles $files,
	) {
	}//end __construct()

	/**
	 * The categories whose file version differs from the version this instance imported.
	 *
	 * @return list<string> The categories to re-import.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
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
	 * Remember the current version of every file as imported.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function record(): void {
		$this->settings->setConfigValue(key: self::SETTING, value: (string)json_encode($this->files->versions()));
	}//end record()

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
