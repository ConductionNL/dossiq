<?php

/**
 * Dossiq case-relation OpenRegister store.
 *
 * The only place case objects are read and written on behalf of the peer
 * relation surface. Reads resolve through the session's ObjectService, so
 * OpenRegister's per-object RBAC applies and a case the actor may not read
 * comes back as null — that null IS the access guard the callers fail closed
 * on, not an incidental "not found".
 *
 * Split out of CaseRelationService so that service keeps only the relation
 * policy while the OpenRegister register/schema resolution, the ObjectEntity
 * normalisation and the failure logging live here.
 *
 * A lookup or save that throws is logged and degraded to null / no-op rather
 * than propagating: a relation write must never take down the case operation
 * that triggered it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Relation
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
 * @spec openspec/specs/related-case-linking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Relation;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Reads and writes case objects for the peer-relation surface.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/related-case-linking/spec.md
 */
class CaseRelationStore {
	/**
	 * What the object of each schema setting is, for the log line.
	 *
	 * @var array<string, string>
	 */
	private const OBJECT_NAMES = [
		'case_schema' => 'case',
		'case_type_schema' => 'case type',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Shared OR/settings resolver.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Fetch a single case object by UUID through the session's ObjectService.
	 *
	 * Resolving via OpenRegister applies its per-object RBAC for the current
	 * user, so an unreadable case resolves to null — this is the access guard.
	 *
	 * @param string $caseUuid Case UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/related-case-linking/spec.md
	 */
	public function fetchCase(string $caseUuid): ?array {
		return $this->findObject(uuid: $caseUuid, schemaKey: 'case_schema');
	}//end fetchCase()

	/**
	 * Fetch a case type object by UUID, for the title a related case shows.
	 *
	 * @param string $caseTypeUuid Case type UUID.
	 *
	 * @return array<string, mixed>|null The case type, or null when it does not resolve.
	 *
	 * @spec openspec/specs/related-case-linking/spec.md
	 */
	public function fetchCaseType(string $caseTypeUuid): ?array {
		return $this->findObject(uuid: $caseTypeUuid, schemaKey: 'case_type_schema');
	}//end fetchCaseType()

	/**
	 * One object of the configured register by UUID, as the current user may
	 * read it; null when it is absent, unreadable or the read fails.
	 *
	 * @param string $uuid      The object UUID.
	 * @param string $schemaKey The setting naming its schema, one of OBJECT_NAMES' keys.
	 *
	 * @return array<string, mixed>|null The object, or null.
	 *
	 * @spec openspec/specs/related-case-linking/spec.md
	 */
	private function findObject(string $uuid, string $schemaKey): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue($schemaKey);
		if ($uuid === '' || $objectService === null || $register === '' || $schema === '') {
			return null;
		}

		try {
			$obj = $objectService->find($uuid, new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->debug(
				'CaseRelationService: ' . self::OBJECT_NAMES[$schemaKey] . ' lookup failed',
				['uuid' => $uuid, 'error' => $e->getMessage()]
			);
			return null;
		}

		return $this->normalizeCaseObject(object: $obj);
	}//end findObject()

	/**
	 * Persist a relation list back onto a case, JSON-encoding the field
	 * (the `relatedCases` field is a JSON-encoded string).
	 *
	 * @param array<string, mixed> $case Case object to update.
	 * @param array<int, array<string, mixed>> $relations Relation entries.
	 * @param array<string, array<int, string>>|null $typedLinks The typed
	 *        reference lists to write beside it, keyed by property name, or
	 *        null to leave them as they are.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/related-case-linking/spec.md
	 */
	public function persistRelations(array $case, array $relations, ?array $typedLinks = null): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');
		if ($register === '' || $schema === '') {
			return;
		}

		$payload = $this->relationPayload(case: $case, links: ['relations' => $relations, 'typed' => $typedLinks]);

		$this->saveRelations(store: [$objectService, $register, $schema], payload: $payload);
	}//end persistRelations()

	/**
	 * The case with its relations and typed link lists set.
	 *
	 * @param array<string, mixed> $case  Case object to update.
	 * @param array<string, mixed> $links The `relations` entries, and the `typed` link lists by property (or null).
	 *
	 * @return array<string, mixed>
	 */
	private function relationPayload(array $case, array $links): array {
		['relations' => $relations, 'typed' => $typedLinks] = $links;
		$payload = $case;
		$payload['relatedCases'] = json_encode(array_values($relations));

		// The typed lists and `relatedCases` are written in the same save, so
		// the reference OpenRegister indexes and the RGBZ list carrying the
		// clarification cannot drift apart across two writes.
		foreach (($typedLinks ?? []) as $property => $uuids) {
			$payload[$property] = array_values($uuids);
		}

		return $payload;
	}//end relationPayload()

	/**
	 * Save the case, logging a failure.
	 *
	 * @param array{0: object, 1: string, 2: string} $store   OpenRegister's object service, the register and the case schema.
	 * @param array<string, mixed>                  $payload The case to save.
	 *
	 * @return void
	 */
	private function saveRelations(array $store, array $payload): void {
		[$objectService, $register, $schema] = $store;
		try {
			$objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CaseRelationService: failed to persist relatedCases',
				['error' => $e->getMessage()]
			);
		}
	}//end saveRelations()

	/**
	 * The relation rows OpenRegister answers for a case, in one direction.
	 *
	 * `getObjectUses()` and `getObjectUsedBy()` are on `ObjectServiceInterface`
	 * (ADR-084), so this reads them in process rather than addressing our own
	 * HTTP routes, which ADR-080 D2/D3 forbids. Each row carries a `relation`
	 * block, and the half of the label pair that belongs to THAT direction is
	 * already picked in `displayLabel`.
	 *
	 * @param string $caseUuid Case UUID.
	 * @param bool $incoming True for the cases that reference this one
	 *                       (`/used`), false for the ones it references
	 *                       (`/uses`).
	 *
	 * @return array<int, array<string, mixed>> The serialised rows.
	 *
	 * @spec openspec/specs/related-case-linking/spec.md
	 */
	public function relationRows(string $caseUuid, bool $incoming): array {
		if ($caseUuid === '') {
			return [];
		}

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		try {
			$answer = $this->askOpenRegister(objectService: $objectService, ask: ['caseUuid' => $caseUuid, 'incoming' => $incoming]);
		} catch (\Throwable $e) {
			// A degradation, not a miss: OpenRegister is there and could not
			// answer. The case page keeps working without its relation groups,
			// and the warning names what could not be read.
			$this->logger->warning(
				'Dossiq: OpenRegister could not answer the relation rows for a case',
				['uuid' => $caseUuid, 'incoming' => $incoming, 'error' => $e->getMessage()]
			);
			return [];
		}

		return $this->serialisedRows(results: ($answer['results'] ?? []));
	}//end relationRows()

	/**
	 * Ask OpenRegister for one direction's rows.
	 *
	 * The object service is shared within a request and looks the case up in
	 * the table of whatever register and schema an earlier call left set; under
	 * another schema it answers nothing. So the case's own register is set
	 * first, then its schema, as OpenRegister's own uses/used controllers do.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param array{caseUuid: string, incoming: bool} $ask The case UUID, and whether to ask for the reverse direction.
	 *
	 * @return array<string, mixed> The envelope.
	 */
	private function askOpenRegister(object $objectService, array $ask): array {
		['caseUuid' => $caseUuid, 'incoming' => $incoming] = $ask;
		$register = $this->settingsService->getConfigValue('register');
		$schema   = $this->settingsService->getConfigValue('case_schema');
		if ($register !== '' && $schema !== '') {
			$objectService->setRegister($register);
			$objectService->setSchema($schema);
		}

		if ($incoming === true) {
			return $objectService->getObjectUsedBy($caseUuid);
		}

		return $objectService->getObjectUses($caseUuid);
	}//end askOpenRegister()

	/**
	 * Normalise an envelope's results to plain arrays.
	 *
	 * @param mixed $results The envelope's `results`.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function serialisedRows(mixed $results): array {
		if (is_array($results) === false) {
			return [];
		}

		$rows = [];
		foreach ($results as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end serialisedRows()

	/**
	 * Normalise an OpenRegister lookup result to a plain case array.
	 *
	 * @param mixed $object The value returned by the ObjectService.
	 *
	 * @return array<string, mixed>|null The case as an array, or null when unusable.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function normalizeCaseObject(mixed $object): ?array {
		return (new SerialisedResult())->rowOf(value: $object);
	}//end normalizeCaseObject()
}//end class
