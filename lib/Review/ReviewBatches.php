<?php

/**
 * Dossiq review batches: a named part of a case's documents, assigned to one reviewer.
 *
 * @category Review
 * @package  OCA\Dossiq\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Review;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseReviewerAccessInterface;
use OCA\Dossiq\Kernel\Contracts\EngineTaskGatewayInterface;
use OCA\Dossiq\Kernel\Contracts\ReviewBatchesInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCaseDocumentsInterface;
use OCA\Dossiq\Review\Support\ReviewStoreSteps;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IL10N;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Creates and lists the `reviewBatch` objects of a case.
 *
 * A batch names its documents, writes itself on each document's review, and
 * hands its reviewer a task through the engine task seam, so the reviewer
 * finds the work in their own task list before any verdict is made. A
 * document is in at most one open batch. Which documents a filter takes is
 * BatchSelection's answer. Once a batch is stored, the case's reviewer
 * access is reconciled in the same request, so the reviewer can read the
 * batch and its reviews when the case type keeps them private.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
 */
class ReviewBatches implements ReviewBatchesInterface {

	use SearchesObjects;
	use ReviewStoreSteps;

	/**
	 * The app config key of the batch schema.
	 */
	public const SCHEMA_KEY = 'review_batch_schema';

	/**
	 * The kind dossiq stamps on the reviewer's task, read back from `metadata.dossiq.kind`.
	 */
	public const TASK_KIND = 'review-batch';

	/**
	 * The sentence of a batch that cannot be stored.
	 */
	public const UNSTORED = 'The Review batch cannot be stored, so nothing was assigned.';

	/**
	 * Reads nothing; writes a batch into the batch schema.
	 *
	 * @var ReviewBatchStore
	 */
	private readonly ReviewBatchStore $store;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The settings and OpenRegister access.
	 * @param DocumentRelevance $reviews The reviews the batch is written on.
	 * @param DisclosureCaseDocumentsInterface $caseDocuments Where a case's documents are.
	 * @param ReviewConfiguration $configuration The case type's review configuration and each document's depth.
	 * @param EngineTaskGatewayInterface $tasks The task seam that hands the reviewer the batch.
	 * @param IUserManager $userManager Whether the reviewer exists.
	 * @param IL10N $l10n The translations, for the task's title.
	 * @param CaseReviewerAccessInterface $reviewerAccess Who may read the case's private review records.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly DocumentRelevance $reviews,
		private readonly DisclosureCaseDocumentsInterface $caseDocuments,
		private readonly ReviewConfiguration $configuration,
		private readonly EngineTaskGatewayInterface $tasks,
		private readonly IUserManager $userManager,
		private readonly IL10N $l10n,
		private readonly CaseReviewerAccessInterface $reviewerAccess,
		private readonly LoggerInterface $logger,
	) {
		$this->store = new ReviewBatchStore(settingsService: $settingsService, logger: $logger);
	}//end __construct()

	/**
	 * The documents among these that are already in an open batch of the case, with that batch's name.
	 *
	 * @param string $caseId The case UUID.
	 * @param list<string> $documents The documents.
	 *
	 * @return array<string, string> The batch name by document.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	public function taken(string $caseId, array $documents): array {
		$open = [];
		foreach ($this->everyRow(caseId: $caseId) as $batch) {
			if (($batch['status'] ?? 'open') === 'open' && isset($batch['filter']['recallSample']) === false) {
				foreach ((array)($batch['documents'] ?? []) as $ref) {
					$open[(string)$ref] = (string)($batch['name'] ?? '');
				}
			}
		}

		$taken = [];
		foreach ($documents as $ref) {
			if (isset($open[$ref]) === true) {
				$taken[$ref] = $open[$ref];
			}
		}

		return $taken;
	}//end taken()

	/**
	 * Create a batch: write it, write it on each review, and give its reviewer a task.
	 *
	 * @param string                                                                                         $caseId The case UUID.
	 * @param array{name: string, assignee: string, documents: list<string>, filter?: array<string, string>} $batch  The batch's name, the reviewer
	 *                                                                                                          (a Nextcloud user), the documents as
	 *                                                                                                          `BatchSelection::select()` answered them,
	 *                                                                                                          and the filter they were taken by.
	 * @param string                                                                                         $userId Who creates the batch.
	 *
	 * @return array{
	 *     batch: array<string, mixed>,
	 *     taskCreated: bool,
	 *     progress: array{assessed: int, total: int},
	 *     access: array{status: string, granted: int, revoked: int, refused: int}
	 * } The batch, and how the case's reviewer access was reconciled.
	 *
	 * @throws RefusedException When the batch is incomplete, a document is not on the case or in another open batch, or nothing can be stored.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function create(string $caseId, array $batch, string $userId): array {
		$name      = trim($batch['name']);
		$assignee  = $batch['assignee'];
		$documents = $batch['documents'];
		$this->validate(caseId: $caseId, name: $name, assignee: $assignee, documents: $documents);

		$fields = ['case' => $caseId, 'name' => $name, 'documents' => $documents];
		$fields += ['filter' => ($batch['filter'] ?? []), 'assignee' => $assignee, 'status' => 'open'];
		$stored = $this->storeStamped(fields: $fields);
		$assigned = $this->assign(batch: $stored, written: ['userId' => $userId] + $fields);

		$progress = ['assessed' => 0, 'total' => count($documents)];
		return ['batch' => $assigned['batch'], 'taskCreated' => $assigned['taskId'] !== '', 'progress' => $progress, 'access' => $assigned['access']];
	}//end create()

	/**
	 * Store a batch and write it on each of its reviews; a batch whose reviews cannot be written is withdrawn.
	 *
	 * @param array{case: string, documents: list<string>} $fields The batch as written.
	 *
	 * @return array<string, mixed> The stored batch.
	 *
	 * @throws Throwable When the reviews cannot be written.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function storeStamped(array $fields): array {
		$stored = $this->store->save(batch: $fields);
		try {
			$this->stampReviews(caseId: $fields['case'], batchId: $this->batchIdOf(batch: $stored), documents: $fields['documents']);
		} catch (Throwable $e) {
			$this->withdraw(batch: $stored);
			throw $e;
		}

		return $stored;
	}//end storeStamped()

	/**
	 * The id of a stored batch.
	 *
	 * @param array<string, mixed> $batch The stored batch.
	 *
	 * @return string The batch id.
	 */
	private function batchIdOf(array $batch): string {
		return (string)($batch['id'] ?? ($batch['uuid'] ?? ''));
	}//end batchIdOf()

	/**
	 * Give a stored batch's reviewer a task, write the task on the batch and reconcile the case's reviewer access.
	 *
	 * @param array<string, mixed> $batch   The stored batch.
	 * @param array<string, mixed> $written The batch as written (case, name, documents, assignee) and the creating userId.
	 *
	 * @return array{batch: array<string, mixed>, taskId: string, access: array{status: string, granted: int, revoked: int, refused: int}}
	 *
	 * @throws RefusedException When the batch cannot be written.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function assign(array $batch, array $written): array {
		$batchId = $this->batchIdOf(batch: $batch);
		$assignment = ['caseId' => $written['case'], 'batchId' => $batchId, 'name' => $written['name']];
		$assignment += ['assignee' => $written['assignee'], 'count' => count($written['documents'])];
		$taskId = $this->handTask(assignment: $assignment, userId: $written['userId']);
		$batch = $this->withTask(batch: $batch, taskId: $taskId);

		return ['batch' => $batch, 'taskId' => $taskId, 'access' => $this->reconcile(caseId: $written['case'], batchId: $batchId)];
	}//end assign()

	/**
	 * Write a batch on each of its documents' reviews, with the depth that applies to the document.
	 *
	 * @param string       $caseId    The case UUID.
	 * @param string       $batchId   The batch.
	 * @param list<string> $documents The documents.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function stampReviews(string $caseId, string $batchId, array $documents): void {
		$reviews = $this->reviews->forCase(caseId: $caseId);
		$reviewDepth = $this->configuration->reviewDepth(caseId: $caseId);
		$stamped = [];
		try {
			foreach ($documents as $ref) {
				$review = ($reviews[$ref] ?? ['case' => $caseId, 'documentRef' => $ref, 'relevance' => DocumentRelevance::UNMARKED]);
				$review['batch'] = $batchId;
				$review = $this->withDepth(review: $review, reviewDepth: $reviewDepth, ref: $ref);
				$this->reviews->save(review: $review);
				$stamped[] = $ref;
			}
		} catch (Throwable $e) {
			$this->unstamp(reviews: array_intersect_key($reviews, array_flip($stamped)));
			throw $e;
		}
	}//end stampReviews()

	/**
	 * Put back the reviews a refused batch was already written on.
	 *
	 * A review the batch created stays, pointing at the closed batch; a review
	 * that existed gets its earlier row again.
	 *
	 * @param array<string, array<string, mixed>> $reviews The reviews as they were, by document.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function unstamp(array $reviews): void {
		foreach ($reviews as $ref => $review) {
			try {
				$this->reviews->save(review: $review);
			} catch (Throwable $e) {
				$this->logger->warning(
					'Dossiq: a review of a refused batch could not be put back',
					['app' => AppIdentity::APP_ID, 'document' => (string)$ref, 'exception' => $e->getMessage()]
				);
			}
		}
	}//end unstamp()

	/**
	 * Close a batch whose reviews could not be written, so it releases its documents.
	 *
	 * The batch was stored before its reviews; when a review refuses the
	 * write, the create is refused, and an open batch left behind would keep
	 * its documents out of every other batch with no task for anyone. The
	 * creator owns the batch, so closing it is theirs to do; a close that
	 * fails too is logged and the refusal stands.
	 *
	 * @param array<string, mixed> $batch The stored batch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function withdraw(array $batch): void {
		try {
			$this->store->save(batch: ['status' => 'closed'] + $batch);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a refused Review batch could not be closed',
				['app' => AppIdentity::APP_ID, 'batch' => $this->batchIdOf(batch: $batch), 'exception' => $e->getMessage()]
			);
		}
	}//end withdraw()

	/**
	 * A review with the depth that applies to its document and the pages it requires.
	 *
	 * @param array<string, mixed> $review      The review.
	 * @param array<string, mixed> $reviewDepth The case's depth by document type.
	 * @param string               $ref         The document.
	 *
	 * @return array<string, mixed> The review.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function withDepth(array $review, array $reviewDepth, string $ref): array {
		$pageCount = null;
		if (isset($review['pageCount']) === true && is_numeric($review['pageCount']) === true) {
			$pageCount = (int)$review['pageCount'];
		}

		return array_merge(
			$review,
			$this->configuration->depthOfDocument(
				reviewDepth: $reviewDepth,
				document: ($this->caseDocuments->meta(documentId: $ref) ?? []),
				pageCount: $pageCount,
			)
		);
	}//end withDepth()

	/**
	 * A batch with its reviewer's task on it, saved again, when a task was created.
	 *
	 * @param array<string, mixed> $batch  The saved batch.
	 * @param string               $taskId The task, or '' when none was created.
	 *
	 * @return array<string, mixed> The batch.
	 *
	 * @throws RefusedException When the batch cannot be written.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function withTask(array $batch, string $taskId): array {
		if ($taskId !== '') {
			$batch['task'] = $taskId;
			$batch = $this->store->save(batch: $batch);
		}

		return $batch;
	}//end withTask()

	/**
	 * Create the batch a recall sample is judged in, and give its reviewer a task.
	 *
	 * A sample batch takes documents that may sit in another batch or carry
	 * a marking: it judges them apart from the review, so it writes nothing
	 * on the reviews and holds no document against the other batches.
	 *
	 * @param string               $caseId   The case UUID.
	 * @param string               $sampleId The recall sample.
	 * @param array<string, mixed> $handover The reviewer as `assignee`, the sampled documents as `documents`
	 *                                       (a list of strings), and who drew the sample as `userId`.
	 *
	 * @return array<string, mixed> The batch.
	 *
	 * @throws RefusedException When the batch cannot be stored.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-the-recall-is-estimated-from-an-elusion-sample-with-its-uncertainty-req-wrs-002
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function createSampleBatch(string $caseId, string $sampleId, array $handover): array {
		$documents = $handover['documents'];
		$name = $this->l10n->n('Recall sample of %n document', 'Recall sample of %n documents', count($documents));
		$fields = ['case' => $caseId, 'name' => $name, 'documents' => $documents];
		$fields += ['filter' => ['recallSample' => $sampleId], 'assignee' => $handover['assignee'], 'status' => 'open'];

		return $this->assign(batch: $this->store->save(batch: $fields), written: ['userId' => $handover['userId']] + $fields)['batch'];
	}//end createSampleBatch()

	/**
	 * The case's batches, each with its progress: assessed of total.
	 *
	 * @param string $caseId The case UUID.
	 * @param array<string, bool> $assessed The assessed documents as keys.
	 *
	 * @return list<array<string, mixed>> The batches.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	public function forCase(string $caseId, array $assessed): array {
		$listed = [];
		foreach ($this->rows(caseId: $caseId) as $batch) {
			$documents = array_map('strval', (array)($batch['documents'] ?? []));
			$done = count(array_filter($documents, static fn (string $ref): bool => isset($assessed[$ref])));
			$batch['progress'] = ['assessed' => $done, 'total' => count($documents)];
			$listed[] = $batch;
		}

		return $listed;
	}//end forCase()

	/**
	 * Reconcile the case's reviewer access after a batch was stored.
	 *
	 * The batch is already stored and assigned, so a reconcile that fails is
	 * logged and answered as `failed` rather than undoing the batch; the
	 * administrator's reconcile route repairs it (case-reviewer-access REQ-CRA-004).
	 *
	 * @param string $caseId The case UUID.
	 * @param string $batchId The stored batch.
	 *
	 * @return array{status: string, granted: int, revoked: int, refused: int}
	 */
	private function reconcile(string $caseId, string $batchId): array {
		try {
			return $this->reviewerAccess->reconcile(caseId: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a Review batch was stored but the reviewer access of its case could not be reconciled',
				['app' => AppIdentity::APP_ID, 'case' => $caseId, 'batch' => $batchId, 'exception' => $e->getMessage()]
			);
		}

		return ['status' => 'failed', 'granted' => 0, 'revoked' => 0, 'refused' => 0];
	}//end reconcile()

	/**
	 * Hand the reviewer a task for the batch through the engine; '' when the engine did not take it.
	 *
	 * @param array{caseId: string, batchId: string, name: string, assignee: string, count: int} $assignment The batch and its reviewer.
	 * @param string                                                                          $userId     Who made the batch.
	 *
	 * @return string The engine task uuid, or ''.
	 */
	private function handTask(array $assignment, string $userId): string {
		$taskId = $this->tasks->mirrorImport(
			task: [
				'id' => self::TASK_KIND.':'.$assignment['batchId'],
				'title' => $this->l10n->t('Review the batch "%s"', [$assignment['name']]),
				'description' => $this->l10n->n(
					'%n document to review in the batch "%s".',
					'%n documents to review in the batch "%s".',
					$assignment['count'],
					[$assignment['name']]
				),
				'status' => 'available',
				'assignee' => $assignment['assignee'],
				'priority' => 'normal',
				'metadata' => ['dossiq' => ['kind' => self::TASK_KIND, 'batch' => $assignment['batchId']]],
			],
			caseId: $assignment['caseId'],
			actor: $userId,
		);
		if ($taskId === '') {
			$this->logger->warning(
				'Dossiq: a Review batch was created but the engine did not take its task',
				['app' => AppIdentity::APP_ID, 'case' => $assignment['caseId'], 'batch' => $assignment['batchId']]
			);
		}

		return $taskId;
	}//end handTask()

	/**
	 * Refuse a reviewer no grant can reach, before anything is written for them.
	 *
	 * The review records follow the closed register, so somebody outside the
	 * staff group would get the task and read nothing (case-reviewer-access
	 * REQ-CRA-009). A recall sample asks this too, before it stores the sample.
	 *
	 * @param string $assignee The reviewer.
	 *
	 * @return void
	 *
	 * @throws RefusedException (422 `review-batch-assignee-no-access`) When the register does not admit them.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	public function assertReviewerAdmitted(string $assignee): void {
		if ($this->reviewerAccess->isAdmittedReader(userId: $assignee) === true) {
			return;
		}

		throw $this->refusal(
			rule: 'review-batch-assignee-no-access',
			sentence: 'This reviewer is not in the staff group yet. Ask an administrator to add them to dossiq-medewerkers.',
		);
	}//end assertReviewerAdmitted()

	/**
	 * Refuse an incomplete batch before anything is written.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $name The trimmed name.
	 * @param string $assignee The reviewer.
	 * @param list<string> $documents The documents.
	 *
	 * @return void
	 *
	 * @throws RefusedException When something is missing, unknown or taken.
	 */
	private function validate(string $caseId, string $name, string $assignee, array $documents): void {
		$this->assertNamedAndAssigned(name: $name, assignee: $assignee);
		$this->assertReviewerAdmitted(assignee: $assignee);
		$this->assertDocumentsFree(caseId: $caseId, documents: $documents);
	}//end validate()

	/**
	 * Refuse a batch while batches cannot be stored, or one without a name or a known reviewer.
	 *
	 * @param string $name     The batch name.
	 * @param string $assignee The reviewer's user id.
	 *
	 * @return void
	 *
	 * @throws RefusedException When batches cannot be stored, the name is empty or the reviewer is unknown.
	 */
	private function assertNamedAndAssigned(string $name, string $assignee): void {
		if ($this->isAvailable() === false) {
			throw $this->refusal(rule: 'review-batch-unavailable', sentence: self::UNSTORED, status: RefusedException::STATUS_INDETERMINATE);
		}

		if ($name === '') {
			throw $this->refusal(rule: 'review-batch-name-required', sentence: 'Give the batch a name.');
		}

		if ($assignee === '' || $this->userManager->userExists($assignee) === false) {
			throw $this->refusal(rule: 'review-batch-assignee-unknown', sentence: 'Choose the reviewer of the batch.');
		}
	}//end assertNamedAndAssigned()

	/**
	 * Refuse a batch without documents, with a document of another case, or with one already in an open batch.
	 *
	 * @param string        $caseId    The case uuid.
	 * @param array<string> $documents The document ids.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the documents cannot form this batch.
	 */
	private function assertDocumentsFree(string $caseId, array $documents): void {
		if ($documents === []) {
			throw $this->refusal(rule: 'review-batch-empty', sentence: 'Put at least one document in the batch.');
		}

		if (array_diff($documents, $this->caseDocuments->idsFor(caseId: $caseId)) !== []) {
			throw $this->refusal(rule: 'review-batch-document-unknown', sentence: 'A batch only holds documents of this case.');
		}

		if ($this->taken(caseId: $caseId, documents: $documents) !== []) {
			throw $this->refusal(
				rule: 'review-batch-document-taken',
				sentence: 'A document is already in another open batch.',
				status: RefusedException::STATUS_REFUSED,
			);
		}
	}//end assertDocumentsFree()

	/**
	 * The batches of a case the caller may read, as stored: what a listing shows.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return list<array<string, mixed>> The batches.
	 */
	private function rows(string $caseId): array {
		if ($this->isAvailable() === false || $caseId === '') {
			return [];
		}

		return array_values(
			$this->searchObjectsAsArrays(
				objectService: $this->settingsService->getObjectService(),
				register: $this->settingsService->getConfigValue('register'),
				schema: $this->settingsService->getConfigValue(self::SCHEMA_KEY),
				filters: ['case' => $caseId, '_limit' => 500],
			)
		);
	}//end rows()

	/**
	 * Every batch of a case, read regardless of the caller's own grants.
	 *
	 * A document sits in one open batch whoever asks, so the rule never reads
	 * the caller's slice of the batches (a batch is private to the case
	 * assignee and its own reviewer, case-reviewer-access REQ-CRA-008).
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return list<array<string, mixed>> The batches.
	 */
	private function everyRow(string $caseId): array {
		if ($this->isAvailable() === false || $caseId === '') {
			return [];
		}

		return array_values(
			$this->searchObjectsAsArraysUnscoped(
				objectService: $this->settingsService->getObjectService(),
				register: $this->settingsService->getConfigValue('register'),
				schema: $this->settingsService->getConfigValue(self::SCHEMA_KEY),
				filters: ['case' => $caseId, '_limit' => 500],
			)
		);
	}//end everyRow()
}//end class
