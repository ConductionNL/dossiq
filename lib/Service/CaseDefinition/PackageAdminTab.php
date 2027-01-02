<?php

/**
 * Dossiq package admin tab declaration.
 *
 * A package may declare a tab of its own in the app's Nextcloud admin
 * settings, in its `package.json`:
 *
 * ```json
 * "adminTab": {
 *     "title": "VTH",
 *     "lists": ["caseTypes", "flows", "feeRules", "templates", "connections", "checklists"]
 * }
 * ```
 *
 * `title` is the tab's label. `lists` names the configuration the tab lists,
 * each one of {@see self::LISTS}, in the order the tab shows them. The tab
 * lists what the package installed here, read from the shipped-set ledger
 * ({@see PackageAdminTabs}); a list the package installed nothing into is
 * shown empty. This class reads and checks the declaration; it holds no
 * procedure of its own, so any package can declare a tab.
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

use OCA\Dossiq\Service\Support\DescribesValues;

/**
 * Reads and checks a package's `adminTab` declaration.
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 */
class PackageAdminTab {

	use DescribesValues;

	/**
	 * The manifest key that declares the tab.
	 */
	public const KEY = 'adminTab';

	/**
	 * Each list a tab may show, and the ledger schema slugs its rows are recorded under.
	 *
	 * Fee rules live in shillinq (`FeeSchedule`); templates are the content
	 * and mail templates; connections are the rows of integriq's connection
	 * registry (`app_connection`), where an app's connections live since the
	 * Integrations page moved there (REQ-ADMIN-025).
	 *
	 * @var array<string, array<int, string>>
	 */
	public const LISTS = [
		'caseTypes' => ['caseType'],
		'flows' => ['workflowTemplate'],
		'feeRules' => ['FeeSchedule'],
		'templates' => ['contentTemplate', 'emailTemplate'],
		'connections' => ['app_connection'],
		'checklists' => ['inspectionChecklistTemplate'],
	];

	/**
	 * What is wrong with an `adminTab` value; none when it is absent or well formed.
	 *
	 * @param mixed $adminTab The manifest's `adminTab` value, or null when absent.
	 *
	 * @return array<int, string> One message per problem.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	public function errors(mixed $adminTab): array {
		if ($adminTab === null) {
			return [];
		}

		if ($this->isObject(value: $adminTab) === false) {
			return ['package.json: adminTab must be an object with a title and lists.'];
		}

		$errors = [];
		if ($this->hasTitle(adminTab: $adminTab) === false) {
			$errors[] = 'package.json: adminTab.title is missing.';
		}

		return array_merge($errors, $this->listErrors(lists: ($adminTab['lists'] ?? null)));
	}//end errors()

	/**
	 * Whether a value is an object (an associative array), not a list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for an array that is empty or not a list.
	 */
	private function isObject(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);
	}//end isObject()

	/**
	 * Whether the tab names itself with a non-blank string.
	 *
	 * @param array<string, mixed> $adminTab The tab.
	 *
	 * @return bool True when the title is a non-blank string.
	 */
	private function hasTitle(array $adminTab): bool {
		return is_string($adminTab['title'] ?? null) === true && trim($adminTab['title']) !== '';
	}//end hasTitle()

	/**
	 * What is wrong with an `adminTab.lists` value.
	 *
	 * @param mixed $lists The declared lists.
	 *
	 * @return array<int, string> One message per problem.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	private function listErrors(mixed $lists): array {
		if ($this->isNonEmptyList(value: $lists) === false) {
			return ['package.json: adminTab.lists must be a non-empty list.'];
		}

		$known = implode(', ', array_keys(self::LISTS));
		$errors = [];
		foreach ($lists as $list) {
			if ($this->isKnownList(list: $list) === false) {
				$errors[] = "package.json: adminTab list '" . $this->describe(value: $list) . "' is not one of " . $known . '.';
			}
		}

		return $errors;
	}//end listErrors()

	/**
	 * Whether a value is a non-empty list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a list with at least one entry.
	 */
	private function isNonEmptyList(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === true;
	}//end isNonEmptyList()

	/**
	 * Whether a value names one of the lists the tab can show.
	 *
	 * @param mixed $list The value.
	 *
	 * @return bool True for a string naming a known list.
	 */
	private function isKnownList(mixed $list): bool {
		return is_string($list) === true && isset(self::LISTS[$list]) === true;
	}//end isKnownList()

	/**
	 * The tab a manifest declares: its title and its lists, once each, in declared order.
	 *
	 * @param array<string, mixed> $manifest The decoded `package.json`.
	 *
	 * @return array{title: string, lists: array<int, string>}|null The tab, or null when the
	 *                                                              manifest declares none or a
	 *                                                              malformed one.
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
	 */
	public function parse(array $manifest): ?array {
		$adminTab = ($manifest[self::KEY] ?? null);
		if ($adminTab === null || $this->errors(adminTab: $adminTab) !== []) {
			return null;
		}

		return [
			'title' => trim((string)$adminTab['title']),
			'lists' => array_values(array_unique($adminTab['lists'])),
		];
	}//end parse()
}//end class
