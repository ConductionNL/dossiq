<?php

/**
 * Dossiq PageStartAction.
 *
 * Chooses the action a resident list page starts with.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/tasks.md#task-3.3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * The action a list page starts with: the one the page names, else the first
 * create on the page's schema. A stateless reader, built with `new`.
 *
 * The named one wins wherever it sits in the list. "Mijn verzoeken" lists
 * cases, so the objection or a Woo request, which also create on the case
 * schema, would otherwise start it when declared before the complaint.
 *
 * Moved off {@see PortalPages}, which sits at its complexity ceiling.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
final class PageStartAction {

	/**
	 * The create a list page starts with when another create writes the same schema.
	 *
	 * @var array<string, string>
	 */
	private const NAMED = ['verzoeken' => 'createKlacht'];

	/**
	 * The start action of a page.
	 *
	 * @param string                           $page        The page id.
	 * @param array<int, array<string, mixed>> $actions     The declared actions.
	 * @param array<int, array<string, mixed>> $collections The declared collections.
	 *
	 * @return string|null The action id, or null when none starts the page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function forPage(string $page, array $actions, array $collections): ?string {
		$named = (self::NAMED[$page] ?? '');
		$schema = (new DeclaredRows())->schemaOf(collections: $collections, id: $page);
		$bySchema = null;
		foreach ($this->createActions(actions: $actions) as $action) {
			$id = (string)($action['id'] ?? '');
			if ($named !== '' && $id === $named) {
				return $id;
			}

			if ($bySchema === null && ($action['schema'] ?? '') === $schema) {
				$bySchema = $id;
			}
		}

		return $bySchema;
	}//end forPage()

	/**
	 * The actions that create a record, in their declared order.
	 *
	 * @param array<int, array<string, mixed>> $actions The declared actions.
	 *
	 * @return array<int, array<string, mixed>> The create actions.
	 */
	private function createActions(array $actions): array {
		$creates = [];
		foreach ($actions as $action) {
			if (($action['type'] ?? '') === 'create') {
				$creates[] = $action;
			}
		}

		return $creates;
	}//end createActions()
}//end class
