<?php

/**
 * Package declarations.
 *
 * The one place a service asks a package for what it declares: a status table
 * or a number format. A service that needs several declarations depends on
 * this class instead of on each reader.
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

use OCA\Dossiq\Service\Numbering\DeclaredNumberFormat;
use OCA\Dossiq\Service\Status\DeclaredTransitionTable;
use RuntimeException;

/**
 * What one package declares on its case type.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
final class PackageDeclarations {

	/**
	 * Constructor.
	 *
	 * @param string $package   The package id.
	 * @param string $directory Where the packages live.
	 */
	public function __construct(
		private readonly string $package,
		private readonly string $directory = DeclaredTransitionTable::PACKAGES_DIRECTORY,
	) {
	}//end __construct()

	/**
	 * The status table the package declares under a key.
	 *
	 * @param string $key The case type key that holds the table.
	 *
	 * @return DeclaredTransitionTable The table.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function transitions(string $key): DeclaredTransitionTable {
		return new DeclaredTransitionTable(package: $this->package, key: $key, directory: $this->directory);
	}//end transitions()

	/**
	 * A positive whole number the package declares on its case type.
	 *
	 * @param string $key The case type key that holds the number.
	 *
	 * @return int The number.
	 *
	 * @throws RuntimeException When the package is missing or declares no such number.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function wholeNumber(string $key): int {
		$file = $this->directory . '/' . basename($this->package) . '/case-type.json';
		if (is_file($file) === false) {
			throw new RuntimeException('There is no ' . $this->package . ' package.');
		}

		$declared = ((array)(json_decode((string)file_get_contents($file), true)['caseType'] ?? []))[$key] ?? null;
		if (is_int($declared) === false || $declared < 1) {
			throw new RuntimeException('The ' . $this->package . ' package declares no ' . $key . ' number.');
		}

		return $declared;
	}//end wholeNumber()

	/**
	 * The number format the package declares under a key.
	 *
	 * @param string $key The case type key that holds the format.
	 *
	 * @return DeclaredNumberFormat The format.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function numberFormat(string $key): DeclaredNumberFormat {
		return new DeclaredNumberFormat(package: $this->package, key: $key, directory: $this->directory);
	}//end numberFormat()
}//end class
