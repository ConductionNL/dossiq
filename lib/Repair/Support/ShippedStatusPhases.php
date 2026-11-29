<?php

/**
 * The phase the shipped register gives each status type.
 *
 * The register file with its fragments merged in, as the import reads it, so
 * a fragment's status type counts as much as the register file's own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;

/**
 * Reads the shipped status phases by slug. Reads no store.
 *
 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
 */
class ShippedStatusPhases {

	/**
	 * Constructor.
	 *
	 * @param string $registerFile The shipped register file; '' for the app's own.
	 * @param string $fragmentDir  The shipped register fragments; '' for the app's own.
	 */
	public function __construct(
		private readonly string $registerFile = '',
		private readonly string $fragmentDir = '',
	) {
	}//end __construct()

	/**
	 * The phase (a translatable text) of each shipped status type that names one, by its slug.
	 *
	 * @return array<string, mixed> The phase by slug; empty when the register cannot be read.
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-an-existing-install-gets-the-shipped-phases
	 */
	public function bySlug(): array {
		$settings = dirname(__DIR__, 2) . '/Settings';
		$file = $this->registerFile;
		if ($file === '') {
			$file = $settings . '/dossiq_register.json';
		}

		$dir = $this->fragmentDir;
		if ($dir === '') {
			$dir = $settings . '/register.d';
		}

		if (file_exists($file) === false) {
			return [];
		}

		$base = json_decode((string)file_get_contents($file), true);
		if (is_array($base) === false) {
			return [];
		}

		[$config] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $dir);

		$phases = [];
		foreach ((array)($config['components']['objects'] ?? []) as $row) {
			if (is_array($row) === false || ($row['@self']['schema'] ?? '') !== 'statusType') {
				continue;
			}

			$slug = (string)($row['@self']['slug'] ?? '');
			if ($slug !== '' && empty($row['phase']) === false) {
				$phases[$slug] = $row['phase'];
			}
		}

		return $phases;
	}//end bySlug()
}//end class
