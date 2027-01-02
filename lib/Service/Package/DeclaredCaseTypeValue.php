<?php

/**
 * Declared case type value.
 *
 * Reads one key of the case type a package ships, so the readers of declared
 * tables, formats and numbers share one way to open a package.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Package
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Package;

use RuntimeException;

/**
 * One key of a package's case type.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
final class DeclaredCaseTypeValue {

	/**
	 * Constructor.
	 *
	 * @param string $directory Where the packages live.
	 */
	public function __construct(private readonly string $directory) {
	}//end __construct()

	/**
	 * The value a package declares under a case type key.
	 *
	 * @param string $package   The package id.
	 * @param string $key       The case type key.
	 *
	 * @return mixed The declared value, null when the key is absent.
	 *
	 * @throws RuntimeException When the package is missing.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function read(string $package, string $key): mixed {
		$file = $this->directory . '/' . basename($package) . '/case-type.json';
		if (is_file($file) === false) {
			throw new RuntimeException('There is no ' . $package . ' package.');
		}

		return ((array)(json_decode((string)file_get_contents($file), true)['caseType'] ?? []))[$key] ?? null;
	}//end read()
}//end class
