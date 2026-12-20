<?php

/**
 * Dossiq sub-case Service
 *
 * Backend support for parent-child case relations: efficient sub-case
 * lookup, batch counts (used by the case list to avoid N+1 queries), parent
 * fetch with metadata, deletion safeguards, and constraint validation
 * against `caseType.subCaseTypes`.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\SubCaseServiceInterface;
use OCA\Dossiq\Service\SubCase\CaseObjectReader;
use OCA\Dossiq\Service\SubCase\SubCaseDeriver;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Service for parent-child (deelzaak) case relations.
 *
 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T01
 */
class SubCaseService implements SubCaseServiceInterface {

	use SearchesObjects;

	/**
	 * Reads a configured schema, or answers an empty list when it cannot.
	 *
	 * @var ConfiguredSchemaRows
	 */
	private readonly ConfiguredSchemaRows $rows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Shared OR/settings resolver.
	 * @param LoggerInterface $logger Logger.
	 * @param CaseObjectReader $caseReader Single-object case/caseType lookups.
	 * @param SubCaseDeriver $deriver Creates a sub-case as a derivation of its parent.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly CaseObjectReader $caseReader,
		private readonly SubCaseDeriver $deriver,
	) {
		$this->rows = new ConfiguredSchemaRows(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Create a sub-case as a derivation of its parent.
	 *
	 * The guards run first and unchanged: a sub-case that may not be created is
	 * not created, whatever the parent would have passed down. Only then does
	 * OpenRegister derive it, which is what applies the inheritance the case
	 * schema declares on `parentCase` and records what the child took.
	 *
	 * This exists because the modal used to save an ordinary case with
	 * `parentCase` filled in. That creates the hierarchy and nothing else: no
	 * inherited confidentiality, no inherited handler, and no record of either.
	 * A sub-case that quietly starts more open than its parent is a disclosure,
	 * and nothing in the old path could have shown it happening.
	 *
	 * @param string $parentCaseUuid Parent case UUID.
	 * @param string $childCaseTypeId The sub-case's case type.
	 * @param array<string, mixed> $childData The sub-case as the form filled it in.
	 *
	 * @return array{ok: bool, reason?: string, object?: array<string, mixed>, inherited?: array<string, mixed>, inheritanceApplied?: bool}
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	#[Override]
	public function createSubCase(string $parentCaseUuid, string $childCaseTypeId, array $childData): array {
		$refusal = $this->validateCreate(
			parentCaseUuid: $parentCaseUuid,
			childCaseTypeId: $childCaseTypeId
		);
		if ($refusal['ok'] === false) {
			return $refusal;
		}

		$childData['caseType'] = $childCaseTypeId;

		return $this->deriver->derive(parentCaseUuid: $parentCaseUuid, childData: $childData);
	}//end createSubCase()

	/**
	 * Fetch every sub-case linked to the given parent.
	 *
	 * @param string $parentCaseUuid Parent case UUID.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T01
	 */
	#[Override]
	public function listSubCases(string $parentCaseUuid): array {
		if ($parentCaseUuid === '') {
			return [];
		}

		return $this->rows->search(
			schemaKey: 'case_schema',
			filters: [
				'parentCase' => $parentCaseUuid,
				'_limit' => 200,
			]
		);
	}//end listSubCases()

	/**
	 * Single-query sub-case counts keyed by parent UUID.
	 *
	 * The frontend case list calls this once per page so badge rendering
	 * never fires N independent network requests.
	 *
	 * @param array<int, string> $parentUuids Parent case UUIDs to count.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T03
	 */
	#[Override]
	public function getSubCaseCounts(array $parentUuids): array {
		$counts = $this->initialiseCountBuckets(parentUuids: $parentUuids);
		if ($counts === []) {
			return [];
		}

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return $counts;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');
		if (empty($register) === true || empty($schema) === true) {
			return $counts;
		}

		// OR pre-filter on `parentCase != null`; we still need to bucket by parent
		// in PHP because OR doesn't expose a native group-by here, but it's one
		// round trip rather than N.
		$rows = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: [
				'_limit' => 5000,
				// Limit to children of the requested parents to keep the page small.
				'parentCase' => array_keys($counts),
			],
		);

		return $this->tallyByParent(rows: $rows, counts: $counts);
	}//end getSubCaseCounts()

	/**
	 * Add each sub-case row to the bucket of its parent.
	 *
	 * @param array<int, array<string, mixed>> $rows   The sub-case rows.
	 * @param array<string, int>               $counts The buckets, keyed by parent UUID.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T03
	 */
	private function tallyByParent(array $rows, array $counts): array {
		foreach ($rows as $row) {
			$parent = (string)($row['parentCase'] ?? '');
			if ($parent !== '' && isset($counts[$parent]) === true) {
				$counts[$parent]++;
			}
		}

		return $counts;
	}//end tallyByParent()

	/**
	 * Seed a zero count for every usable parent UUID, dropping non-string and empty entries.
	 *
	 * @param array<int, string> $parentUuids Parent case UUIDs to count.
	 *
	 * @return array<string, int> Zero-valued buckets, keyed by parent UUID.
	 */
	private function initialiseCountBuckets(array $parentUuids): array {
		$counts = [];
		foreach ($parentUuids as $uuid) {
			if (is_string($uuid) === true && $uuid !== '') {
				$counts[$uuid] = 0;
			}
		}

		return $counts;
	}//end initialiseCountBuckets()

	/**
	 * Fetch the PARENT of a sub-case, by dereferencing the child's
	 * `parentCase` relation.
	 *
	 * The argument is the CHILD (sub-case) UUID — this method loads that
	 * child, reads its `parentCase` field, and returns the case it points
	 * at. Returns null when the child has no parent (it is not a sub-case),
	 * when the referenced parent no longer exists, or when the reference is
	 * self-pointing (a data-integrity guard so we never echo the child back
	 * as its own parent).
	 *
	 * @param string $childCaseUuid Sub-case (child) UUID.
	 *
	 * @return array<string, mixed>|null The parent case, or null.
	 *
	 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T02
	 */
	#[Override]
	public function getParentCase(string $childCaseUuid): ?array {
		if ($childCaseUuid === '') {
			return null;
		}

		$child = $this->caseReader->fetchCaseById(caseUuid: $childCaseUuid);
		if ($child === null) {
			return null;
		}

		$parentRef = $this->caseReader->extractParentReference(case: $child);
		if ($parentRef === '' || $parentRef === $childCaseUuid) {
			// No parent (not a sub-case) or a self-reference — nothing to
			// dereference. Never return the child as its own parent.
			return null;
		}

		return $this->caseReader->fetchCaseById(caseUuid: $parentRef);
	}//end getParentCase()

	/**
	 * Validate that creating a sub-case is allowed.
	 *
	 * Rules (matched against the spec acceptance criteria):
	 *   1. Parent must exist.
	 *   2. Parent must not itself be a sub-case (no grandparenting).
	 *   3. Parent must not be closed (`endDate` null).
	 *   4. The chosen child caseType must appear in the parent caseType's
	 *      `subCaseTypes` allow-list.
	 *
	 * @param string $parentCaseUuid Parent UUID.
	 * @param string $childCaseTypeId Child caseType id/slug.
	 *
	 * @return array{ok: bool, reason?: string}
	 *
	 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T08
	 */
	#[Override]
	public function validateCreate(string $parentCaseUuid, string $childCaseTypeId): array {
		// `validateCreate` receives the PARENT's own UUID (the proposed
		// parent of a new sub-case), so fetch that case directly rather than
		// dereferencing a `parentCase` relation.
		$parent = $this->caseReader->fetchCaseById(caseUuid: $parentCaseUuid);
		if ($parent === null) {
			return ['ok' => false, 'reason' => 'parent_not_found'];
		}

		$reason = $this->parentRefusal(parent: $parent, childCaseTypeId: $childCaseTypeId);
		if ($reason !== '') {
			return ['ok' => false, 'reason' => $reason];
		}

		return ['ok' => true];
	}//end validateCreate()

	/**
	 * Why the parent cannot take this sub-case, '' when it can.
	 *
	 * @param array<string, mixed> $parent          The parent case.
	 * @param string               $childCaseTypeId Child caseType id/slug.
	 *
	 * @return string The reason, or ''.
	 */
	private function parentRefusal(array $parent, string $childCaseTypeId): string {
		if (empty($parent['parentCase']) === false) {
			return 'grandparenting_forbidden';
		}

		if (empty($parent['endDate']) === false) {
			return 'parent_closed';
		}

		$parentCaseTypeId = (string)($parent['caseType'] ?? '');
		if ($parentCaseTypeId === '') {
			return 'parent_missing_case_type';
		}

		return $this->subCaseTypeRefusal(parentCaseTypeId: $parentCaseTypeId, childCaseTypeId: $childCaseTypeId);
	}//end parentRefusal()

	/**
	 * Why the parent's case type does not allow the child case type, '' when it does.
	 *
	 * @param string $parentCaseTypeId The parent's caseType id.
	 * @param string $childCaseTypeId  Child caseType id/slug.
	 *
	 * @return string The reason, or ''.
	 */
	private function subCaseTypeRefusal(string $parentCaseTypeId, string $childCaseTypeId): string {
		$parentCaseType = $this->caseReader->loadCaseType(caseTypeId: $parentCaseTypeId);
		if ($parentCaseType === null) {
			return 'parent_case_type_not_found';
		}

		$allowed = (array)($parentCaseType['subCaseTypes'] ?? []);
		if ($allowed === [] || in_array($childCaseTypeId, $allowed, true) === false) {
			return 'case_type_not_allowed';
		}

		return '';
	}//end subCaseTypeRefusal()

	/**
	 * Unlink every sub-case of the given parent — used by the delete-with-children
	 * confirmation flow to leave orphans accessible at the registry level.
	 *
	 * ⚠️ This is a synchronous fan-out of `saveObject()` on the request path,
	 * the `openregister#2420` shape (procest#793). Two things are true about it
	 * and they pull in opposite directions, so read both before "just deferring
	 * it to a background job":
	 *
	 * 1. The cost is real. Each iteration is a full OpenRegister save —
	 *    validation, shard write, event dispatch, every registered listener on
	 *    `ObjectUpdatedEvent`. gate-61 cannot see this because it inspects
	 *    post-event listeners and this is a plain service seam.
	 * 2. **The caller cannot tolerate deferral as-is.**
	 *    `DeelzaakDeleteWarningModal::confirmDelete()` awaits this call and then
	 *    deletes the parent. Enqueue-and-return would delete the parent while
	 *    the children still point at it, so the "orphans survive" guarantee
	 *    (REQ-DZS-006-B) would be broken by the very fix meant to protect it.
	 *    That modal is gone, and CaseDeleteGuardListener now refuses deleting a
	 *    case while any sub-case names it, so a deferred unlink can no longer
	 *    orphan anything: above SubCaseUnlinkJob::SYNC_LIMIT sub-cases the
	 *    controller queues SubCaseUnlinkJob, which calls this method as the
	 *    background service account (#793).
	 *
	 * What IS fixed here, because it is a correctness bug rather than a
	 * performance one: the previous implementation took `listSubCases()`'s
	 * `_limit => 200` page and reported plain success. A parent with more than
	 * 200 sub-cases had the remainder silently left linked, and the caller then
	 * deleted the parent — orphaning them under a dead reference while the API
	 * answered `200 OK`. Failures inside the loop were swallowed the same way.
	 * This now pages to exhaustion and reports what actually happened, so the
	 * caller can refuse to delete a parent whose children are not all detached.
	 *
	 * @param string $parentCaseUuid Parent UUID.
	 *
	 * @return array{unlinked: int, failed: int, total: int, complete: bool}
	 *                                                                       `complete` is true only when every sub-case was detached.
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	#[Override]
	public function unlinkSubCases(string $parentCaseUuid): array {
		$empty = ['unlinked' => 0, 'failed' => 0, 'total' => 0, 'complete' => true];

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return $empty;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');
		if (empty($register) === true || empty($schema) === true) {
			return $empty;
		}

		$progress = $this->unlinkAllPages(
			target: new SubCaseUnlinkTarget(parentCaseUuid: $parentCaseUuid, objectService: $objectService, register: $register, schema: $schema)
		);

		return $this->unlinkResult(parentCaseUuid: $parentCaseUuid, progress: $progress);
	}//end unlinkSubCases()

	/**
	 * Detach every sub-case of a parent, page by page, until a page brings nothing new.
	 *
	 * @param SubCaseUnlinkTarget $target The parent and where its sub-cases are stored.
	 *
	 * @return array{unlinked: int, failed: int, total: int} What was detached, what failed, and how many were seen.
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	private function unlinkAllPages(SubCaseUnlinkTarget $target): array {
		$unlinked = 0;
		$failed = 0;

		// Page to exhaustion. Each page re-queries the SAME filter, and a
		// successful unlink drops that record out of the result set, so the next
		// query returns the next batch. A record whose save FAILS stays in the
		// set, so it would be handed back on every subsequent page — which both
		// spins forever and double-counts. `$seen` makes each sub-case count
		// exactly once and turns "a page containing nothing new" into the
		// termination condition.
		$seen = [];
		while (true) {
			$page = $this->listSubCases(parentCaseUuid: $target->parentCaseUuid);
			if ($page === []) {
				break;
			}

			$outcome = $this->unlinkPage(page: $page, target: $target, seen: $seen);

			$unlinked += $outcome['unlinked'];
			$failed += $outcome['failed'];

			if ($outcome['sawSomethingNew'] === false) {
				break;
			}
		}//end while

		return ['unlinked' => $unlinked, 'failed' => $failed, 'total' => count($seen)];
	}//end unlinkAllPages()

	/**
	 * The unlink result, logged as an error when any sub-case stayed linked.
	 *
	 * @param string                                         $parentCaseUuid Parent UUID.
	 * @param array{unlinked: int, failed: int, total: int} $progress       Sub-cases detached, failed and seen.
	 *
	 * @return array{unlinked: int, failed: int, total: int, complete: bool} The result.
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	private function unlinkResult(string $parentCaseUuid, array $progress): array {
		$unlinked = $progress['unlinked'];
		$failed = $progress['failed'];
		$total = $progress['total'];
		if ($failed > 0) {
			$this->logger->error(
				'Sub-case unlink did not complete; the parent must not be deleted',
				['parent' => $parentCaseUuid, 'unlinked' => $unlinked, 'failed' => $failed]
			);
		}

		return [
			'unlinked' => $unlinked,
			'failed' => $failed,
			'total' => $total,
			'complete' => ($failed === 0),
		];
	}//end unlinkResult()

	/**
	 * Detach one page of sub-cases, skipping any already attempted.
	 *
	 * @param array<int, array<string, mixed>> $page   The page of rows.
	 * @param SubCaseUnlinkTarget              $target The parent, for logging, and where its sub-cases are stored.
	 * @param array<string, bool>              $seen   Ids already attempted, updated in place.
	 *
	 * @return array{unlinked: int, failed: int, sawSomethingNew: bool} The page outcome.
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	private function unlinkPage(array $page, SubCaseUnlinkTarget $target, array &$seen): array {
		$counts          = ['unlinked' => 0, 'failed' => 0];
		$sawSomethingNew = false;
		foreach ($page as $subCase) {
			$id = (string)($subCase['id'] ?? '');
			if ($id === '' || isset($seen[$id]) === true) {
				continue;
			}

			$seen[$id] = true;
			$sawSomethingNew = true;
			$counts[$this->unlinkOne(subCase: $subCase, target: $target)]++;
		}

		return $counts + ['sawSomethingNew' => $sawSomethingNew];
	}//end unlinkPage()

	/**
	 * Clear one sub-case's parent; a failed save is logged and counted, not thrown.
	 *
	 * @param array<string, mixed> $subCase The sub-case row.
	 * @param SubCaseUnlinkTarget  $target  The parent, for logging, and where its sub-cases are stored.
	 *
	 * @return string 'unlinked' or 'failed'.
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	private function unlinkOne(array $subCase, SubCaseUnlinkTarget $target): string {
		$payload = array_merge($subCase, ['parentCase' => null]);
		try {
			$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: $target->register, schema: $target->schema));
			$target->objectService->saveObject(object: $payload, options: $options);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Failed to unlink sub-case',
				['parent' => $target->parentCaseUuid, 'sub' => (string)($subCase['id'] ?? ''), 'error' => $e->getMessage()]
			);
			return 'failed';
		}

		return 'unlinked';
	}//end unlinkOne()
}//end class
