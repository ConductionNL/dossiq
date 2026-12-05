<?php

/**
 * Dossiq document clearance: the tenant's clearance settings as the schema's classification block
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

/**
 * Writes the tenant's group clearances and default into an `x-openregister-classification` block.
 *
 * The settings keep their dossiq form (`group:level,group:level` and one level). The block gives the
 * same answer as InformatieobjectAccessGuard: an unknown level is ignored, an unknown default falls back
 * to `intern`, and a mapping below the default is left out, because the guard clears a user at the
 * higher of the default and their groups while OpenRegister takes a mapped group's level as written.
 */
final class DocumentClearanceBlock {

	/**
	 * The schema annotation holding the block.
	 */
	public const ANNOTATION = 'x-openregister-classification';

	/**
	 * The default when the tenant set none, or one that is not a level.
	 */
	public const FALLBACK_DEFAULT = 'intern';

	/**
	 * The block with the tenant's clearances and default written in.
	 *
	 * @param array<string, mixed> $block    The block as stored; its `levels` decide what is valid.
	 * @param string               $groupMap The `dossier_clearance_group_map` setting.
	 * @param string               $default  The `dossier_default_clearance` setting.
	 *
	 * @return array<string, mixed> The block, every other key unchanged.
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function withTenant(array $block, string $groupMap, string $default): array {
		$levels = array_values(array_filter((array)($block['levels'] ?? []), 'is_string'));
		$default = trim($default);
		if (in_array($default, $levels, true) === false) {
			$default = self::FALLBACK_DEFAULT;
		}

		$block['default'] = $default;
		$block['clearances'] = $this->clearances(raw: $groupMap, levels: $levels, floor: (int)array_search($default, $levels, true));

		return $block;
	}//end withTenant()

	/**
	 * The `{group, level}` list of the group map, at or above the default, one entry per group.
	 *
	 * @param string             $raw    The `group:level,group:level` setting.
	 * @param array<int, string> $levels The block's levels, least restrictive first.
	 * @param int                $floor  The default's rank.
	 *
	 * @return array<int, array{group: string, level: string}>
	 */
	private function clearances(string $raw, array $levels, int $floor): array {
		$byGroup = [];
		foreach (explode(',', $raw) as $pair) {
			$parts = explode(':', trim($pair), 2);
			if (count($parts) !== 2) {
				continue;
			}

			$group = trim($parts[0]);
			$rank = array_search(trim($parts[1]), $levels, true);
			if ($group === '' || $rank === false || $rank < $floor) {
				continue;
			}

			$byGroup[$group] = $levels[$rank];
		}

		$clearances = [];
		foreach ($byGroup as $group => $level) {
			$clearances[] = ['group' => (string)$group, 'level' => $level];
		}

		return $clearances;
	}//end clearances()
}//end class
