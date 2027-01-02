<?php

/**
 * Dossiq Linkable Object Types
 *
 * The object types the Link object form on a case offers: the OpenRegister
 * schemas an administrator made, which is every schema the reader can see
 * except those an app ships (they carry the app in `application`: dossiq's
 * case, task and decision records, OpenRegister's flows, forms and
 * calendars), those that mirror Nextcloud data (`x-openregister-object-source`:
 * contacts, files, talk) and those in dossiq's own register. An object type an
 * administrator adds in OpenRegister (the catalogue's New object type) is
 * offered from then on.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Catalogue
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
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Catalogue;

use OCA\Dossiq\Kernel\Contracts\LinkableObjectTypesInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\SchemaListing\SchemaPage;
use OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;
use Override;

/**
 * Lists the object types a case can link, by name.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class LinkableObjectTypes implements LinkableObjectTypesInterface {

	/**
	 * OpenRegister's schema mapper.
	 *
	 * @var string
	 */
	private const SCHEMAS = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * OpenRegister's register mapper.
	 *
	 * @var string
	 */
	private const REGISTERS = 'OCA\\OpenRegister\\Db\\RegisterMapper';

	/**
	 * The configuration key of a schema whose objects mirror Nextcloud data.
	 *
	 * @var string
	 */
	private const MIRROR_KEY = 'x-openregister-object-source';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Config and OpenRegister's classes.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * The object types a handler may pick, each once, sorted by name.
	 *
	 * The schemas are read with the reader's own rights, so a schema the
	 * reader may not see is not offered.
	 *
	 * @return array<int, array{value: string, label: string}> The options.
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[Override]
	public function list(): array {
		$schemas = $this->settingsService->getOpenRegisterClass(class: self::SCHEMAS);
		if ($schemas === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$own   = $this->ownSchemaIds();
		$names = [];
		foreach (self::allSchemas(mapper: $schemas) as $schema) {
			if (isset($own[(string)$schema->getId()]) === true || self::isShipped(schema: $schema) === true) {
				continue;
			}

			$name = self::nameOf(schema: $schema);
			if ($name !== '') {
				$names[mb_strtolower($name)] = $name;
			}
		}

		$names = array_values($names);
		natcasesort($names);

		return array_map(static fn (string $name): array => ['value' => $name, 'label' => $name], array_values($names));
	}//end list()

	/**
	 * The ids of the schemas in dossiq's own register, as keys. A register
	 * that is not configured or no longer exists leaves nothing out; any other
	 * failure of the lookup is not hidden.
	 *
	 * @return array<string, true> The schema ids.
	 */
	private function ownSchemaIds(): array {
		$register = $this->settingsService->getConfigValue(key: 'register');
		$mapper   = $this->settingsService->getOpenRegisterClass(class: self::REGISTERS);
		if ($register === '' || $mapper === null) {
			return [];
		}

		try {
			// A read of configuration, not of objects.
			$ids = (array)$mapper->find($register, false, false)->getSchemas();
		} catch (DoesNotExistException) {
			return [];
		}

		$own = [];
		foreach ($ids as $id) {
			$own[(string)$id] = true;
		}

		return $own;
	}//end ownSchemaIds()

	/**
	 * Whether an app ships the schema, or its objects mirror Nextcloud data.
	 *
	 * @param object $schema An OpenRegister schema.
	 *
	 * @return boolean True when it is not an object type an administrator made.
	 */
	private static function isShipped(object $schema): bool {
		if (trim((string)$schema->getApplication()) !== '') {
			return true;
		}

		$configuration = $schema->getConfiguration();

		return is_array($configuration) === true && array_key_exists(self::MIRROR_KEY, $configuration) === true;
	}//end isShipped()

	/**
	 * A schema's name as a person reads it: its title, else its slug.
	 *
	 * @param object $schema An OpenRegister schema.
	 *
	 * @return string The name, trimmed.
	 */
	private static function nameOf(object $schema): string {
		$title = trim((string)$schema->getTitle());
		if ($title !== '') {
			return $title;
		}

		return trim((string)$schema->getSlug());
	}//end nameOf()

	/**
	 * Every schema, across organisations of the current tenant.
	 *
	 * @param object $mapper OpenRegister's schema mapper.
	 *
	 * @return array<int, object> The schemas.
	 */
	private static function allSchemas(object $mapper): array {
		$page = new SchemaPage(query: new ListQuery(limit: ListQuery::UNBOUNDED), multitenancy: true);

		return $mapper->listSchemas(search: new SchemaSearchConditions(), page: $page);
	}//end allSchemas()
}//end class
