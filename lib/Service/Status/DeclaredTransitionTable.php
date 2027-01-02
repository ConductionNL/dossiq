<?php

/**
 * Declared transition table.
 *
 * Reads a from-to status table that a package declares on its case type, so
 * a status machine is configuration and the code that asks "may this move
 * happen" stays generic.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Status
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

namespace OCA\Dossiq\Service\Status;

use RuntimeException;

/**
 * A from-to status table read from a package's case type.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
final class DeclaredTransitionTable {

	/**
	 * Where the shipped packages live.
	 *
	 * @var string
	 */
	public const PACKAGES_DIRECTORY = __DIR__ . '/../../Settings/packages';

	/**
	 * The loaded table, read on first use.
	 *
	 * @var array<string, array<int, string>>|null
	 */
	private ?array $table = null;

	/**
	 * Constructor.
	 *
	 * @param string $package   The package id.
	 * @param string $key       The case type key that holds the table.
	 * @param string $directory Where the packages live.
	 */
	public function __construct(
		private readonly string $package,
		private readonly string $key,
		private readonly string $directory = self::PACKAGES_DIRECTORY,
	) {
	}//end __construct()

	/**
	 * The table the package declares under the key, read once.
	 *
	 * @return array<string, array<int, string>> The moves, from status to the statuses it may move to.
	 *
	 * @throws RuntimeException When the package is missing or declares no such table.
	 */
	private function table(): array {
		if ($this->table === null) {
			$declared = ($this->caseType()[$this->key] ?? null);
			if (is_array($declared) === false || $declared === []) {
				throw new RuntimeException('The ' . $this->package . ' package declares no ' . $this->key . ' table.');
			}

			$this->table = array_map(static fn($moves): array => array_values((array)$moves), $declared);
		}

		return $this->table;
	}//end table()

	/**
	 * The case type the package ships.
	 *
	 * @return array<string, mixed> The case type block.
	 *
	 * @throws RuntimeException When the package is missing.
	 */
	private function caseType(): array {
		$file = $this->directory . '/' . basename($this->package) . '/case-type.json';
		if (is_file($file) === false) {
			throw new RuntimeException('There is no ' . $this->package . ' package.');
		}

		return (array)(json_decode((string)file_get_contents($file), true)['caseType'] ?? []);
	}//end caseType()

	/**
	 * Every status the table names as a source.
	 *
	 * @return array<int, string> The statuses.
	 *
	 * @throws RuntimeException When the package is missing or declares no such table.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function statuses(): array {
		return array_keys($this->table());
	}//end statuses()

	/**
	 * Whether the table lists a status.
	 *
	 * @param string $status The status.
	 *
	 * @return bool True when the status is a source in the table.
	 *
	 * @throws RuntimeException When the package is missing or declares no such table.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function knows(string $status): bool {
		return array_key_exists($status, $this->table());
	}//end knows()

	/**
	 * Whether a move is allowed.
	 *
	 * @param string $from Current status.
	 * @param string $to   Target status.
	 *
	 * @return bool True when the table lists the move.
	 *
	 * @throws RuntimeException When the package is missing or declares no such table.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function allows(string $from, string $to): bool {
		return in_array($to, ($this->table()[$from] ?? []), true);
	}//end allows()
}//end class
