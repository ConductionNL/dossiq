<?php

/**
 * Dossiq document clearance: copies the tenant's clearance settings onto the document schema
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

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes `dossier_clearance_group_map` and `dossier_default_clearance` into the document schema's block.
 *
 * The settings page stays the administrator's surface; this copy keeps OpenRegister's classification
 * block equal to it. It runs after every register import (a re-import may reset the block) and after a
 * settings save that touched either key. A schema without the block, or no OpenRegister, writes nothing.
 */
class DocumentClearanceSync {

	/**
	 * The settings this sync copies.
	 */
	public const SETTING_KEYS = ['dossier_clearance_group_map', 'dossier_default_clearance'];

	/**
	 * The app-config key naming the document schema.
	 */
	private const SCHEMA_KEY = 'dossier_informatieobject_schema';

	/**
	 * OpenRegister's schema mapper, resolved lazily so dossiq loads without OpenRegister.
	 */
	private const SCHEMA_MAPPER = 'OCA\OpenRegister\Db\SchemaMapper';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The tenant's settings.
	 * @param ContainerInterface $container Resolves OpenRegister's schema mapper.
	 * @param LoggerInterface    $logger    Where a failed write is named.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Copy the settings when a save touched either of them.
	 *
	 * @param array<string, mixed> $saved The settings as saved.
	 *
	 * @return string What happened, as `sync()` reports it, or `untouched`.
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function afterSave(array $saved): string {
		if (array_intersect(self::SETTING_KEYS, array_keys($saved)) === []) {
			return 'untouched';
		}

		return $this->sync();
	}//end afterSave()

	/**
	 * Copy the tenant's clearances and default into the document schema's block.
	 *
	 * @return string `written`, `unchanged`, `unavailable` (no OpenRegister, schema or block) or `failed`.
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function sync(): string {
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, self::SCHEMA_KEY, '');
		if ($schemaId === '' || $this->container->has(self::SCHEMA_MAPPER) === false) {
			return 'unavailable';
		}

		try {
			$mapper = $this->container->get(self::SCHEMA_MAPPER);
			$schema = $mapper->find($schemaId);
			$configuration = ($schema->getConfiguration() ?? []);
			$block = ($configuration[DocumentClearanceBlock::ANNOTATION] ?? null);
			if (is_array($block) === false) {
				return 'unavailable';
			}

			$next = (new DocumentClearanceBlock())->withTenant(
				block: $block,
				groupMap: $this->appConfig->getValueString(AppIdentity::APP_ID, self::SETTING_KEYS[0], ''),
				default: $this->appConfig->getValueString(AppIdentity::APP_ID, self::SETTING_KEYS[1], DocumentClearanceBlock::FALLBACK_DEFAULT),
			);
			if ($next === $block) {
				return 'unchanged';
			}

			$configuration[DocumentClearanceBlock::ANNOTATION] = $next;
			$schema->setConfiguration($configuration);
			$mapper->update($schema);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq document clearance: the clearance settings could not be written onto the document schema',
				['app' => AppIdentity::APP_ID, 'error' => $e->getMessage()],
			);
			return 'failed';
		}//end try

		return 'written';
	}//end sync()
}//end class
