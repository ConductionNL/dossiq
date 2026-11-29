<?php

/**
 * The installed version of every shipped set, read from the ledger once.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Starter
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
 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Starter;

/**
 * The highest recorded version per set, for one request.
 *
 * The package catalogue asks for every package in turn, and a page's setup
 * status asks for the catalogue more than once. The first ask reads the whole
 * ledger and answers every set from it, a set without a row included. A read
 * that fails or fills its page may be incomplete, so each set then reads its
 * own rows, as before. {@see self::forget()} drops everything: a ledger write
 * is the only way the ledger changes.
 */
class InstalledSetVersions {

	/**
	 * The page size of the one read that answers every set.
	 *
	 * @var int
	 */
	public const READ_LIMIT = 5000;

	/**
	 * The highest version per set read so far.
	 *
	 * @var array<string, string>
	 */
	private array $versions = [];

	/**
	 * Whether {@see self::$versions} holds every set the ledger records.
	 *
	 * @var bool
	 */
	private bool $complete = false;

	/**
	 * The installed version of one set: '' when nothing from it is recorded.
	 *
	 * @param StarterStore $store     The store.
	 * @param string       $ledgerKey The app config key naming the ledger schema.
	 * @param string       $set       The set name.
	 *
	 * @return string The version.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 */
	public function versionOf(StarterStore $store, string $ledgerKey, string $set): string {
		if (array_key_exists($set, $this->versions) === true) {
			return $this->versions[$set];
		}

		if ($this->complete === false && $this->versions === []) {
			$this->readAll(store: $store, ledgerKey: $ledgerKey);
		}

		if ($this->complete === true) {
			return ($this->versions[$set] ?? '');
		}

		$rows = ($store->rows(configKey: $ledgerKey, filters: ['set' => $set]) ?? []);
		$this->versions[$set] = ($this->highestPerSet(rows: $rows)[$set] ?? '');

		return $this->versions[$set];
	}//end versionOf()

	/**
	 * Drop every version read, so the next ask reads the ledger again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 */
	public function forget(): void {
		$this->versions = [];
		$this->complete = false;
	}//end forget()

	/**
	 * Read the whole ledger once and record the highest version of every set
	 * in it; a read that fails or fills its page records nothing.
	 *
	 * @param StarterStore $store     The store.
	 * @param string       $ledgerKey The app config key naming the ledger schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 */
	private function readAll(StarterStore $store, string $ledgerKey): void {
		$rows = $store->rows(configKey: $ledgerKey, filters: ['_limit' => self::READ_LIMIT]);
		if ($rows === null || count($rows) >= self::READ_LIMIT) {
			return;
		}

		$this->versions = $this->highestPerSet(rows: $rows);
		$this->complete = true;
	}//end readAll()

	/**
	 * The highest `setVersion` per set among ledger rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The ledger rows.
	 *
	 * @return array<string, string> The version per set name.
	 *
	 * @spec openspec/changes/case-definition-packages/specs/case-types/spec.md
	 */
	private function highestPerSet(array $rows): array {
		$versions = [];
		foreach ($rows as $row) {
			$set = (string)($row['set'] ?? '');
			$version = (string)($row['setVersion'] ?? '');
			if ($set === '') {
				continue;
			}

			if (array_key_exists($set, $versions) === false || version_compare($version, $versions[$set], '>') === true) {
				$versions[$set] = $version;
			}
		}

		return $versions;
	}//end highestPerSet()
}//end class
