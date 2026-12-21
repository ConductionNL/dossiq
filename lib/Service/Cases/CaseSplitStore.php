<?php

/**
 * Dossiq case split store.
 *
 * Where a split reads and writes: the register and the schema, the uuid a row
 * carries under either of its two keys, and the case itself with the refusal
 * an unreadable one earns.
 *
 * Split out of {@see CaseSplitExecutor}, which was over its complexity
 * ceiling. What is left there is what a split DOES; what moved here is where
 * it looks.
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

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Custody\DossierRegister;
use OCA\Dossiq\Service\Custody\ReadsDossierRows;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;
use Throwable;

/**
 * Where a case split reads and writes.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseSplitStore {

	use ReadsDossierRows;
	use SearchesObjects;

	/**
	 * The register and the configured schemas, read and refused the one shared way.
	 *
	 * @var DossierRegister
	 */
	private readonly DossierRegister $dossierRegister;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param CaseMoveLedger  $ledger          The status engine's write step, for the second case's status.
	 */
	public function __construct(
		SettingsService $settingsService,
		private readonly CaseMoveLedger $ledger,
	) {
		$this->dossierRegister = new DossierRegister(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Move a stored case into a status through the status engine's write step, and record it.
	 *
	 * The case is saved as the acting user, so their rights on the case type
	 * apply. Transition guards are not consulted: the move carries the status
	 * a case already held over to the case split from it.
	 *
	 * @param array<string, mixed>  $case The stored case.
	 * @param array<string, string> $move `toStatus`, `label` and `actor`.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws RuntimeException When the case cannot be saved or the move cannot be recorded.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	public function enterStatus(array $case, array $move): array {
		$caseId = $this->uuidOf(row: $case);
		$closed = $this->ledger->close(case: $case, caseId: $caseId, toStatus: $move['toStatus'], resultTypeId: null);
		[$saved] = $this->ledger->save(case: $closed, toStatus: $move['toStatus']);
		$this->ledger->record(
			caseId: $caseId,
			move: $move + [
				'fromStatus' => (string)($case['status'] ?? ''),
				'comment' => null,
				'evaluatedGuards' => [],
				'noWorkflowTemplate' => true,
			],
		);

		return $saved;
	}//end enterStatus()

	/**
	 * Refuse, before the second case is opened, a status it could not be moved into.
	 *
	 * A closing status needs a result when the case type declares results, and
	 * a split has none to give. The engine's own close step answers that
	 * without writing anything, because no result is named.
	 *
	 * @param array<string, mixed> $source The case being split.
	 *
	 * @return void
	 *
	 * @throws RefusedException `result-type-required` when that status closes a case with a result,
	 *         or `split-unwritable` when the status could not be checked. Nothing is opened either way.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	public function refuseUnreachableStatus(array $source): void {
		$status = trim((string)($source['status'] ?? ''));
		if ($status === '') {
			return;
		}

		try {
			$this->ledger->close(case: ['caseType' => (string)($source['caseType'] ?? '')], caseId: '', toStatus: $status, resultTypeId: null);
		} catch (RefusedException $refused) {
			throw $this->closedWithResultRefusal(refused: $refused);
		} catch (Throwable $e) {
			throw $this->statusUncheckedRefusal(error: $e);
		}
	}//end refuseUnreachableStatus()

	/**
	 * The refusal of a split whose status closes a case only with a result.
	 *
	 * @param RefusedException $refused The engine's refusal.
	 *
	 * @return RefusedException The refusal to throw.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	private function closedWithResultRefusal(RefusedException $refused): RefusedException {
		return new RefusedException(
			rule: $refused->getRule(),
			sentence: 'This case is closed, and its case type closes a case only with a result, so it cannot be split.'
				. ' Nothing was opened or moved.',
			status: $refused->getStatus(),
			previous: $refused,
		);
	}//end closedWithResultRefusal()

	/**
	 * The refusal of a split whose status could not be checked.
	 *
	 * @param Throwable $error Why the check failed.
	 *
	 * @return RefusedException The refusal to throw.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	private function statusUncheckedRefusal(Throwable $error): RefusedException {
		return new RefusedException(
			rule: CaseSplitExecutor::UNWRITABLE,
			sentence: 'We could not check the status of this case, so it was not split. Nothing was opened or moved.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $error,
		);
	}//end statusUncheckedRefusal()

	/**
	 * Remove a second case that could not take over the status of the first, or else mark it.
	 *
	 * @param array<string, mixed> $newCase The second case as stored.
	 *
	 * @return string What the handler is told: what was left behind, and that nothing was moved.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	public function undoSecondCase(array $newCase): string {
		$caseId = $this->uuidOf(row: $newCase);
		if ($this->discardCase(caseId: $caseId) === true) {
			return 'The second case could not take over the status of the first, so it was removed again. Nothing was moved.';
		}

		$number = trim((string)($newCase['identifier'] ?? $caseId));
		if ($this->markFailedSplit(case: $newCase) === true) {
			return 'The second case ' . $number . ' could not take over the status of the first and could not be removed.'
				. ' It is titled as a failed split; remove it. Nothing was moved.';
		}

		return 'The second case ' . $number . ' could not take over the status of the first,'
			. ' and could not be removed or marked. Remove it by hand. Nothing was moved.';
	}//end undoSecondCase()

	/**
	 * Remove a case a failed split opened, with any status record written for it.
	 *
	 * Runs with the handler's own rights. Returns false rather than throwing,
	 * so the caller can say what is left behind.
	 *
	 * @param string $caseId The case to remove.
	 *
	 * @return bool True when the case is gone.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	private function discardCase(string $caseId): bool {
		try {
			[$objectService, $register] = $this->context();
			$this->deleteStatusRecords(objectService: $objectService, register: $register, caseId: $caseId);

			return ($this->deleteRow(objectService: $objectService, target: ['case_schema', $caseId], register: $register) !== false);
		} catch (Throwable) {
			return false;
		}
	}//end discardCase()

	/**
	 * Delete every status record written for a case.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $register      The register.
	 * @param string $caseId        The case.
	 *
	 * @return void
	 */
	private function deleteStatusRecords(object $objectService, string $register, string $caseId): void {
		$schemaKey = 'status_record_schema';
		$records = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $this->schema(key: $schemaKey),
			filters: ['case' => $caseId],
		);
		foreach ($records as $record) {
			$this->deleteRow(objectService: $objectService, target: [$schemaKey, $this->uuidOf(row: $record)], register: $register);
		}
	}//end deleteStatusRecords()

	/**
	 * Delete one stored row.
	 *
	 * @param object                $objectService OpenRegister's object service.
	 * @param array{0: string, 1: string} $target  The schema key and the uuid of the row.
	 * @param string                $register      The register.
	 *
	 * @return mixed What the object service answered.
	 */
	private function deleteRow(object $objectService, array $target, string $register): mixed {
		[$schemaKey, $uuid] = $target;
		$where = new ObjectFindTarget(register: $register, schema: $this->schema(key: $schemaKey));

		return $objectService->deleteObject(new ObjectDeletion(uuid: $uuid, target: $where));
	}//end deleteRow()

	/**
	 * Save a case row under its own uuid.
	 *
	 * @param array<string, mixed> $case The case as stored.
	 *
	 * @return void
	 */
	private function saveCaseRow(array $case): void {
		[$objectService, $register] = $this->context();
		$this->saveObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $this->schema(key: 'case_schema'),
			object: $case,
			uuid: $this->uuidOf(row: $case),
		);
	}//end saveCaseRow()

	/**
	 * Title a case a failed split opened and could not remove, so a handler finds it.
	 *
	 * @param array<string, mixed> $case The case as stored.
	 *
	 * @return bool True when the title was written.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	private function markFailedSplit(array $case): bool {
		$case['title'] = 'Failed split: ' . (string)($case['title'] ?? '');
		try {
			$this->saveCaseRow(case: $case);

			return true;
		} catch (Throwable) {
			return false;
		}
	}//end markFailedSplit()

	/**
	 * The stored case, or a refusal.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @throws RefusedException When it cannot be read.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function requireCase(string $caseId): array {
		return $this->dossierRegister->requireCase(
			caseId: $caseId,
			rule: CaseSplitExecutor::CASE_UNREADABLE,
			sentence: 'We could not read that case, so it was not split.',
		);
	}//end requireCase()

	/**
	 * The stored rows of one part of a case.
	 *
	 * @param array<string, string> $source The part's schema key and the key that names its case.
	 * @param string                $caseId The case being split.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function rowsOfPart(array $source, string $caseId): array {
		[$objectService, $register] = $this->context();

		return $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $this->schema(key: $source['schema']),
			filters: [$source['key'] => $caseId, '_limit' => CaseSplitExecutor::PAGE_SIZE],
		);
	}//end rowsOfPart()

	/**
	 * Read one case type.
	 *
	 * @param string $caseTypeId The case type's id.
	 *
	 * @return array<string, mixed>|null The case type.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function caseType(string $caseTypeId): ?array {
		[$objectService, $register] = $this->context();

		return $this->findObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $this->schema(key: 'case_type_schema'),
			id: $caseTypeId,
		);
	}//end caseType()

	/**
	 * Save a case row.
	 *
	 * @param array<string, string> $payload The case.
	 *
	 * @return array<string, mixed>|null The stored case.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function writeCase(array $payload): ?array {
		[$objectService, $register] = $this->context();

		return $this->saveObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $this->schema(key: 'case_schema'),
			object: $payload,
		);
	}//end writeCase()

	/**
	 * Save one stored row on a schema of the register, updating it when a uuid is given.
	 *
	 * @param array<string, mixed> $payload   The row, without its ids.
	 * @param string               $schemaKey The schema's key.
	 * @param string|null          $uuid      The row to update, or null to create one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function writeRow(array $payload, string $schemaKey, ?string $uuid=null): void {
		[$objectService, $register] = $this->context();
		$objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $this->schema(key: $schemaKey)),
				uuid: $uuid
			)
		);
	}//end writeRow()

	/**
	 * The recorded move that enters the original's status on the second case.
	 *
	 * @param array<string, mixed> $move   The case being split (`source`) and who split it (`actor`).
	 * @param string               $status The status the original held.
	 *
	 * @return array<string, string> The move.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function statusMove(array $move, string $status): array {
		$source = $move['source'];
		$origin = trim((string)($source['identifier'] ?? $this->uuidOf(row: $source)));

		return ['toStatus' => $status, 'label' => 'Split from ' . $origin, 'actor' => (string)$move['actor']];
	}//end statusMove()

}//end class
