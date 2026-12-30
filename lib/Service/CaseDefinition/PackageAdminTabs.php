<?php

/**
 * Dossiq installed package admin tabs.
 *
 * The admin settings page draws one tab per installed package that declares
 * one ({@see PackageAdminTab}). This reads which packages those are and what
 * each installed, from the shipped-set ledger: every row an install wrote is
 * recorded there under the package id, so the ledger, not the package files,
 * says what is on this instance. A package the ledger holds nothing for is not
 * installed here and gets no tab.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDefinition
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
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDefinition;

use OCA\Dossiq\Kernel\Contracts\PackageAdminTabsInterface;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use OCA\Dossiq\Service\Starter\ShippedConfigurationService;
use OCA\Dossiq\Service\Starter\StarterStore;
use OCA\Dossiq\Service\Support\TranslatedText;
use Override;

/**
 * Lists the installed packages that declare an admin tab, with what each installed.
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
class PackageAdminTabs implements PackageAdminTabsInterface {

	/**
	 * How many ledger rows one package may hold in the read, as the per-package read allowed.
	 *
	 * @var int
	 */
	private const LEDGER_ROWS_PER_PACKAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param PackageDirectory $packages Reads the packages from disk.
	 * @param StarterStore     $store    Reads the ledger and the rows it names.
	 * @param PackageAdminTab  $adminTab Reads a manifest's tab declaration.
	 * @param TranslatedText   $text     Reads a translatable title as text.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	public function __construct(
		private readonly PackageDirectory $packages,
		private readonly StarterStore $store,
		private readonly PackageAdminTab $adminTab = new PackageAdminTab(),
		private readonly TranslatedText $text = new TranslatedText(),
	) {
	}//end __construct()

	/**
	 * Every installed package with an admin tab, in package id order.
	 *
	 * Each entry carries the package id, its installed version, the tab's
	 * title and, per declared list, the items the package installed: their
	 * id, and the title and status the row holds here when this app stores it.
	 *
	 * @return array<int, array{id: string, version: string, title: string,
	 *         lists: array<string, array<int, array{id: string, title: string, status: string}>>}>
	 *         The tabs; none when the ledger cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	#[Override]
	public function installed(): array {
		$declared = [];
		foreach ($this->packages->ids() as $id) {
			$tab = $this->declaredTab(id: $id);
			if ($tab !== null) {
				$declared[$id] = $tab;
			}
		}

		if ($declared === []) {
			return [];
		}

		$ledgers = $this->ledgersBySet(sets: array_keys($declared));
		$slugs = null;
		$tabs = [];
		foreach ($declared as $id => $tab) {
			$ledger = ($ledgers[$id] ?? []);
			if ($ledger === []) {
				continue;
			}

			$slugs ??= $this->slugsBySchema();
			$tabs[] = [
				'id' => (string)$id,
				'version' => $this->installedVersion(ledger: $ledger),
				'title' => $tab['title'],
				'lists' => $this->lists(names: $tab['lists'], ledger: $ledger, slugs: $slugs),
			];
		}

		return $this->withItems(tabs: $tabs);
	}//end installed()

	/**
	 * The tabs with every listed item's title and status, read one schema at a time.
	 *
	 * Reading each item on its own was ~70 ms of the admin page's own request on
	 * the reference stack (one OpenRegister read per item, about forty on a full
	 * package); one `_ids` read per schema answers the same rows.
	 *
	 * @param array<int, array<string, mixed>> $tabs The tabs, with each list as `[slug, id]` pairs.
	 *
	 * @return array<int, array<string, mixed>> The tabs, with each list as items.
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	private function withItems(array $tabs): array {
		$rows = $this->rowsById(tabs: $tabs);
		foreach ($tabs as &$tab) {
			foreach ($tab['lists'] as $name => $pairs) {
				$tab['lists'][$name] = array_map(
					fn (array $pair): array => $this->item(id: $pair[1], row: ($rows[$pair[0]][$pair[1]] ?? [])),
					$pairs
				);
			}
		}

		unset($tab);

		return $tabs;
	}//end withItems()

	/**
	 * The rows of every listed item, by slug and id, one read per schema.
	 *
	 * @param array<int, array<string, mixed>> $tabs The tabs, with each list as `[slug, id]` pairs.
	 *
	 * @return array<string, array<string, array<string, mixed>>> Rows by slug and id; an item not found is absent.
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	private function rowsById(array $tabs): array {
		$rows = [];
		foreach (self::wantedIds(tabs: $tabs) as $slug => $wanted) {
			$found = $this->rowsOfSlug(slug: (string)$slug, wanted: $wanted);
			if ($found !== []) {
				$rows[$slug] = $found;
			}
		}

		return $rows;
	}//end rowsById()

	/**
	 * The ids every tab lists, by slug, each once.
	 *
	 * @param array<int, array<string, mixed>> $tabs The tabs, with each list as `[slug, id]` pairs.
	 *
	 * @return array<string, list<string>>
	 */
	private static function wantedIds(array $tabs): array {
		$ids = [];
		foreach ($tabs as $tab) {
			foreach ($tab['lists'] as $pairs) {
				foreach ($pairs as [$slug, $id]) {
					$ids[$slug][$id] = true;
				}
			}
		}

		return array_map(static fn (array $wanted): array => array_map('strval', array_keys($wanted)), $ids);
	}//end wantedIds()

	/**
	 * The rows of one schema with these ids, by id, in one read; none for a slug without a schema.
	 *
	 * @param string       $slug   The schema slug.
	 * @param list<string> $wanted The ids.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rowsOfSlug(string $slug, array $wanted): array {
		$configKey = (SchemaSlugMap::SLUG_TO_CONFIG_KEY[$slug] ?? '');
		if ($configKey === '') {
			return [];
		}

		$rows = [];
		foreach ((array)$this->store->rows(configKey: $configKey, filters: ['_ids' => $wanted, '_limit' => count($wanted)]) as $row) {
			$id = self::rowId(row: $row);
			if ($id !== '') {
				$rows[$id] = $row;
			}
		}

		return $rows;
	}//end rowsOfSlug()

	/**
	 * A row's id, from the row or its `@self`, or '' when it has none.
	 *
	 * @param mixed $row The row as the store answered it.
	 *
	 * @return string
	 */
	private static function rowId(mixed $row): string {
		if (is_array($row) === false) {
			return '';
		}

		return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
	}//end rowId()

	/**
	 * The ledger rows of these packages, read in one request and grouped by package.
	 *
	 * The admin page renders this on every load, so one read per package (one
	 * OpenRegister search each, 13 on a full install) was most of the page's
	 * server time. The limit keeps the 500 rows a single package read allowed,
	 * per package asked for.
	 *
	 * @param array<int, int|string> $sets The package ids.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Ledger rows by package id;
	 *         empty when the ledger cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	private function ledgersBySet(array $sets): array {
		$sets = array_map('strval', $sets);
		$rows = $this->store->rows(
			configKey: ShippedConfigurationService::LEDGER,
			filters: ['set' => $sets, '_limit' => (self::LEDGER_ROWS_PER_PACKAGE * count($sets))],
		);

		$bySet = [];
		foreach ((array)$rows as $row) {
			$set = '';
			if (is_array($row) === true) {
				$set = (string)($row['set'] ?? '');
			}

			if (in_array($set, $sets, true) === true) {
				$bySet[$set][] = $row;
			}
		}

		return $bySet;
	}//end ledgersBySet()

	/**
	 * The tab a package's manifest declares, or null.
	 *
	 * @param string $id The package id.
	 *
	 * @return array{title: string, lists: array<int, string>}|null The tab.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	private function declaredTab(string $id): ?array {
		$package = $this->packages->read(id: $id);
		$manifest = json_decode((string)($package['files'][PackageDirectory::MANIFEST] ?? ''), true);
		if (is_array($manifest) === false) {
			return null;
		}

		return $this->adminTab->parse(manifest: $manifest);
	}//end declaredTab()

	/**
	 * The highest version the ledger records for the package.
	 *
	 * @param array<int, array<string, mixed>> $ledger The package's ledger rows.
	 *
	 * @return string The version.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	private function installedVersion(array $ledger): string {
		$highest = '';
		foreach ($ledger as $row) {
			$version = (string)($row['setVersion'] ?? '');
			if ($highest === '' || version_compare($version, $highest, '>') === true) {
				$highest = $version;
			}
		}

		return $highest;
	}//end installedVersion()

	/**
	 * What each declared list holds, from the package's ledger rows: the schema
	 * slug and id of every item, read into items by {@see withItems()}.
	 *
	 * @param array<int, string>               $names  The declared lists.
	 * @param array<int, array<string, mixed>> $ledger The package's ledger rows.
	 * @param array<string, string>            $slugs  List schema slugs by schema id ({@see slugsBySchema()}).
	 *
	 * @return array<string, array<int, array{0: string, 1: string}>> The `[slug, id]` pairs by list.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	private function lists(array $names, array $ledger, array $slugs): array {
		$lists = [];
		foreach ($names as $name) {
			$lists[$name] = [];
			foreach ($ledger as $row) {
				$schema = (string)($row['targetSchema'] ?? '');
				$slug = ($slugs[$schema] ?? $schema);
				$object = (string)($row['targetObject'] ?? '');
				if ($object !== '' && in_array($slug, PackageAdminTab::LISTS[$name], true) === true) {
					$lists[$name][] = [$slug, $object];
				}
			}
		}

		return $lists;
	}//end lists()

	/**
	 * The slug of each list schema by the schema id it is configured as here,
	 * so a ledger row recorded under the id before slugs were reads as its slug.
	 *
	 * @return array<string, string> Slugs by schema id.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	private function slugsBySchema(): array {
		$slugs = [];
		foreach (PackageAdminTab::LISTS as $listSlugs) {
			foreach ($listSlugs as $slug) {
				$configKey = (SchemaSlugMap::SLUG_TO_CONFIG_KEY[$slug] ?? '');
				$schemaId = '';
				if ($configKey !== '') {
					$schemaId = $this->store->schemaIdOf(configKey: $configKey);
				}

				if ($schemaId !== '') {
					$slugs[$schemaId] = $slug;
				}
			}
		}

		return $slugs;
	}//end slugsBySchema()

	/**
	 * One listed item: its id, and its title and status when this app stores the row.
	 *
	 * @param string               $id  The row id.
	 * @param array<string, mixed> $row The stored row, empty when this app does not store it or it is gone.
	 *
	 * @return array{id: string, title: string, status: string} The item.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	private function item(string $id, array $row): array {
		return [
			'id' => $id,
			'title' => $this->text->forReader(value: ($row['title'] ?? ($row['name'] ?? ''))),
			'status' => (string)($row['lifecycleStatus'] ?? ($row['status'] ?? '')),
		];
	}//end item()
}//end class
