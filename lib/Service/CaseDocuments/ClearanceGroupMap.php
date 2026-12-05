<?php

/**
 * Reads the tenant's group clearance map.
 *
 * The map is one app-config value, `dossier_clearance_group_map`: a
 * comma-separated list of `<groupId>:<level>` pairs. A pair without a colon,
 * with an empty group or with a level outside the hierarchy is dropped, so a
 * typo grants nothing.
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

use OCA\Dossiq\Kernel\Contracts\InformatieobjectAccessGuardInterface;

/**
 * Parses `<groupId>:<level>` pairs into a group to level map.
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */
class ClearanceGroupMap {

	/**
	 * The group to level map a raw value holds.
	 *
	 * A group named twice keeps the last level written, as before.
	 *
	 * @param string $raw The raw config value.
	 *
	 * @return array<string, string> Group id to clearance level.
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function parse(string $raw): array {
		$map = [];
		foreach (explode(',', $raw) as $pair) {
			$parts = explode(':', trim($pair), 2);
			if (count($parts) !== 2) {
				continue;
			}

			$groupId = trim($parts[0]);
			$level   = trim($parts[1]);
			if ($groupId !== '' && in_array($level, InformatieobjectAccessGuardInterface::HIERARCHY, true) === true) {
				$map[$groupId] = $level;
			}
		}

		return $map;
	}//end parse()

	/**
	 * The map as OpenRegister's `clearances` list of `{group, level}`.
	 *
	 * @param string $raw The raw config value.
	 *
	 * @return array<int, array{group: string, level: string}>
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function clearances(string $raw): array {
		$clearances = [];
		foreach ($this->parse(raw: $raw) as $group => $level) {
			$clearances[] = ['group' => (string)$group, 'level' => $level];
		}

		return $clearances;
	}//end clearances()
}//end class
