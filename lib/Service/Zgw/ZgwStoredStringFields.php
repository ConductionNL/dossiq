<?php

/**
 * ZgwStoredStringFields: the properties a ZGW resource's schema stores as JSON-encoded strings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Repair\Support\DefaultMappingTables;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use OCA\Dossiq\Service\Support\JsonEncodedStringProperties;

/**
 * Which stored fields of a mapped ZGW resource must stay JSON strings on a PATCH.
 *
 * OpenRegister reads a string property that holds JSON back DECODED, so a ZGW
 * PATCH that merges over the stored zaak wrote `relatedCases` (a JSON-encoded
 * string in the case schema) back as an array, and OpenRegister refused the
 * whole PATCH: "Property 'relatedCases' should be type 'string or null'". Every
 * PATCH of a zaak with a related zaak failed that way. The mapping names its
 * resource; the resource names its schema setting; the setting names the
 * schema slug whose JSON-encoded properties JsonEncodedStringProperties lists.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
final class ZgwStoredStringFields {
	/**
	 * The JSON-encoded string properties of the schema behind a mapping.
	 *
	 * @param array<string, mixed> $mappingConfig The ZGW mapping (`zgwResource`).
	 *
	 * @return list<string> The property names, none for a resource without a known schema.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public static function of(array $mappingConfig): array {
		$setting = self::schemaSettingOf(zgwResource: (string)($mappingConfig['zgwResource'] ?? ''));
		if ($setting === null) {
			return [];
		}

		$fields = [];
		foreach (array_keys(SchemaSlugMap::SLUG_TO_CONFIG_KEY, $setting, true) as $slug) {
			$fields = array_merge($fields, (JsonEncodedStringProperties::PROPERTIES[$slug] ?? []));
		}

		return array_values(array_unique($fields));
	}//end of()

	/**
	 * The schema setting of the default mapping for a ZGW resource.
	 *
	 * @param string $zgwResource The mapping's `zgwResource`.
	 *
	 * @return string|null The setting key, or null when the resource has none.
	 */
	private static function schemaSettingOf(string $zgwResource): ?string {
		foreach (DefaultMappingTables::BY_RESOURCE as $entry) {
			if (($entry['mapping']['zgwResource'] ?? null) === $zgwResource) {
				return $entry['schemaSetting'];
			}
		}

		return null;
	}//end schemaSettingOf()
}//end class
