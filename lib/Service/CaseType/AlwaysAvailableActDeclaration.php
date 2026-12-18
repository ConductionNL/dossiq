<?php

/**
 * The always-available acts a case type declares.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Service\CaseType;

use OCA\Dossiq\Service\Workflow\WorkflowJsonProperty;

/**
 * Normalises the {@see AlwaysAvailableActs::DECLARATION} list on a case type.
 *
 * @spec openspec/specs/process-step-configuration/spec.md
 */
final class AlwaysAvailableActDeclaration {

	/**
	 * The acts a case type declares, normalised and in declared order.
	 *
	 * An entry is either an act of its own (an object with an `id`) or the key
	 * of an action the case schema declares (`x-openregister-action`), given
	 * as a bare string or as an object with `action`. A key is read like
	 * `macrosFrom`: the case type says which declared actions it offers in
	 * every phase, and OpenRegister decides and runs them.
	 *
	 * An act with no id names nothing a surface can invoke and is dropped: an
	 * unidentifiable button is one that fails when pressed.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return array<int, array<string, mixed>> The declared acts.
	 *
	 * @spec openspec/specs/process-step-configuration/spec.md
	 */
	public function actsOn(array $caseType): array {
		$acts = [];
		foreach ((new WorkflowJsonProperty())->decodeList(raw: ($caseType[AlwaysAvailableActs::DECLARATION] ?? [])) as $act) {
			$normalised = $this->normalised(act: $act);
			if ($normalised !== null) {
				$acts[] = $normalised;
			}
		}

		return $acts;
	}//end actsOn()

	/**
	 * One declared entry in its normal shape, or null when it names nothing.
	 *
	 * @param mixed $act The entry as stored: an object, or a declared action key.
	 *
	 * @return array<string, mixed>|null The act.
	 */
	private function normalised(mixed $act): ?array {
		if (is_string($act) === true) {
			$act = ['action' => $act];
		}

		if (is_array($act) === false) {
			return null;
		}

		$action = trim((string)($act['action'] ?? ''));
		$id     = trim((string)($act['id'] ?? $action));
		if ($id === '') {
			return null;
		}

		return [
			'id' => $id,
			'label' => trim((string)($act['label'] ?? $id)),
			'description' => trim((string)($act['description'] ?? '')),
			'effect' => trim((string)($act['effect'] ?? '')),
			'requiredRole' => trim((string)($act['requiredRole'] ?? '')),
			'action' => $action,
		];
	}//end normalised()
}//end class
