<?php

/**
 * Dossiq document review controller: relevance and the case summary.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-review/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\ReviewCaseCaller;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\BatchSelectionInterface;
use OCA\Dossiq\Kernel\Contracts\ReviewBatchesInterface;
use OCA\Dossiq\Kernel\Contracts\ReviewSummaryInterface;
use OCA\Dossiq\Kernel\Contracts\ReviewWritesInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;

/**
 * Marks a document in or out of scope, reports the case by relevance beside the verdicts,
 * and assigns batches of documents to reviewers.
 *
 * Every route checks the case through CaseAccessQuestion in its body: reading
 * the summary needs read access to the case, marking needs mutation access.
 *
 * @spec openspec/specs/document-review/spec.md
 */
class DocumentReviewController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ReviewWritesInterface $writes A person's writes on a review.
	 * @param ReviewSummaryInterface $summary The case summary.
	 * @param ReviewBatchesInterface $batches The review batches.
	 * @param BatchSelectionInterface $selection Which documents a batch takes.
	 * @param ReviewCaseCaller $caller The signed-in caller, when they may read or change the case.
	 * @param IL10N $l10n The translations.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		IRequest $request,
		private readonly ReviewWritesInterface $writes,
		private readonly ReviewSummaryInterface $summary,
		private readonly ReviewBatchesInterface $batches,
		private readonly BatchSelectionInterface $selection,
		private readonly ReviewCaseCaller $caller,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The case summary: documents by relevance, verdicts, and what is outstanding.
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse The summary, or the refusal.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function summary(string $id): JSONResponse {
		$user = $this->caller->requireReader(id: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		return new JSONResponse($this->summary->forCase(caseId: $id));
	}//end summary()

	/**
	 * A reviewer marks a document in scope, out of scope, or back to unmarked.
	 *
	 * @param string $id The case UUID.
	 * @param string $documentRef The document.
	 *
	 * @return JSONResponse The saved review, or the refusal.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function relevance(string $id, string $documentRef): JSONResponse {
		$user = $this->caller->requireWriter(id: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		try {
			$review = $this->writes->mark(
				caseId: $id,
				documentRef: $documentRef,
				relevance: (string)$this->request->getParam('relevance', ''),
				userId: $user->getUID(),
			);
		} catch (RefusedException $e) {
			return $this->refused(e: $e);
		}

		return new JSONResponse($review);
	}//end relevance()

	/**
	 * The case's review batches, each with its reviewer and its progress.
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse `{results: [...]}`, or the refusal.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function batches(string $id): JSONResponse {
		$user = $this->caller->requireReader(id: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		return new JSONResponse(['results' => $this->batches->forCase(caseId: $id, assessed: $this->summary->assessed(caseId: $id))]);
	}//end batches()

	/**
	 * Create a review batch from a list of documents or a filter, and give its reviewer a task.
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse The batch (201), or the refusal; a taken document answers 409 with `taken`.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function createBatch(string $id): JSONResponse {
		$user = $this->caller->requireWriter(id: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		try {
			return $this->madeBatch(id: $id, user: $user);
		} catch (RefusedException $e) {
			return $this->refused(e: $e);
		}
	}//end createBatch()

	/**
	 * Make the batch the request asks for, unless one of its documents is already taken.
	 *
	 * @param string $id   The case UUID.
	 * @param IUser  $user The caller, who may change the case.
	 *
	 * @return JSONResponse The batch (201), or the 409 naming the taken documents.
	 *
	 * @throws RefusedException When the selection or the batch is refused.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function madeBatch(string $id, IUser $user): JSONResponse {
		$filter = $this->scalarParam(name: 'filter');
		$documents = $this->selection->select(caseId: $id, documents: array_values($this->scalarParam(name: 'documents')), filter: $filter);
		$taken = $this->batches->taken(caseId: $id, documents: $documents);
		if ($taken !== []) {
			return $this->documentsTaken(taken: $taken);
		}

		$made = $this->batches->create(caseId: $id, batch: $this->batchOf(documents: $documents, filter: $filter), userId: $user->getUID());

		return new JSONResponse($made, Http::STATUS_CREATED);
	}//end madeBatch()

	/**
	 * The batch the request names, over the selected documents.
	 *
	 * @param array<string> $documents The selected documents.
	 * @param array<string> $filter    The selection filter.
	 *
	 * @return array<string, mixed> The batch.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function batchOf(array $documents, array $filter): array {
		return [
			'name' => (string)$this->request->getParam('name', ''),
			'assignee' => (string)$this->request->getParam('assignee', ''),
			'documents' => $documents,
			'filter' => $filter,
		];
	}//end batchOf()

	/**
	 * The scalar entries of a list parameter, as strings.
	 *
	 * @param string $name The parameter.
	 *
	 * @return array<string>
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function scalarParam(string $name): array {
		return array_map('strval', array_filter((array)$this->request->getParam($name, []), 'is_scalar'));
	}//end scalarParam()

	/**
	 * The 409 answer for documents already in another open batch.
	 *
	 * @param array<mixed> $taken The taken documents and their batches.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-batches-are-assigned-to-named-reviewers-before-any-verdict-req-wrt-003
	 */
	private function documentsTaken(array $taken): JSONResponse {
		return new JSONResponse(
			['error' => 'review-batch-document-taken', 'message' => $this->sentence(rule: 'review-batch-document-taken'), 'taken' => $taken],
			Http::STATUS_CONFLICT
		);
	}//end documentsTaken()

	/**
	 * The review viewer reports the pages a reviewer displayed, and the page count when it knows it.
	 *
	 * Read access is enough: a reviewer reads, and seeing a page is reading it.
	 *
	 * @param string $id The case UUID.
	 * @param string $documentRef The document.
	 *
	 * @return JSONResponse The saved review with its unseen required pages, or the refusal.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function pagesSeen(string $id, string $documentRef): JSONResponse {
		$user = $this->caller->requireReader(id: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		try {
			$review = $this->writes->pagesSeen(caseId: $id, documentRef: $documentRef, view: $this->pagesView(user: $user));
		} catch (RefusedException $e) {
			return $this->refused(e: $e);
		}

		return new JSONResponse($review);
	}//end pagesSeen()

	/**
	 * The pages the request reports as displayed, its page count when it knows it, and who saw them.
	 *
	 * @param IUser $user The reviewer.
	 *
	 * @return array{pages: list<int>, pageCount: int|null, by: string} The view.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
	 */
	private function pagesView(IUser $user): array {
		$pages = array_values(array_map('intval', array_filter((array)$this->request->getParam('pages', []), 'is_numeric')));
		$reported = $this->request->getParam('pageCount');
		$pageCount = null;
		if (is_numeric($reported) === true) {
			$pageCount = (int)$reported;
		}

		return ['pages' => $pages, 'pageCount' => $pageCount, 'by' => $user->getUID()];
	}//end pagesView()

	/**
	 * The answer for a refused review write: the rule, its sentence and its status.
	 *
	 * @param RefusedException $e The refusal.
	 *
	 * @return JSONResponse
	 */
	private function refused(RefusedException $e): JSONResponse {
		return new JSONResponse(['error' => $e->getRule(), 'message' => $this->sentence(rule: $e->getRule())], $e->getStatus());
	}//end refused()

	/**
	 * The translated sentence of a refusal rule.
	 *
	 * @param string $rule The rule.
	 *
	 * @return string The sentence.
	 */
	private function sentence(string $rule): string {
		return match ($rule) {
			'review-relevance-unknown' => $this->l10n->t('Mark the document in scope, out of scope or unmarked.'),
			'review-batch-filter-unknown' => $this->l10n->t(
				'A batch can be taken by custodian, source system, the rule that marked its documents, or a list of documents.'
			),
			'review-batch-name-required' => $this->l10n->t('Give the batch a name.'),
			'review-batch-assignee-unknown' => $this->l10n->t('Choose the reviewer of the batch.'),
			'review-batch-assignee-no-access' => $this->l10n->t(
				'This reviewer is not in the staff group yet. Ask an administrator to add them to dossiq-medewerkers.'
			),
			'review-batch-empty' => $this->l10n->t('Put at least one document in the batch.'),
			'review-batch-document-unknown' => $this->l10n->t('A batch only holds documents of this case.'),
			'review-batch-document-taken' => $this->l10n->t('A document is already in another open batch.'),
			'review-pages-required' => $this->l10n->t('Name the pages that were displayed.'),
			'review-batch-unavailable' => $this->l10n->t('The Review batch cannot be stored, so nothing was assigned.'),
			default => $this->l10n->t('The review cannot be stored, so nothing was marked.'),
		};
	}//end sentence()
}//end class
