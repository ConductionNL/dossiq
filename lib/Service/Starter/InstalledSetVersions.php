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
 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Starter;

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;

/**
 * The highest recorded version per set, for one request.
 *
 * The package catalogue asks for every package in turn, and a page's setup
 * status asks for the catalogue more than once. The first ask reads the whole
 * ledger and answers every set from it, a set without a row included. A read
 * that fails or fills its page may be incomplete, so each set then reads its
 * own rows, as before. {@see self::forget()} drops everything: a ledger write
 * is the only way the ledger changes.
 *
 * A complete read is also kept in the distributed cache for {@see self::TTL}
 * seconds, so the next page load does not read the ledger again. It is kept
 * per reader, because the ledger is read with the reader's rights, and under a
 * generation token every ledger write replaces: a read that started before a
 * write lands under the old token and is never answered again.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-setup-status-remembers-the-installed-set-versions-across-requests
 */
class InstalledSetVersions {

	/**
	 * How long a complete read is kept across requests, in seconds; it bounds
	 * how long a ledger row changed outside dossiq goes unseen.
	 *
	 * @var int
	 */
	public const TTL = 300;

	/**
	 * The cache key of the generation token.
	 *
	 * @var string
	 */
	private const GENERATION_KEY = 'set-versions-generation';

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
	 * The distributed cache segment, or null when nothing is kept across requests.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor. Without a cache factory every request reads the ledger itself.
	 *
	 * @param ICacheFactory|null $cacheFactory The cache factory.
	 * @param IUserSession|null  $userSession  The session naming the reader.
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 */
	public function __construct(
		?ICacheFactory $cacheFactory = null,
		private readonly ?IUserSession $userSession = null,
	) {
		if ($cacheFactory !== null) {
			$this->cache = $cacheFactory->createDistributed(AppIdentity::APP_ID . '_starter');
		}
	}//end __construct()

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
			// The key is taken before the read: a write during the read moves
			// the generation, so what this read saw is kept where nobody asks.
			$key = $this->rememberedKey();
			$this->readRemembered(key: $key);
			if ($this->complete === false) {
				$this->readAll(store: $store, ledgerKey: $ledgerKey, key: $key);
			}
		}

		if ($this->complete === true) {
			return ($this->versions[$set] ?? '');
		}

		$rows = ($store->rows(configKey: $ledgerKey, filters: ['set' => $set]) ?? []);
		$this->versions[$set] = ($this->highestPerSet(rows: $rows)[$set] ?? '');

		return $this->versions[$set];
	}//end versionOf()

	/**
	 * Drop every version read, here and across requests, so the next ask reads
	 * the ledger again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 */
	public function forget(): void {
		$this->versions = [];
		$this->complete = false;
		$this->cache?->set(self::GENERATION_KEY, bin2hex(random_bytes(8)), self::TTL);
	}//end forget()

	/**
	 * Take a complete read an earlier request kept, when there is one.
	 *
	 * @param string|null $key The cache key, or null when nothing is kept across requests.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 */
	private function readRemembered(?string $key): void {
		if ($key === null) {
			return;
		}

		$kept = $this->cache?->get($key);
		if (is_array($kept) === false) {
			return;
		}

		$versions = [];
		foreach ($kept as $set => $version) {
			$versions[(string)$set] = (string)$version;
		}

		$this->versions = $versions;
		$this->complete = true;
	}//end readRemembered()

	/**
	 * Keep a complete read for the next requests of the same reader.
	 *
	 * @param string|null $key The cache key taken before the read, or null.
	 *
	 * @return void
	 */
	private function remember(?string $key): void {
		if ($key !== null) {
			$this->cache?->set($key, $this->versions, self::TTL);
		}
	}//end remember()

	/**
	 * The cache key of this reader's complete read under the current
	 * generation, or null when nothing is kept across requests.
	 *
	 * @return string|null The key.
	 */
	private function rememberedKey(): ?string {
		if ($this->cache === null) {
			return null;
		}

		$generation = $this->cache->get(self::GENERATION_KEY);
		if (is_string($generation) === false || $generation === '') {
			$generation = bin2hex(random_bytes(8));
			$this->cache->set(self::GENERATION_KEY, $generation, self::TTL);
		}

		$reader = (string)($this->userSession?->getUser()?->getUID() ?? '');

		return 'set-versions:' . $generation . ':' . md5($reader);
	}//end rememberedKey()

	/**
	 * Read the whole ledger once and record the highest version of every set
	 * in it; a read that fails or fills its page records nothing.
	 *
	 * @param StarterStore $store     The store.
	 * @param string       $ledgerKey The app config key naming the ledger schema.
	 * @param string|null  $key       The cache key a complete read is kept under, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-setup-status-reads-the-ledger-once/specs/first-time-setup/spec.md
	 * @spec openspec/changes/archive/2026-11-29-setup-status-remembers-set-versions/specs/first-time-setup/spec.md
	 */
	private function readAll(StarterStore $store, string $ledgerKey, ?string $key): void {
		$rows = $store->rows(configKey: $ledgerKey, filters: ['_limit' => self::READ_LIMIT]);
		if ($rows === null || count($rows) >= self::READ_LIMIT) {
			return;
		}

		$this->versions = $this->highestPerSet(rows: $rows);
		$this->complete = true;
		$this->remember(key: $key);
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
