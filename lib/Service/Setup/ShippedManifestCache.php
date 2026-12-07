<?php

/**
 * What a reader makes of a shipped JSON file, kept once per version of that file.
 *
 * A shipped file only changes with an app update, so a result derived from
 * it can be kept until the file on disk changes. The key carries the file's
 * modification time and size, so an updated file is read afresh.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Setup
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
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Setup;

use OCP\ICache;

/**
 * Keeps results derived from one shipped JSON file, keyed by the file's version on disk.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */
class ShippedManifestCache {

	/**
	 * How long a kept result stays, in seconds.
	 *
	 * The key already changes with the file, so this only bounds how long an
	 * entry nobody asks for again stays in the cache.
	 */
	private const TTL = 86400;

	/**
	 * Constructor.
	 *
	 * @param string      $path  The shipped JSON file.
	 * @param ICache|null $cache Where results are kept; null derives every time.
	 */
	public function __construct(
		private readonly string $path,
		private readonly ?ICache $cache,
	) {
	}//end __construct()

	/**
	 * What one reader makes of the file, derived once per version of the file.
	 *
	 * @param string   $name   The name the result is kept under.
	 * @param callable $reader Takes the decoded file, returns the result.
	 *
	 * @return array<int|string, mixed> The result.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function derive(string $name, callable $reader): array {
		$key = $this->key(name: $name);
		if ($this->cache !== null && $key !== '') {
			$cached = $this->cache->get($key);
			if (is_array($cached) === true) {
				return $cached;
			}
		}

		$result = $reader(self::decode(path: $this->path));
		if ($this->cache !== null && $key !== '') {
			$this->cache->set($key, $result, self::TTL);
		}

		return $result;
	}//end derive()

	/**
	 * The key of the file as it is on disk now, or '' when it cannot be read.
	 *
	 * @param string $name What is kept under the key.
	 *
	 * @return string The key.
	 */
	private function key(string $name): string {
		if (is_file($this->path) === false) {
			return '';
		}

		$modified = filemtime($this->path);
		$size = filesize($this->path);
		if ($modified === false || $size === false) {
			return '';
		}

		return $name . '-' . $modified . '-' . $size;
	}//end key()

	/**
	 * A shipped JSON file, decoded.
	 *
	 * @param string $path The file.
	 *
	 * @return array<string, mixed> Its content, empty when it is missing, unreadable or not an object.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public static function decode(string $path): array {
		if (is_file($path) === false) {
			return [];
		}

		$raw = file_get_contents($path);
		if ($raw === false) {
			return [];
		}

		$parsed = json_decode($raw, true);
		if (is_array($parsed) === false) {
			return [];
		}

		return $parsed;
	}//end decode()
}//end class
