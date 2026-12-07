<?php

/**
 * Dossiq record-import store
 *
 * The reads and writes a case-record import makes against OpenRegister: every
 * row of a source schema page by page, the case type by uuid or identifier,
 * the cases an earlier run wrote keyed by the source uuid they came from, the
 * case and its result, and the stamp on the source read back. Split from
 * CaseRecordImport so the import keeps only the order of the steps.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Import;

use OCA\Dossiq\Service\Intake\CaseCreationAnnouncer;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * OpenRegister reads and writes of a case-record import.
 *
 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
 */
class RecordImportStore {

	use SearchesObjects;

	/**
	 * One page of a listing.
	 */
	private const PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settingsService Register, schemas and OpenRegister.
	 * @param RecordCaseMapping $mapping         Reads a dot path of a case.
	 * @param ITimeFactory      $time            The moment of the stamp.
	 * @param LoggerInterface   $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly RecordCaseMapping $mapping,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every record of a declared import's source schema, or null when it could not be read.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $import        The declaration.
	 *
	 * @return array<int, array<string, mixed>>|null The records.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
	 */
	public function sources(object $objectService, array $import): ?array {
		try {
			$records = $this->listAll(
				objectService: $objectService,
				register: (string)($import['sourceRegister'] ?? ''),
				schema: (string)($import['sourceSchema'] ?? ''),
				filters: []
			);

			return $this->withLookups(objectService: $objectService, import: $import, records: $records);
		} catch (Throwable $e) {
			$this->logger->error(
				'RecordImportStore: the source records could not be read',
				['import' => (string)($import['key'] ?? ''), 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end sources()

	/**
	 * The records with every declared lookup resolved: a field declaring
	 * `lookup: {schema, field, register?}` reads a reference, and the record
	 * then carries the referenced object's `field` at that path in its place.
	 *
	 * Each looked-up schema is read once per run. A reference that names no
	 * object, or an object without the field, leaves nothing at the path, so
	 * the case gets no value rather than a bare uuid. An unreadable schema
	 * throws, so the whole run reads as unreadable and nothing is stamped.
	 *
	 * @param object                           $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed>             $import        The declaration.
	 * @param array<int, array<string, mixed>> $records       The source records.
	 *
	 * @return array<int, array<string, mixed>> The records, resolved.
	 *
	 * @spec openspec/changes/complaint-patterns-read-complaint-cases/tasks.md#task-2.1
	 */
	private function withLookups(object $objectService, array $import, array $records): array {
		foreach ((array)($import['fields'] ?? []) as $field) {
			$lookup = (array)($field['lookup'] ?? []);
			$from = (string)($field['from'] ?? '');
			if ($lookup === [] || $from === '' || str_contains($from, '.') === true) {
				continue;
			}

			$names = $this->lookupTable(objectService: $objectService, import: $import, lookup: $lookup);
			foreach ($records as $index => $record) {
				$reference = $record[$from] ?? null;
				if (is_scalar($reference) === false) {
					continue;
				}

				$records[$index][$from] = ($names[trim((string)$reference)] ?? null);
			}
		}

		return $records;
	}//end withLookups()

	/**
	 * One looked-up field of every object of a schema, keyed by the object's uuid and by its slug.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $import        The declaration, whose source register is the default.
	 * @param array<string, mixed> $lookup        `{schema, field, register?}`.
	 *
	 * @return array<string, mixed> The field's value per uuid and slug.
	 */
	private function lookupTable(object $objectService, array $import, array $lookup): array {
		$rows = $this->listAll(
			objectService: $objectService,
			register: (string)($lookup['register'] ?? ($import['sourceRegister'] ?? '')),
			schema: (string)($lookup['schema'] ?? ''),
			filters: []
		);
		$wanted = (string)($lookup['field'] ?? 'name');
		$table = [];
		foreach ($rows as $row) {
			$value = $row[$wanted] ?? null;
			if (is_scalar($value) === false || trim((string)$value) === '') {
				continue;
			}

			foreach ([$this->idOf(row: $row), (string)($row['@self']['slug'] ?? '')] as $key) {
				if ($key !== '') {
					$table[$key] = $value;
				}
			}
		}

		return $table;
	}//end lookupTable()

	/**
	 * Write the case, and the result a closed record ended with.
	 *
	 * @param object                     $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed>       $mapped        What the mapping answered.
	 * @param CaseCreationAnnouncer|null $announcer     Announces the written case; null where the
	 *                                                  container could not build one.
	 *
	 * @return string The case uuid, or '' when it was not written.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
	 */
	public function writeCase(object $objectService, array $mapped, ?CaseCreationAnnouncer $announcer = null): string {
		$register = (string)$this->settingsService->getConfigValue('register');
		try {
			$saved = $objectService->saveObject(
				object: $mapped['case'],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(
						register: $register,
						schema: $this->settingsService->getConfigValue('case_schema')
					)),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->error('RecordImportStore: the case could not be written', ['error' => $e->getMessage()]);
			return '';
		}

		$caseId = $this->savedId(saved: $saved);
		if ($caseId !== '') {
			$this->announce(objectService: $objectService, saved: $saved, announcer: $announcer);
		}

		if ($caseId !== '' && $mapped['result'] !== '') {
			$this->writeResult(objectService: $objectService, result: ['register' => $register, 'case' => $caseId, 'resultType' => $mapped['result']]);
		}

		return $caseId;
	}//end writeCase()

	/**
	 * Tell the app's listeners about the case the import wrote.
	 *
	 * The import runs as the system, and OpenRegister withholds the created
	 * event of a write in a system operation. Without it no listener that
	 * answers a new case ran: the statutory term was never bound, so every
	 * running record answered "its term could not be armed (missing)" on a
	 * live run (25 Nov 2026). The announcer sends the withheld event once,
	 * as it does for a case a resident files through the portal.
	 *
	 * @param object                     $objectService The OpenRegister ObjectService the case was written through.
	 * @param mixed                      $saved         What the write returned.
	 * @param CaseCreationAnnouncer|null $announcer     Sends the withheld created event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-an-imported-records-running-term-is-carried-onto-the-case-req-cri-003
	 */
	private function announce(object $objectService, mixed $saved, ?CaseCreationAnnouncer $announcer): void {
		if ($announcer === null) {
			$this->logger->warning('RecordImportStore: no announcer, so the imported case was written unannounced');
			return;
		}

		$announcer->announce(objectService: $objectService, saved: $saved);
	}//end announce()

	/**
	 * The uuid of a saved case: its getUuid(), else the id its array form carries.
	 *
	 * @param mixed $saved What saveObject answered.
	 *
	 * @return string The case id, or '' when it carries none.
	 */
	private function savedId(mixed $saved): string {
		$caseId = '';
		if (is_object($saved) === true && method_exists($saved, 'getUuid') === true) {
			$caseId = (string)$saved->getUuid();
		}

		if ($caseId === '') {
			$caseId = $this->idOf(row: ($this->objectToArrayOrNull(value: $saved) ?? []));
		}

		return $caseId;
	}//end savedId()

	/**
	 * The result a closed record ended with. A refusal is logged; the case stands.
	 *
	 * @param object                                                  $objectService The OpenRegister ObjectService.
	 * @param array{register: string, case: string, resultType: string} $result        The dossiq register, the case and
	 *                                                                                 the result type uuid.
	 *
	 * @return void
	 */
	private function writeResult(object $objectService, array $result): void {
		$caseId = $result['case'];
		try {
			$objectService->saveObject(
				object: ['case' => $caseId, 'resultType' => $result['resultType']],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(
						register: $result['register'],
						schema: $this->settingsService->getConfigValue('result_schema')
					)),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('RecordImportStore: the result of a closed record could not be written', ['case' => $caseId, 'error' => $e->getMessage()]);
		}
	}//end writeResult()

	/**
	 * Stamp the source, and read the stamp back: a dropped key is a refusal.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $import        The declaration.
	 * @param string               $sourceId      The source uuid.
	 * @param string               $caseId        The case it moved to.
	 *
	 * @return bool True when the source kept the stamp.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
	 */
	public function stamp(object $objectService, array $import, string $sourceId, string $caseId): bool {
		$caseField = (string)($import['stamp']['caseId'] ?? '');
		if ($caseField === '') {
			// Without a declared stamp the next run cannot tell a moved record
			// from one that never moved, so nothing counts as moved.
			return false;
		}

		$changes = [$caseField => $caseId];
		$atField = (string)($import['stamp']['at'] ?? '');
		if ($atField !== '') {
			$changes[$atField] = $this->time->getDateTime()->format(DATE_ATOM);
		}

		try {
			$stored = $this->patchObjectAsArray(
				objectService: $objectService,
				register: (string)($import['sourceRegister'] ?? ''),
				schema: (string)($import['sourceSchema'] ?? ''),
				id: $sourceId,
				changes: $changes
			);
		} catch (Throwable $e) {
			$this->logger->error('RecordImportStore: the stamp was refused', ['record' => $sourceId, 'error' => $e->getMessage()]);
			return false;
		}

		return (string)($stored[$caseField] ?? '') === $caseId;
	}//end stamp()

	/**
	 * The cases an earlier run wrote, keyed by the source uuid they came from.
	 *
	 * Filtered in PHP: OpenRegister has no filter on a nested JSON key of a
	 * magic table, so a declared `matchField` such as `a.b` cannot be asked for.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $caseType      The case type.
	 * @param array<string, mixed> $import        The declaration.
	 *
	 * @return array<string, string>|null Source uuid to case uuid; null when the cases
	 *         could not be read, which is not the same as none: importing over an
	 *         unread list would write a half-finished case a second time.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
	 */
	public function casesBySource(object $objectService, array $caseType, array $import): ?array {
		$matchField = (string)($import['matchField'] ?? '');
		if ($matchField === '') {
			return [];
		}

		try {
			$cases = $this->listAll(
				objectService: $objectService,
				register: (string)$this->settingsService->getConfigValue('register'),
				schema: (string)$this->settingsService->getConfigValue('case_schema'),
				filters: ['caseType' => $this->idOf(row: $caseType)]
			);
		} catch (Throwable $e) {
			$this->logger->warning('RecordImportStore: the existing cases could not be read', ['error' => $e->getMessage()]);
			return null;
		}

		return $this->bySource(cases: $cases, matchField: $matchField);
	}//end casesBySource()

	/**
	 * Case ids keyed by the source id each case holds in the match field.
	 *
	 * @param array<int, array<string, mixed>> $cases      The case type's cases.
	 * @param string                           $matchField The path the source id is read from.
	 *
	 * @return array<string, string>
	 */
	private function bySource(array $cases, string $matchField): array {
		$bySource = [];
		foreach ($cases as $case) {
			$sourceId = trim((string)$this->mapping->read(case: $case, path: $matchField));
			if ($sourceId !== '') {
				$bySource[$sourceId] = $this->idOf(row: $case);
			}
		}

		return $bySource;
	}//end bySource()

	/**
	 * The case type, by uuid or identifier.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $caseType      The uuid or identifier.
	 *
	 * @return array<string, mixed>|null The case type.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
	 */
	public function caseType(object $objectService, string $caseType): ?array {
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_type_schema');
		try {
			$found = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $caseType);
			// OpenRegister's find also matches a slug, and version 1 of a case type keeps the
			// identifier as its slug: a superseded version found that way gives way to the
			// version in use. One asked for by its own uuid is answered as it is.
			if ($found !== null && ($this->inUse(row: $found) === true || $this->idOf(row: $found) === $caseType)) {
				return $found;
			}

			$rows = $this->searchObjectsAsArraysUnscoped(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['identifier' => $caseType, '_limit' => 50]
			);
		} catch (Throwable $e) {
			$this->logger->warning('RecordImportStore: the case type could not be read', ['caseType' => $caseType, 'error' => $e->getMessage()]);
			return null;
		}

		return $this->versionInUse(rows: $rows);
	}//end caseType()

		/**
	 * Every case type version in use: not superseded and not a draft.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 *
	 * @return list<array<string, mixed>> The case types.
	 *
	 * @throws Throwable When the case types cannot be read: an unread list is
	 *                   not "no case type imports anything", so the caller says so.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-declared-imports-run-on-upgrade-req-cri-007
	 */
	public function caseTypesInUse(object $objectService): array {
		$rows = $this->listAll(
			objectService: $objectService,
			register: (string)$this->settingsService->getConfigValue('register'),
			schema: (string)$this->settingsService->getConfigValue('case_type_schema'),
			filters: []
		);

		return array_values(array_filter($rows, fn (array $row): bool => $this->inUse(row: $row)));
	}//end caseTypesInUse()

	/**
	 * Whether a case type version is in use: not superseded and not a draft.
	 *
	 * @param array<string, mixed> $row The case type.
	 *
	 * @return bool True when in use.
	 */
	private function inUse(array $row): bool {
		return trim((string)($row['supersededBy'] ?? '')) === '' && ($row['isDraft'] ?? false) !== true;
	}//end inUse()

/**
	 * Of the versions that share an identifier, the one new cases get: the
	 * newest published version nothing has superseded, else the first row.
	 *
	 * @param array<int, array<string, mixed>> $rows The versions.
	 *
	 * @return array<string, mixed>|null The version in use, or null when there is none.
	 *
	 * @spec openspec/changes/woo-five-steps/specs/case-type-version-chain/spec.md#requirement-the-woo-request-case-type-has-a-second-version-with-five-steps
	 */
	private function versionInUse(array $rows): ?array {
		$current = array_values(
			array_filter(
				$rows,
				fn (array $row): bool => $this->inUse(row: $row)
			)
		);
		usort($current, static fn (array $left, array $right): int => ((int)($right['version'] ?? 0) <=> (int)($left['version'] ?? 0)));

		return ($current[0] ?? ($rows[0] ?? null));
	}//end versionInUse()

	/**
	 * Every row of one schema, page by page.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param string               $register      Register id or slug.
	 * @param string               $schema        Schema id or slug.
	 * @param array<string, mixed> $filters       Equality filters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
	 */
	public function listAll(object $objectService, string $register, string $schema, array $filters): array {
		$collected = ['rows' => [], 'seen' => []];
		$offset = 0;
		do {
			$page = $this->searchObjectsAsArraysUnscoped(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: $filters + ['_limit' => self::PAGE, '_offset' => $offset]
			);
			if ($this->absorb(page: $page, collected: $collected) === false) {
				return $collected['rows'];
			}

			$offset += self::PAGE;
			$full = (count($page) >= self::PAGE);
		} while ($full === true);

		return $collected['rows'];
	}//end listAll()

	/**
	 * Add one page's rows to what was collected; false when the page repeats a row already seen.
	 *
	 * @param array<int, array<string, mixed>>                                 $page      The page.
	 * @param array{rows: array<int, array<string, mixed>>, seen: array<string, bool>} $collected The rows so far and the
	 *                                                                                  ids seen, extended in place.
	 *
	 * @return bool True when every row was new.
	 */
	private function absorb(array $page, array &$collected): bool {
		foreach ($page as $row) {
			$id = $this->idOf(row: $row);
			if ($id !== '' && isset($collected['seen'][$id]) === true) {
				// A store that ignores the offset answers the same page again.
				return false;
			}

			$collected['seen'][$id] = true;
			$collected['rows'][] = $row;
		}

		return true;
	}//end absorb()

	/**
	 * A row's uuid, wherever the store put it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid, or ''.
	 *
	 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
	 */
	public function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['@self']['id'] ?? ($row['uuid'] ?? '')));
	}//end idOf()
}//end class
