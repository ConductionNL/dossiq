<?php

/**
 * Dossiq case merge store.
 *
 * Where a merge reads and writes: the configured register, the `case` schema
 * and the schema behind any slug the merge rule names, the case itself, the
 * rows that hang off it, and the uuid behind a reference OpenRegister may hand
 * back either bare or extended.
 *
 * Split out of {@see \OCA\Dossiq\Service\CaseMergeService}, which was over its
 * complexity ceiling. What is left there is what a merge DECIDES and DOES;
 * what moved here is where it looks and what it writes. Every method that used
 * to swallow a Throwable and log it still does, on the same logger, so a
 * failed read is still a null and a failed write is still a false.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use OCA\Dossiq\Service\Support\ReferencedUuid;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Where a case merge reads and writes.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseMergeStore {

	use SearchesObjects;

	/**
	 * The register every dossiq schema lives in.
	 */
	private const REGISTER_CONFIG_KEY = 'register';

	/**
	 * The `case` schema's config key.
	 */
	private const CASE_SCHEMA_CONFIG_KEY = 'case_schema';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register and schema ids, and the object service.
	 * @param LoggerInterface $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read a case as an array.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null The case, or null when it cannot be read.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function readCase(string $caseId): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->registerId();
		$schema = $this->caseSchemaId();
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		try {
			return $this->findObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $caseId
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: case "' . $caseId . '" could not be read: ' . $e->getMessage());
			return null;
		}
	}//end readCase()

	/**
	 * The case this one was merged into, read as the system, or ''.
	 *
	 * Following a merge chain needs only each link's `mergedInto`, and it is
	 * followed for callers who cannot read the case: an applicant on the
	 * public status page has no session, and the mail intake runs without a
	 * user. Only the next id leaves this method, never the case.
	 *
	 * @param string $caseId The case.
	 *
	 * @return string The case it was merged into, or ''.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
	 */
	public function mergedIntoOf(string $caseId): string {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->registerId();
		$schema = $this->caseSchemaId();
		if ($objectService === null || $register === '' || $schema === '') {
			return '';
		}

		try {
			$case = $this->findObjectAsArrayUnscoped(objectService: $objectService, register: $register, schema: $schema, id: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: case "' . $caseId . '" could not be read: ' . $e->getMessage());
			return '';
		}

		return $this->referencedId(value: ($case['mergedInto'] ?? null));
	}//end mergedIntoOf()

	/**
	 * Write a few fields onto a case, as the system.
	 *
	 * What a merge writes on a case (`mergedInto`, `mergeRelinked`) is
	 * declared `readOnly` on the case schema: no client may write it, and
	 * OpenRegister refuses a readOnly change outside a system operation
	 * ("Cannot modify readOnly properties"). This store is their writer, and
	 * every value is one CaseMergeService computed, never request data.
	 *
	 * @param string               $caseId  The case uuid.
	 * @param array<string, mixed> $changes The fields to write.
	 *
	 * @return bool True when the write landed.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-two-cases-merge-into-one-through-the-platform-req-cm-37
	 */
	public function patchCase(string $caseId, array $changes): bool {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->registerId();
		$schemaId = $this->caseSchemaId();
		if ($objectService === null || $register === '' || $schemaId === '') {
			return false;
		}

		return $this->patchedAsSystem(row: [$objectService, $register, $schemaId, $caseId], changes: $changes);
	}//end patchCase()

	/**
	 * Write a few fields onto one row of any dossiq schema.
	 *
	 * @param string               $schemaId The schema id.
	 * @param string               $id       The row uuid.
	 * @param array<string, mixed> $changes  The fields to write.
	 *
	 * @return bool True when the write landed.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function patchRow(string $schemaId, string $id, array $changes): bool {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->registerId();
		if ($objectService === null || $register === '' || $schemaId === '') {
			return false;
		}

		return $this->patched(row: [$objectService, $register, $schemaId, $id], changes: $changes);
	}//end patchRow()

	/**
	 * Write the fields onto the row, logging a refused write.
	 *
	 * @param array{0: object, 1: string, 2: string, 3: string} $row     The object service, the register id, the schema id and the row uuid.
	 * @param array<string, mixed>                               $changes The fields to write.
	 *
	 * @return bool True when the write landed.
	 */
	private function patched(array $row, array $changes): bool {
		[$objectService, $register, $schemaId, $id] = $row;

		return $this->landed(
			id: $id,
			write: fn (): ?array => $this->patchObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schemaId,
				id: $id,
				changes: $changes
			)
		);
	}//end patched()

	/**
	 * Write the fields onto the row as a system operation, logging a refused write.
	 *
	 * For fields the schema declares readOnly, which OpenRegister refuses
	 * outside a system operation.
	 *
	 * @param array{0: object, 1: string, 2: string, 3: string} $row     The object service, the register id, the schema id and the row uuid.
	 * @param array<string, mixed>                               $changes The fields to write.
	 *
	 * @return bool True when the write landed.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-two-cases-merge-into-one-through-the-platform-req-cm-37
	 */
	private function patchedAsSystem(array $row, array $changes): bool {
		[$objectService, $register, $schemaId, $id] = $row;

		return $this->landed(
			id: $id,
			write: fn (): ?array => $this->patchObjectAsSystem(
				source: [$objectService, $register, $schemaId],
				id: $id,
				changes: $changes
			)
		);
	}//end patchedAsSystem()

	/**
	 * Whether a write landed, logging a refused one.
	 *
	 * @param string                       $id    The row uuid, for the log.
	 * @param callable(): (array|null)     $write The write.
	 *
	 * @return bool True when the write answered a stored row.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-two-cases-merge-into-one-through-the-platform-req-cm-37
	 */
	private function landed(string $id, callable $write): bool {
		try {
			return $write() !== null;
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: a merge write on "' . $id . '" failed: ' . $e->getMessage()
			);
			return false;
		}
	}//end landed()

	/**
	 * Every row of a schema that points at one case.
	 *
	 * @param string               $schemaId The schema id.
	 * @param array<string, mixed> $filters  The field filter.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function rowsFor(string $schemaId, array $filters): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->registerId();
		if ($objectService === null || $register === '') {
			return [];
		}

		try {
			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schemaId,
				filters: $filters
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: a merge read failed: ' . $e->getMessage());
			return [];
		}
	}//end rowsFor()

	/**
	 * The configured schema id behind a schema slug.
	 *
	 * @param string $slug The schema slug as the register declares it.
	 *
	 * @return string The id, empty when the slug is unknown or unconfigured.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function schemaId(string $slug): string {
		$configKey = (string)(SchemaSlugMap::SLUG_TO_CONFIG_KEY[$slug] ?? '');
		if ($configKey === '') {
			return '';
		}

		return (string)$this->settingsService->getConfigValue($configKey);
	}//end schemaId()

	/**
	 * The uuid behind a reference, which OpenRegister hands back either as the
	 * bare id or as the extended object it points at.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string The uuid, empty when there is none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function referencedId(mixed $value): string {
		return (new ReferencedUuid())->inReference(value: $value);
	}//end referencedId()

	/**
	 * The configured register id.
	 *
	 * @return string The id, empty when unconfigured.
	 */
	private function registerId(): string {
		return (string)$this->settingsService->getConfigValue(self::REGISTER_CONFIG_KEY);
	}//end registerId()

	/**
	 * The configured `case` schema id.
	 *
	 * @return string The id, empty when unconfigured.
	 */
	private function caseSchemaId(): string {
		return (string)$this->settingsService->getConfigValue(self::CASE_SCHEMA_CONFIG_KEY);
	}//end caseSchemaId()

}//end class
