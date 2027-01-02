<?php

/**
 * Dossiq StoreItemInstall
 *
 * Writes the configuration components of a resolved store item, and reports every refused one.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossiq-store-surface/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Installs a store item's components as new configuration objects.
 *
 * @spec openspec/specs/dossiq-store-surface/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class StoreItemInstall {

	/**
	 * Schema slugs an installed store item is allowed to write.
	 *
	 * 🔴 THIS LIST IS A SECURITY BOUNDARY, not a convenience.
	 *
	 * Every entry is CONFIGURATION: the shape of the work, authored once by an
	 * administrator and shared between municipalities. Absent from it, and
	 * deliberately, is every RECORD schema — `case`, `task`, `decision`,
	 * `objection` and the rest. Those hold a citizen's file.
	 *
	 * Without the allowlist, "Install" is a remote write primitive: a registry,
	 * or anyone who can answer as one, could push objects straight into live
	 * case records through a button an administrator was told was safe.
	 *
	 * Widening it is a decision about what a stranger's registry may write into
	 * a municipality's data. Do not add a slug here to make an import work.
	 *
	 * @var array<int, string>
	 */
	private const INSTALLABLE_SLUGS = [
		'caseType',
		'statusType',
		'resultType',
		'roleType',
		'propertyDefinition',
		'documentType',
		'decisionType',
		'workflowTemplate',
		'inspectionChecklistTemplate',
		'automaticAction',
		'lhsMatrix',
	];

	/**
	 * Constructor.
	 *
	 * @param ConfiguredRegistryServiceInterface $registry Dossiq's configured object-write seam.
	 * @param LoggerInterface                    $logger   PSR logger.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly ConfiguredRegistryServiceInterface $registry,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Install the components a resolved store item declares, and report each.
	 *
	 * @param array<string, mixed> $item The resolved remote object.
	 *
	 * @return array{success: bool, components: array<int, array<string, string>>}
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function install(array $item): array {
		return $this->installComponents(components: $this->components(item: $item));
	}//end install()

	/**
	 * Read the components a resolved store item declares.
	 *
	 * @param array<string, mixed> $item The resolved remote object.
	 *
	 * @return array<int, array<string, mixed>> The declared components, possibly empty.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 */
	private function components(array $item): array {
		$components = ($item['components'] ?? null);

		// A registry may ship the component list as a JSON string, the same way
		// dossiq's own workflowTemplate stores its steps.
		if (is_string($components) === true) {
			$components = json_decode($components, true);
		}

		if (is_array($components) === false) {
			return [];
		}

		return array_values(array_filter($components, static fn ($c): bool => is_array($c) === true));
	}//end components()

	/**
	 * Write every allowed component, and report every refused one.
	 *
	 * A refusal does not abort the install: the remaining components still
	 * arrive, and the report names what did not. An item that is half
	 * configuration and half records is a registry's mistake, not a reason to
	 * deny an administrator the half they may have.
	 *
	 * @param array<int, array<string, mixed>> $components The declared components.
	 *
	 * @return array{success: bool, components: array<int, array<string, string>>}
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 */
	private function installComponents(array $components): array {
		$report = [];
		foreach ($components as $component) {
			$report[] = $this->installComponent(component: $component);
		}

		$failed = in_array(false, array_map(static fn (array $row): bool => $row['status'] === 'installed', $report), true);

		return ['success' => ($failed === false && $report !== []), 'components' => $report];
	}//end installComponents()

	/**
	 * Install one component, or say why not.
	 *
	 * @param array<string, mixed> $component One declared component.
	 *
	 * @return array{schema: string, status: string, message: string} Its report row.
	 */
	private function installComponent(array $component): array {
		$slug = (string)($component['schema'] ?? '');
		$object = ($component['object'] ?? null);

		$refusal = $this->componentRefusal(slug: $slug, object: $object);
		if ($refusal !== null) {
			return ['schema' => $slug, 'status' => 'refused', 'message' => $refusal];
		}

		return $this->writeComponent(slug: $slug, object: $object);
	}//end installComponent()

	/**
	 * Write one admitted component as a new object.
	 *
	 * @param string               $slug   The component's schema.
	 * @param array<string, mixed> $object The object it declares.
	 *
	 * @return array{schema: string, status: string, message: string} Its report row.
	 */
	private function writeComponent(string $slug, array $object): array {
		// No null guard on the lookup, and none is needed: every entry in
		// INSTALLABLE_SLUGS is a key of SchemaSlugMap::slugToConfigKey(), and phpstan
		// PROVES it — a slug added to the allowlist with no mapping turns
		// this back into a nullable read and fails analysis. A defensive
		// `?? null` here was dead code that hid that guarantee.
		$configKey = SchemaSlugMap::slugToConfigKey()[$slug];

		try {
			$this->registry->save(
				schemaConfigKey: $configKey,
				data: $this->asNewObject(object: $object)
			);
			return ['schema' => $slug, 'status' => 'installed', 'message' => ''];
		} catch (Throwable $e) {
			return $this->writeFailed(slug: $slug, exception: $e);
		}
	}//end writeComponent()

	/**
	 * The logged error row of a component that could not be written; the reason stays in the log.
	 *
	 * @param string    $slug      The component's schema.
	 * @param Throwable $exception The failure.
	 *
	 * @return array{schema: string, status: string, message: string}
	 */
	private function writeFailed(string $slug, Throwable $exception): array {
		$this->logger->error(
			'Dossiq store: installing {schema} failed: {error}',
			['schema' => $slug, 'error' => $exception->getMessage()]
		);
		return [
			'schema' => $slug,
			'status' => 'error',
			'message' => 'The component could not be written.',
		];
	}//end writeFailed()

	/**
	 * Why a component may not install, or null when it may.
	 *
	 * Only case configuration installs; a component must declare its object.
	 *
	 * @param string $slug   The component's schema.
	 * @param mixed  $object The object it declares.
	 *
	 * @return string|null The refusal message, or null.
	 */
	private function componentRefusal(string $slug, mixed $object): ?string {
		if (in_array($slug, self::INSTALLABLE_SLUGS, true) === false) {
			return 'Only case configuration installs from the store; '
				. 'this component names a record schema.';
		}

		if (is_array($object) === false) {
			return 'The component declares no object to install.';
		}

		return null;
	}//end componentRefusal()

	/**
	 * Strip every identity the remote payload carries, so an install CREATES.
	 *
	 * 🔴 WITHOUT THIS, "Install" IS AN OVERWRITE PRIMITIVE.
	 *
	 * OpenRegister's `saveObject()` resolves the object it is writing from the
	 * payload itself: `extractUuidAndNormalizeObject()` reads
	 * `$object['@self']['id'] ?? $object['id']` and treats a match as the uuid
	 * to UPDATE. So a store item whose component carried the uuid of this
	 * municipality's live case type would replace it rather than add one — and
	 * the write is PUT-semantic, so keys the payload omits are nulled, not left
	 * alone. The case type would not merely change, it would be gutted.
	 *
	 * The schema allowlist does not cover this. It governs WHICH schema a
	 * component may write, never whether the write creates or replaces, so an
	 * entirely legitimate `caseType` component is the attack.
	 *
	 * Identity is not the registry's to supply. An installed item is a NEW
	 * local object, and if install ever needs to be idempotent it must key on
	 * something dossiq controls rather than on a remote id.
	 *
	 * @param array<string, mixed> $object The component's object.
	 *
	 * @return array<string, mixed> The object with every identity key removed.
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 */
	private function asNewObject(array $object): array {
		unset($object['id'], $object['uuid'], $object['@self']);

		return $object;
	}//end asNewObject()
}//end class
