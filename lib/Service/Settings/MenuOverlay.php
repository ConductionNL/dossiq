<?php

/**
 * The instance's own overlay on the structure profile.
 *
 * A structure profile (`src/menu-layout.simple.json`, `src/menu-layout.json`)
 * is the same for every instance. An instance that tells a different story,
 * a registration office where the cases are one register and the parties are
 * companies, renames a caption, lifts a definitions page into the main list
 * or narrows a list page, without a code change. It stores that as one JSON
 * object under `menu_overlay`, shaped like a profile file, and the frontend
 * applies it over the profile it picked (`withProfileOverlay` in
 * `src/utils/structureProfile.js`).
 *
 * The value is configuration, written by an administrator or by an example
 * set's `appConfig`. Anything that is not a JSON object reads as no overlay,
 * and keys a profile file has no word for are dropped, so a typing mistake
 * leaves the app as it ships.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Settings;

/**
 * The overlay setting: its key and how a stored value reads.
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
 */
class MenuOverlay {

	/**
	 * The appconfig key, and the initial-state key the frontend reads.
	 *
	 * @var string
	 */
	public const KEY = 'menu_overlay';

	/**
	 * The profile-file keys an overlay may set, and the JSON type of each.
	 *
	 * @var array<string, string>
	 */
	public const KEYS = [
		'menu'                => 'list',
		'removals'            => 'list',
		'settingsSection'     => 'list',
		'integrationsSection' => 'list',
		'pages'               => 'list',
		'relocations'         => 'object',
		'nav'                 => 'object',
	];

	/**
	 * The overlay a stored value stands for.
	 *
	 * @param string $stored The stored appconfig value.
	 *
	 * @return array<string, mixed> The known keys with a value of the right type; empty without an overlay.
	 *
	 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
	 */
	public function decode(string $stored): array {
		if (trim($stored) === '') {
			return [];
		}

		$decoded = json_decode($stored, true);
		if (is_array($decoded) === false || array_is_list($decoded) === true) {
			return [];
		}

		$overlay = [];
		foreach (array_keys(self::KEYS) as $key) {
			if ($this->isKnownPart(key: $key, part: ($decoded[$key] ?? null)) === true) {
				$overlay[$key] = $decoded[$key];
			}
		}

		return $overlay;
	}//end decode()

	/**
	 * Whether a decoded part is an array of the shape its key stands for (an empty array fits either).
	 *
	 * @param string $key  The overlay key.
	 * @param mixed  $part The decoded value under it.
	 *
	 * @return bool True when the part is kept.
	 */
	private function isKnownPart(string $key, mixed $part): bool {
		if (is_array($part) === false) {
			return false;
		}

		return $part === [] || array_is_list($part) === (self::KEYS[$key] === 'list');
	}//end isKnownPart()
}//end class
