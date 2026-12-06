<?php

/**
 * Dossiq StufRegisterAccess.
 *
 * Thin wrapper around OpenRegister's ObjectService for the three StUF
 * schemas. Centralises register/schema resolution and JSON serialisation so
 * the rest of the adapter never touches the OR API directly.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Stuf
 *
 * @author    Conduction <info@conduction.nl>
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
 * @spec openspec/specs/stuf-zkn-outbound/spec.md#requirement-outbound-audit-log
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Stuf;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\StufRegisterAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use OCP\AppFramework\IAppContainer;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Thin OpenRegister ObjectService wrapper for StUF schemas.
 *
 * @spec openspec/specs/stuf-zkn-outbound/spec.md#requirement-outbound-audit-log
 */
class StufRegisterAccess implements StufRegisterAccessInterface {

	public const SCHEMA_MAPPING = 'zaaksysteemMapping';

	/**
	 * Constructor.
	 *
	 * @param IAppContainer $container The DI container.
	 * @param IAppConfig $appConfig The app config (register id lookup).
	 * @param LoggerInterface $logger The logger.
	 * @param IAppManager $appManager The app manager (checks openregister is installed).
	 */
	public function __construct(
		private IAppContainer $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Save (create or update) an object of the given StUF schema.
	 *
	 * @param string $schema The schema slug (one of the SCHEMA_* constants).
	 * @param array $data The object payload.
	 *
	 * @return array The saved object as a plain array.
	 *
	 * @spec openspec/specs/stuf-zkn-outbound/spec.md#requirement-outbound-audit-log
	 */
	public function saveObject(string $schema, array $data): array {
		$service = $this->getObjectService();
		if ($service === null) {
			// Returning the payload unsaved would look like a successful write to
			// every caller. An outbound StUF audit record that silently did not
			// persist is worse than a loud failure, so say so.
			throw new RuntimeException(
				'Cannot save StUF object: OpenRegister is unavailable.'
			);
		}

		$registerId = $this->getRegisterId();
		$saved = $service->saveObject($data, new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $schema)));
		return $this->normalise(value: $saved);
	}//end saveObject()

	/**
	 * Find one object by its UUID; returns null when it does not exist.
	 *
	 * The dedicated get-by-id path. A `['id' => $uuid]` entry in the
	 * `findOne()`/`findAll()` filter map does NOT resolve: OpenRegister
	 * treats top-level filter keys as schema properties, none of the StUF
	 * schemas declare an `id` property, and the search silently returns
	 * zero rows. `ObjectService::find()` resolves ids and UUIDs directly.
	 *
	 * @param string $schema The schema slug (one of the SCHEMA_* constants).
	 * @param string $id The object UUID.
	 *
	 * @return array|null The object as plain array, or null.
	 *
	 * @spec openspec/specs/stuf-zkn-outbound/spec.md
	 */
	#[\Override]
	public function findById(string $schema, string $id): ?array {
		try {
			$service = $this->getObjectService();
			if ($service === null || $id === '') {
				return null;
			}

			$object = $service->find(id: $id, options: new ObjectFindOptions(register: $this->getRegisterId(), schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: 'StUF register findById failed: {err}',
				context: ['err' => $e->getMessage(), 'schema' => $schema]
			);
			return null;
		}

		if ($object === null) {
			return null;
		}

		$row = $this->normalise(value: $object);
		if ($row === []) {
			return null;
		}

		return $row;
	}//end findById()

	/**
	 * Find one object by filter; returns null when there is no match.
	 *
	 * @param string $schema The schema slug.
	 * @param array<string,scalar> $filters The filter map merged into OR `findAll`.
	 *
	 * @return array|null The object as plain array, or null.
	 *
	 * @spec openspec/specs/stuf-zkn-outbound/spec.md
	 */
	#[\Override]
	public function findOne(string $schema, array $filters): ?array {
		$results = $this->findAll(schema: $schema, filters: $filters, limit: 1);
		return ($results[0] ?? null);
	}//end findOne()

	/**
	 * The endpoint configured for an integriq StUF source, or null when none is.
	 *
	 * Read without RBAC and without the organisation filter. A StUF provider
	 * request reaches dossiq through integriq's events with nobody signed in:
	 * the sender is a case system that integriq authenticated against this
	 * very source (its WS-Security UsernameToken), not a Nextcloud user. With
	 * RBAC on, that anonymous request could not read the endpoint row (the
	 * register admits dossiq staff and the background service only), so every
	 * provider query and write went unanswered. The row is configuration, the
	 * lookup key is the authenticated source id, and the case lookups beside it
	 * already read this way.
	 *
	 * @param string $sourceId The integriq source id the event carries.
	 *
	 * @return array|null The endpoint as plain array, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-28-stuf-writes-through-integriq/specs/stuf-integration/spec.md#requirement-a-write-over-stuf-arrives-through-integriq-only
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function endpointOfSource(string $sourceId): ?array {
		if ($sourceId === '') {
			return null;
		}

		$rows = $this->rows(
			schema: self::SCHEMA_ENDPOINT,
			read: fn (): mixed => $this->readConfiguration(schema: self::SCHEMA_ENDPOINT, filters: ['integriqSource' => $sourceId], limit: 1)
		);

		return ($rows[0] ?? null);
	}//end endpointOfSource()

	/**
	 * Find many objects matching the filter.
	 *
	 * @param string $schema The schema slug.
	 * @param array<string,scalar> $filters The filter map.
	 * @param int $limit The page size.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/stuf-zkn-outbound/spec.md
	 */
	#[\Override]
	public function findAll(string $schema, array $filters = [], int $limit = 100): array {
		return $this->rows(
			schema: $schema,
			read: fn (): mixed => $this->readObjects(schema: $schema, filters: $filters, limit: $limit)
		);
	}//end findAll()

	/**
	 * The rows a read answers, each as a plain array; none when the read fails or answers no list.
	 *
	 * The read is a plain callable rather than a `\Closure`: the class name would
	 * be one more dependency on a class already at the coupling limit.
	 *
	 * @param string   $schema The schema slug, for the log.
	 * @param callable $read   The read.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function rows(string $schema, callable $read): array {
		try {
			$objects = $read();
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: 'StUF register findAll failed: {err}',
				context: ['err' => $e->getMessage(), 'schema' => $schema]
			);
			return [];
		}

		if (is_array(value: $objects) === false) {
			return [];
		}

		return $this->normaliseAll(objects: $objects);
	}//end rows()

	/**
	 * Read the objects of a schema, or none when the register is absent.
	 *
	 * @param string               $schema  The schema.
	 * @param array<string, mixed> $filters Extra filters.
	 * @param int                  $limit   The maximum number of objects.
	 *
	 * @return mixed The objects the object service answers.
	 */
	private function readObjects(string $schema, array $filters, int $limit): mixed {
		$service = $this->getObjectService();
		if ($service === null) {
			// A READ, so an empty list is the honest answer for an absent
			// register — and it matches what findAll() already returns when
			// the lookup throws.
			return [];
		}

		return $service->findAll($this->query(schema: $schema, filters: $filters, limit: $limit));
	}//end readObjects()

	/**
	 * Read configuration rows of a schema without RBAC and the organisation
	 * filter, or none when the register is absent (endpointOfSource()).
	 *
	 * @param string               $schema  The schema.
	 * @param array<string, mixed> $filters Extra filters.
	 * @param int                  $limit   The maximum number of objects.
	 *
	 * @return mixed The objects the object service answers.
	 */
	private function readConfiguration(string $schema, array $filters, int $limit): mixed {
		$service = $this->getObjectService();
		if ($service === null) {
			return [];
		}

		return $service->findAll($this->query(schema: $schema, filters: $filters, limit: $limit), _rbac: false, _multitenancy: false);
	}//end readConfiguration()

	/**
	 * The findAll() query for a schema of the dossiq register.
	 *
	 * @param string               $schema  The schema.
	 * @param array<string, mixed> $filters Extra filters.
	 * @param int                  $limit   The maximum number of objects.
	 *
	 * @return array{filters: array<string, mixed>, limit: int}
	 */
	private function query(string $schema, array $filters, int $limit): array {
		return [
			'filters' => array_merge(['register' => $this->getRegisterId(), 'schema' => $schema], $filters),
			'limit' => $limit,
		];
	}//end query()

	/**
	 * Normalise each object to its array form.
	 *
	 * @param array<int|string, mixed> $objects The objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function normaliseAll(array $objects): array {
		$result = [];
		foreach ($objects as $obj) {
			$result[] = $this->normalise(value: $obj);
		}

		return $result;
	}//end normaliseAll()

	/**
	 * Resolve the OR register id for dossiq from IAppConfig.
	 *
	 * @return string The register id.
	 */
	private function getRegisterId(): string {
		return $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: 'register', default: '');
	}//end getRegisterId()

	/**
	 * Resolve the ObjectService from the DI container.
	 *
	 * ADR-083 rule 1 (gate-66): this used to be a bare `$container->get()`, which
	 * declares the OpenRegister dependency NOWHERE a reader or a gate can see it —
	 * the app looked constructable without OpenRegister and then failed at the
	 * first StUF write, with a container exception rather than a stated reason.
	 *
	 * OpenRegister is genuinely OPTIONAL on this path (StUF outbound is one
	 * integration among several), so the rule's second remedy applies: establish
	 * availability first and keep the lookup. `OpenRegisterSharingGateway` in this
	 * same app already does exactly this, so this is adopting the shape the app
	 * had rather than inventing one.
	 *
	 * @return object|null The ObjectService, or null when OpenRegister is unavailable.
	 */
	private function getObjectService(): ?object {
		if ($this->appManager->isInstalled('openregister') === false) {
			$this->logger->warning(
				'Dossiq StUF: OpenRegister is not installed; the StUF register is unavailable.'
			);
			return null;
		}

		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq StUF: could not resolve OpenRegister ObjectService: ' . $e->getMessage()
			);
			return null;
		}
	}//end getObjectService()

	/**
	 * Normalise an OR result (entity, array, or JsonSerializable) to plain array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<string,mixed>
	 */
	private function normalise(mixed $value): array {
		if (is_array(value: $value) === true) {
			return $value;
		}

		if (is_object(value: $value) === true && method_exists(object_or_class: $value, method: 'jsonSerialize') === true) {
			$serialised = $value->jsonSerialize();
			if (is_array(value: $serialised) === true) {
				return $serialised;
			}
		}

		return [];
	}//end normalise()
}//end class
