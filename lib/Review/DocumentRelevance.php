<?php

/**
 * Dossiq document review: relevance of each collected document, apart from the verdict.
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
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Review;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\DocumentRelevanceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reads and writes the `documentReview` of each document on a case.
 *
 * Whether a document is about the request at all is recorded here, apart
 * from the disclosure verdict on `wooDocumentAssessment`. A document without
 * a review reads as `unmarked`, so a document nobody looked at is never
 * taken for one that was set aside.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
class DocumentRelevance implements DocumentRelevanceInterface {

	use SearchesObjects;

	public const UNMARKED = 'unmarked';

	public const OUT_OF_SCOPE = 'out-of-scope';

	public const RELEVANCES = [self::UNMARKED, self::IN_SCOPE, self::OUT_OF_SCOPE];

	/**
	 * The app config key of the review schema.
	 */
	public const SCHEMA_KEY = 'document_review_schema';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The settings and OpenRegister access.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the review schema can be read. Without it, relevance is not recorded at all.
	 *
	 * @return bool True when OpenRegister and the review schema are configured.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	#[Override]
	public function isAvailable(): bool {
		return $this->settingsService->getObjectService() !== null
			&& $this->settingsService->getConfigValue('register') !== ''
			&& $this->settingsService->getConfigValue(self::SCHEMA_KEY) !== '';
	}//end isAvailable()

	/**
	 * Every review of a case, keyed by document, whoever asks.
	 *
	 * A review is private to the people on the case, so one person reads only
	 * a slice of them: a batch reviewer the reviews of their batch. Every
	 * caller of this method is a rule or a count of the case (what is still
	 * outstanding, which pages are unseen, which documents a rule may mark,
	 * whether a document already has a review), and such a rule holds for the
	 * whole case. So this reads regardless of the caller's own grants, the
	 * read CaseReviewerAccess::recordsOf() makes. The routes that reach it
	 * check access to the case first, and none of them hands out a review's
	 * row: a person lists reviews through OpenRegister, under their own access.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, array<string, mixed>> The reviews by documentRef.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-rule-of-the-case-reads-the-whole-case-req-cra-011
	 */
	#[Override]
	public function forCase(string $caseId): array {
		if ($this->isAvailable() === false || $caseId === '') {
			return [];
		}

		$rows = $this->searchObjectsAsArraysUnscoped(
			objectService: $this->settingsService->getObjectService(),
			register: $this->settingsService->getConfigValue('register'),
			schema: $this->settingsService->getConfigValue(self::SCHEMA_KEY),
			filters: ['case' => $caseId, '_limit' => 1000],
		);
		$reviews = [];
		foreach ($rows as $row) {
			$ref = (string)($row['documentRef'] ?? '');
			if ($ref !== '' && $this->isOfCase(row: $row, caseId: $caseId) === true) {
				$reviews[$ref] = $row;
			}
		}

		return $reviews;
	}//end forCase()

	/**
	 * Whether a review names this case: an unscoped read never trusts the search filter alone.
	 *
	 * @param array<string, mixed> $row    The review row.
	 * @param string               $caseId The case UUID.
	 *
	 * @return bool
	 */
	private function isOfCase(array $row, string $caseId): bool {
		$case = ($row['case'] ?? '');
		if (is_array($case) === true) {
			$case = ($case['id'] ?? ($case['uuid'] ?? ''));
		}

		return trim((string)$case) === $caseId;
	}//end isOfCase()

	/**
	 * The relevance of a document as its review holds it, `unmarked` without one.
	 *
	 * @param array<string, array<string, mixed>> $reviews The case's reviews, by document.
	 * @param string $documentRef The document.
	 *
	 * @return string One of self::RELEVANCES.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	public static function relevanceOf(array $reviews, string $documentRef): string {
		$relevance = (string)(($reviews[$documentRef] ?? [])['relevance'] ?? self::UNMARKED);
		if (in_array($relevance, self::RELEVANCES, true) === false) {
			return self::UNMARKED;
		}

		return $relevance;
	}//end relevanceOf()

	/**
	 * Count the documents of a case per relevance. A document without a review counts as unmarked.
	 *
	 * @param list<string> $documentRefs The case's documents.
	 * @param array<string, array<string, mixed>> $reviews The case's reviews, by document.
	 *
	 * @return array{unmarked: int, inScope: int, outOfScope: int} The counts.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	public function count(array $documentRefs, array $reviews): array {
		$counts = ['unmarked' => 0, 'inScope' => 0, 'outOfScope' => 0];
		$keys = [self::UNMARKED => 'unmarked', self::IN_SCOPE => 'inScope', self::OUT_OF_SCOPE => 'outOfScope'];
		foreach ($documentRefs as $ref) {
			$counts[$keys[self::relevanceOf(reviews: $reviews, documentRef: $ref)]]++;
		}

		return $counts;
	}//end count()

	/**
	 * The documents that still hold up the decision.
	 *
	 * An out-of-scope document needs no verdict, an in-scope one needs a
	 * verdict, and an unmarked one is outstanding whatever it carries: nobody
	 * has said yet whether it is about the request. Without the review schema
	 * every document needs a verdict, as before, which is the stricter reading.
	 *
	 * @param string $caseId The case UUID.
	 * @param array<int, int|string> $documentIds The case's documents.
	 * @param array<string, bool> $assessed The assessed documents as keys.
	 *
	 * @return list<string> The outstanding documents.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	#[Override]
	public function outstanding(string $caseId, array $documentIds, array $assessed): array {
		$available = $this->isAvailable();
		$reviews = [];
		if ($available === true) {
			$reviews = $this->forCase(caseId: $caseId);
		}

		return $this->outstandingIn(documentIds: $documentIds, known: ['available' => $available, 'reviews' => $reviews, 'assessed' => $assessed]);
	}//end outstanding()

	/**
	 * The documents still unmarked, or in scope without a verdict.
	 *
	 * @param array<int, int|string> $documentIds The case's documents.
	 * @param array<string, mixed>   $known       Whether reviews can be read (`available`), the case's reviews
	 *                                            (`reviews`) and the assessed documents as keys (`assessed`).
	 *
	 * @return list<string> The outstanding document ids.
	 */
	private function outstandingIn(array $documentIds, array $known): array {
		$outstanding = [];
		foreach ($documentIds as $docId) {
			$docId = (string)$docId;
			$relevance = self::IN_SCOPE;
			if ($known['available'] === true) {
				$relevance = self::relevanceOf(reviews: $known['reviews'], documentRef: $docId);
			}

			$needsVerdict = ($relevance === self::IN_SCOPE && isset($known['assessed'][$docId]) === false);
			if ($relevance === self::UNMARKED || $needsVerdict === true) {
				$outstanding[] = $docId;
			}
		}

		return $outstanding;
	}//end outstandingIn()

	/**
	 * A reviewer marks a document's relevance. Changing a rule's marking records the rule as overturned.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $documentRef The document.
	 * @param string $relevance `in-scope`, `out-of-scope` or `unmarked`.
	 * @param string $userId The reviewer.
	 *
	 * @return array<string, mixed> The saved review.
	 *
	 * @throws RefusedException When the relevance is unknown or the review cannot be written.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
	 */
	public function mark(string $caseId, string $documentRef, string $relevance, string $userId): array {
		if (in_array($relevance, self::RELEVANCES, true) === false) {
			throw new RefusedException(
				rule: 'review-relevance-unknown',
				sentence: 'Mark the document in scope, out of scope or unmarked.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		$review = ($this->forCase(caseId: $caseId)[$documentRef] ?? ['case' => $caseId, 'documentRef' => $documentRef, 'relevance' => self::UNMARKED]);
		$wasRule = (($review['relevanceSource'] ?? '') === 'rule' && (string)($review['rule'] ?? '') !== '');
		if ($wasRule === true && ($review['relevance'] ?? '') !== $relevance) {
			$review['overturnedRule'] = (string)$review['rule'];
		}

		$fields = $this->stamped(review: [], mark: ['relevance' => $relevance, 'userId' => $userId]);
		if (isset($review['overturnedRule']) === true) {
			$fields['overturnedRule'] = $review['overturnedRule'];
		}

		return $this->saveFields(review: $review, fields: $fields);
	}//end mark()

	/**
	 * Write these fields of a review: patched onto a stored review, or a new review created with them.
	 *
	 * A marking and a pages-seen report each change their own fields. Saving
	 * the whole row would put back the other fields as this caller read them,
	 * so a write that landed between the read and this save would be lost.
	 *
	 * @param array<string, mixed> $review The review as read, or a fresh one without an id.
	 * @param array<string, mixed> $fields The fields this write changes.
	 *
	 * @return array<string, mixed> The saved review.
	 *
	 * @throws RefusedException When the review cannot be written.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	public function saveFields(array $review, array $fields): array {
		$uuid = $this->reviewUuid(review: $review);
		if ($uuid === null) {
			return $this->save(review: array_merge($review, $fields));
		}

		if ($this->isAvailable() === false) {
			throw $this->unstored(previous: null);
		}

		try {
			$saved = $this->patchObjectAsArray(
				objectService: $this->settingsService->getObjectService(),
				register: $this->settingsService->getConfigValue('register'),
				schema: $this->settingsService->getConfigValue(self::SCHEMA_KEY),
				id: $uuid,
				changes: $fields,
			);
		} catch (Throwable $e) {
			throw $this->failedWrite(review: $review, error: $e);
		}

		return ($saved ?? array_merge($review, $fields));
	}//end saveFields()

	/**
	 * The review carrying a reviewer's mark: the relevance, who marked it and when.
	 *
	 * @param array<string, mixed>                    $review The review row.
	 * @param array{relevance: string, userId: string} $mark   The relevance and the reviewer.
	 *
	 * @return array<string, mixed> The review, marked.
	 */
	private function stamped(array $review, array $mark): array {
		$review['relevance'] = $mark['relevance'];
		$review['relevanceSource'] = 'reviewer';
		$review['markedBy'] = $mark['userId'];
		$review['markedAt'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		return $review;
	}//end stamped()

	/**
	 * A verdict says a document is about the request: mark the unmarked ones among these in scope.
	 *
	 * A document already marked, in scope or out of scope, keeps its marking.
	 * Without the review schema nothing is recorded.
	 *
	 * @param string       $caseId       The case UUID.
	 * @param list<string> $documentRefs The documents that just received a verdict.
	 * @param string       $userId       Who gave the verdict.
	 *
	 * @return int How many documents were marked in scope.
	 *
	 * @throws RefusedException When a review cannot be written.
	 *
	 * @spec openspec/changes/a-verdict-marks-its-document-in-scope/specs/document-review/spec.md#requirement-a-verdict-on-an-unmarked-document-marks-it-in-scope-req-wrt-006
	 */
	#[Override]
	public function markInScopeWhereUnmarked(string $caseId, array $documentRefs, string $userId): int {
		if ($this->isAvailable() === false || $caseId === '' || $documentRefs === []) {
			return 0;
		}

		$reviews = $this->forCase(caseId: $caseId);
		$marked  = 0;
		foreach (array_unique($documentRefs) as $documentRef) {
			$documentRef = (string)$documentRef;
			if ($documentRef === '' || self::relevanceOf(reviews: $reviews, documentRef: $documentRef) !== self::UNMARKED) {
				continue;
			}

			$review = ($reviews[$documentRef] ?? ['case' => $caseId, 'documentRef' => $documentRef]);
			$this->saveFields(review: $review, fields: $this->stamped(review: [], mark: ['relevance' => self::IN_SCOPE, 'userId' => $userId]));
			$marked++;
		}

		return $marked;
	}//end markInScopeWhereUnmarked()

	/**
	 * The pages seen on these reviews, and the required pages still unseen.
	 *
	 * @return PagesSeen The pages seen, over these reviews.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
	 */
	#[Override]
	public function pages(): PagesSeen {
		return new PagesSeen(reviews: $this, depth: new ReviewDepth());
	}//end pages()

	/**
	 * Save a review, creating or replacing it.
	 *
	 * @param array<string, mixed> $review The review.
	 *
	 * @return array<string, mixed> The saved review.
	 *
	 * @throws RefusedException When the review cannot be written.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	#[Override]
	public function save(array $review): array {
		if ($this->isAvailable() === false) {
			throw $this->unstored(previous: null);
		}

		$uuid = $this->reviewUuid(review: $review);

		unset($review['@self'], $review['id'], $review['uuid']);
		$saved = $this->storeReview(review: $review, uuid: $uuid);

		if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
			return (array)$saved->jsonSerialize();
		}

		return (array)$saved;
	}//end save()

	/**
	 * The review's id, or null for a new review.
	 *
	 * @param array<string, mixed> $review The review.
	 *
	 * @return string|null The id.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	private function reviewUuid(array $review): ?string {
		$uuid = ($review['id'] ?? ($review['uuid'] ?? null));
		if ($uuid !== null) {
			$uuid = (string)$uuid;
		}

		return $uuid;
	}//end reviewUuid()

	/**
	 * Write the review, logging a failure and refusing it.
	 *
	 * @param array<string, mixed> $review The review, without its ids.
	 * @param string|null          $uuid   The id, or null for a new review.
	 *
	 * @return mixed The saved object.
	 *
	 * @throws RefusedException When the review cannot be written.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	private function storeReview(array $review, ?string $uuid): mixed {
		try {
			return $this->settingsService->getObjectService()->saveObject(
				object: $review,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(
							register: $this->settingsService->getConfigValue('register'),
							schema: $this->settingsService->getConfigValue(self::SCHEMA_KEY)
						),
					uuid: $uuid
				)
			);
		} catch (Throwable $e) {
			throw $this->failedWrite(review: $review, error: $e);
		}
	}//end storeReview()

	/**
	 * Log a review that could not be written, and the refusal for it.
	 *
	 * @param array<string, mixed> $review The review.
	 * @param Throwable            $error  The failure.
	 *
	 * @return RefusedException The refusal to throw.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	private function failedWrite(array $review, Throwable $error): RefusedException {
		$this->logger->error(
			'Dossiq: a Document review could not be written',
			['app' => AppIdentity::APP_ID, 'document' => ($review['documentRef'] ?? ''), 'exception' => $error->getMessage()]
		);
		return $this->unstored(previous: $error);
	}//end failedWrite()

	/**
	 * The refusal when a review cannot be stored.
	 *
	 * @param Throwable|null $previous The cause.
	 *
	 * @return RefusedException The refusal.
	 */
	private function unstored(?Throwable $previous): RefusedException {
		return new RefusedException(
			rule: 'review-unavailable',
			sentence: 'The review cannot be stored, so nothing was marked.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous,
		);
	}//end unstored()
}//end class
