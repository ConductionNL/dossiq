<?php

/**
 * Dossiq schema slug map.
 *
 * The two declarative tables the schema reconcilers drive from: which
 * OpenRegister schema slug backs which dossiq appconfig key, and which
 * `x-openregister-*` annotation blocks dossiq owns on a schema's configuration.
 *
 * Split out of {@see \OCA\Dossiq\Service\SettingsService} — these are data, not
 * behaviour, and both reconcilers plus the post-import auto-configure step read
 * from them. The tables live in `schema-slug-map.json` next to this class, with
 * the reason for each entry that needs one under `slugNotes` and
 * `annotationNotes`.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Settings;

/**
 * Schema slug to appconfig key mapping, plus the owned annotation block names.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class SchemaSlugMap {
	/**
	 * The tables file, next to this class.
	 *
	 * @var string
	 */
	private const TABLES_FILE = __DIR__.'/schema-slug-map.json';

	/**
	 * The decoded tables file, read once per request.
	 *
	 * @var array{slugToConfigKey: array<string, string>, schemaAnnotationKeys: list<string>}|null
	 */
	private static ?array $tables = null;

	/**
	 * Mapping of schema slugs (from dossiq_register.json) to app config keys.
	 *
	 * @return array<string, string> Schema slug => app config key.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public static function slugToConfigKey(): array {
		return self::tables()['slugToConfigKey'];
	}//end slugToConfigKey()

	/**
	 * Declarative `x-openregister-*` annotation blocks (declared inside a
	 * schema's `configuration` in dossiq_register.json) that Dossiq
	 * reconciles directly onto the live OpenRegister schema configuration.
	 *
	 * OpenRegister's app-config import does not reliably round-trip these
	 * schema-level annotation blocks on an already-imported instance, so
	 * {@see SchemaAnnotationReconciler::reconcile()} merges them back in.
	 *
	 * @return list<string> The annotation block names.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public static function schemaAnnotationKeys(): array {
		return self::tables()['schemaAnnotationKeys'];
	}//end schemaAnnotationKeys()

	/**
	 * Read and decode the tables file once.
	 *
	 * @return array{slugToConfigKey: array<string, string>, schemaAnnotationKeys: list<string>} The tables.
	 */
	private static function tables(): array {
		if (self::$tables === null) {
			$decoded      = json_decode((string) file_get_contents(self::TABLES_FILE), true, 512, JSON_THROW_ON_ERROR);
			self::$tables = [
				'slugToConfigKey'      => $decoded['slugToConfigKey'],
				'schemaAnnotationKeys' => $decoded['schemaAnnotationKeys'],
			];
		}

		return self::$tables;
	}//end tables()

	/**
	 * The stable alias key mirrored alongside the `workflowTemplate` schema id.
	 *
	 * Consumer specs (status-transition-engine, role-based-step-routing) resolve
	 * the workflow definition through this key rather than the legacy slug.
	 */
	public const WORKFLOW_DEFINITION_ALIAS = 'workflow_definition_schema';

	/**
	 * The schema slug whose id is mirrored under {@see self::WORKFLOW_DEFINITION_ALIAS}.
	 */
	public const WORKFLOW_TEMPLATE_SLUG = 'workflowTemplate';
}//end class
