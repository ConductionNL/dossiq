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
		$config = $this->mergedRegister();
		if ($config === null) {
			return [];
		}

		$phases = [];
		foreach ((array)($config['components']['objects'] ?? []) as $row) {
			$found = self::phaseOf(row: $row);
			if ($found !== null) {
				$phases[$found[0]] = $found[1];
			}
		}

		return $phases;
	}//end bySlug()

	/**
	 * Whether a register object is a status type.
	 *
	 * @param mixed $row The register object.
	 *
	 * @return bool True for a status type.
	 */
	private static function isStatusType(mixed $row): bool {
		return is_array($row) === true && ($row['@self']['schema'] ?? '') === 'statusType';
	}//end isStatusType()

	/**
	 * The slug and the phase of a status type, or null when it is no status type, has no slug or names no phase.
	 *
	 * @param mixed $row The register object.
	 *
	 * @return array{0: string, 1: mixed}|null The slug and the phase.
	 */
	private static function phaseOf(mixed $row): ?array {
		if (self::isStatusType(row: $row) === false) {
			return null;
		}

		$slug = (string)($row['@self']['slug'] ?? '');

		if ($slug === '' || empty($row['phase']) === true) {
			return null;
		}

		return [$slug, $row['phase']];
	}//end phaseOf()

	/**
	 * The shipped register with its fragments merged in, or null when it cannot be read.
	 *
	 * @return array<string, mixed>|null The register, null when its file is missing or is not JSON.
	 */
	private function mergedRegister(): ?array {
		[$file, $dir] = $this->registerPaths();
		if (file_exists($file) === false) {
			return null;
		}

		$base = json_decode((string)file_get_contents($file), true);
		if (is_array($base) === false) {
			return null;
		}

		[$config] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $dir);

		return $config;
	}//end mergedRegister()

	/**
	 * Where the shipped register and its fragments are: the paths given, else the app's own.
	 *
	 * @return array{0: string, 1: string} The register file and the fragment directory.
	 */
	private function registerPaths(): array {
		$settings = dirname(__DIR__, 2) . '/Settings';

		$file = $this->registerFile;
		$dir  = $this->fragmentDir;

		return [
			self::orElse(value: $file, fallback: $settings . '/dossiq_register.json'),
			self::orElse(value: $dir, fallback: $settings . '/register.d'),
		];
	}//end registerPaths()

	/**
	 * A path, or its fallback when it is empty.
	 *
	 * @param string $value    The path given.
	 * @param string $fallback The path used when none is given.
	 *
	 * @return string The path.
	 */
	private static function orElse(string $value, string $fallback): string {
		if ($value === '') {
			return $fallback;
		}

		return $value;
	}//end orElse()
}//end class
