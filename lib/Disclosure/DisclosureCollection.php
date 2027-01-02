<?php

/**
 * Dossiq Woo collection
 *
 * The corpus of a Woo request as a record (woo-request-corpus-collection,
 * REQ-WRC-002 and REQ-WRC-003): what arrived per custodian and per system,
 * every candidate set aside before review with its reason, and the
 * reconciliation arrived = assessed + excluded + outstanding.
 *
 * What arrived is every document on the case plus every candidate that never
 * reached it (a duplicate, an unreadable pick). An excluded document stays on
 * the case but leaves the outstanding list.
 *
 * @category Woo
 * @package  OCA\Dossiq\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Disclosure;

use OCA\Dossiq\Kernel\Contracts\CaseDocumentProvenanceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseReviewerAccessInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentRecordStoreInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentAssessmentServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;
use Override;

/**
 * Reports the collection and keeps its exclusions.
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-the-collection-is-reported-per-custodian-and-system-req-wrc-002
 */
class DisclosureCollection implements DisclosureCollectionInterface {

	use SearchesObjects;

	/**
	 * The exclusion's config key.
	 */
	public const EXCLUSION_SCHEMA = 'woo_exclusion_schema';

	/**
	 * The reasons a candidate can be set aside for.
	 */
	public const REASONS = ['duplicate', 'out-of-period', 'out-of-scope', 'unreadable'];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface              $settingsService The register and the exclusion schema.
	 * @param DisclosureCaseDocuments             $caseDocuments   Which documents are on the case.
	 * @param DocumentRecordStoreInterface          $store           A document's record and its join to the case.
	 * @param DocumentAssessmentServiceInterface $assessments     Whether a document is assessed.
	 * @param DisclosureSearchPlans               $plans           The plan's custodians and systems.
	 * @param CaseDocumentProvenanceInterface       $provenance      Where each document was found.
	 * @param CaseReviewerAccessInterface           $access          The read a count makes, and the grants of a new exclusion.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly DisclosureCaseDocuments $caseDocuments,
		private readonly DocumentRecordStoreInterface $store,
		private readonly DocumentAssessmentServiceInterface $assessments,
		private readonly DisclosureSearchPlans $plans,
		private readonly CaseDocumentProvenanceInterface $provenance,
		private readonly CaseReviewerAccessInterface $access,
	) {
	}//end __construct()

	/**
	 * The collection report: per custodian, per system, the exclusions and the reconciliation.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed> `{custodians, systems, exclusions, arrived, assessed, excluded, outstanding,
	 *         documents, conversations, threads}`.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-the-collection-is-reported-per-custodian-and-system-req-wrc-002
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-collected-e-mails-are-grouped-into-the-conversation-they-belong-to-req-wrc-006
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	#[Override]
	public function report(string $caseId): array {
		$documentIds = $this->caseDocuments->idsFor(caseId: $caseId);
		$groups = $this->countedGroups(caseId: $caseId, documentIds: $documentIds);
		$totals = $this->documentTotals(caseId: $caseId, documentIds: $documentIds);
		$conversations = $this->conversations(caseId: $caseId);

		return $groups + [
			'arrived' => (count($documentIds) + $totals['neverArrived']),
			'assessed' => $totals['assessed'],
			'excluded' => ($totals['excludedOnCase'] + $totals['neverArrived']),
			'outstanding' => (count($documentIds) - $totals['excludedOnCase'] - $totals['assessed']),
			'documents' => count($documentIds),
			'conversations' => count($conversations),
			'threads' => $conversations,
		];
	}//end report()

	/**
	 * The collection per custodian and per system, and the exclusions the caller may read.
	 *
	 * @param string             $caseId      The case uuid.
	 * @param array<int, string> $documentIds The case's document uuids.
	 *
	 * @return array{custodians: array<int, array<string, mixed>>, systems: array<int, array<string, mixed>>,
	 *         exclusions: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-the-collection-is-reported-per-custodian-and-system-req-wrc-002
	 */
	private function countedGroups(string $caseId, array $documentIds): array {
		$plan = ($this->plans->planOf(caseId: $caseId) ?? []);
		$custodians = array_fill_keys($this->plans->custodianNames(plan: $plan), $this->zero());
		$systems = array_fill_keys(array_map('strval', (array)($plan['systems'] ?? [])), $this->zero());

		// The rows a person is shown, and the split per custodian, come from what the caller may read.
		$exclusions = $this->exclusions(caseId: $caseId);
		$custodians = $this->withExcludedPerCustodian(exclusions: $exclusions, custodians: $custodians);
		foreach ($documentIds as $documentId) {
			$this->count(caseId: $caseId, documentId: $documentId, custodians: $custodians, systems: $systems);
		}

		return [
			'custodians' => $this->listed(groups: $custodians, key: 'custodian'),
			'systems' => $this->listed(groups: $systems, key: 'system'),
			'exclusions' => $exclusions,
		];
	}//end countedGroups()

	/**
	 * How many of the case's documents were assessed or excluded, and how many never arrived.
	 *
	 * The totals hold for the case whoever asks: an exclusion the caller cannot read still counts.
	 *
	 * @param string             $caseId      The case uuid.
	 * @param array<int, string> $documentIds The case's document uuids.
	 *
	 * @return array{assessed: int, excludedOnCase: int, neverArrived: int}
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	private function documentTotals(string $caseId, array $documentIds): array {
		[$excludedDocs, $neverArrived] = $this->caseExclusionTotals(caseId: $caseId);
		$assessed = 0;
		foreach ($documentIds as $documentId) {
			if (isset($excludedDocs[$documentId]) === false && $this->assessments->findAssessment(caseId: $caseId, documentRef: $documentId) !== null) {
				$assessed++;
			}
		}

		return [
			'assessed' => $assessed,
			'excludedOnCase' => count(array_intersect_key($excludedDocs, array_flip($documentIds))),
			'neverArrived' => $neverArrived,
		];
	}//end documentTotals()

	/**
	 * The custodian groups with each readable exclusion counted against its custodian.
	 *
	 * @param array<int, array<string, mixed>>  $exclusions The exclusions the caller may read.
	 * @param array<string, array<string, int>> $custodians The custodian groups.
	 *
	 * @return array<string, array<string, int>> The custodian groups.
	 */
	private function withExcludedPerCustodian(array $exclusions, array $custodians): array {
		foreach ($exclusions as $exclusion) {
			$custodian = (string)($exclusion['custodian'] ?? '');
			if ($custodian !== '') {
				$custodians[$custodian] = ($custodians[$custodian] ?? $this->zero());
				$custodians[$custodian]['excluded']++;
			}
		}

		return $custodians;
	}//end withExcludedPerCustodian()

	/**
	 * The case's excluded documents and the count of exclusions that never arrived.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{0: array<string, bool>, 1: int} The excluded document refs and the never-arrived count.
	 */
	private function caseExclusionTotals(string $caseId): array {
		$excludedDocs = [];
		$neverArrived = 0;
		foreach ($this->exclusionsOfCase(caseId: $caseId) as $exclusion) {
			$docRef = (string)($exclusion['documentRef'] ?? '');
			if ($docRef === '') {
				$neverArrived++;
				continue;
			}

			$excludedDocs[$docRef] = true;
		}

		return [$excludedDocs, $neverArrived];
	}//end caseExclusionTotals()

	/**
	 * The collected mails grouped by conversation, each conversation's messages in date order.
	 *
	 * A message without a date sorts after the dated ones; ties keep the document id order.
	 * Conversations are listed by their first message.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return list<array{threadId: string, messages: list<array{documentId: string, sentAt: string}>}>
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-collected-e-mails-are-grouped-into-the-conversation-they-belong-to-req-wrc-006
	 */
	private function conversations(string $caseId): array {
		$grouped = [];
		foreach ($this->provenance->threadsForCase(caseId: $caseId) as $documentId => $thread) {
			$grouped[$thread['threadId']][] = ['documentId' => (string)$documentId, 'sentAt' => $thread['sentAt']];
		}

		$byDate = static fn (array $one, array $other): int => [($one['sentAt'] === ''), $one['sentAt'], $one['documentId']]
			<=> [($other['sentAt'] === ''), $other['sentAt'], $other['documentId']];

		$conversations = [];
		foreach ($grouped as $threadId => $messages) {
			usort($messages, $byDate);
			$conversations[] = ['threadId' => (string)$threadId, 'messages' => $messages];
		}

		usort(
			$conversations,
			static fn (array $one, array $other): int => $byDate($one['messages'][0], $other['messages'][0])
		);

		return $conversations;
	}//end conversations()

	/**
	 * Set a document on the case aside before review.
	 *
	 * @param string $caseId    The case uuid.
	 * @param array{documentRef: string, reason: string, note: string, userId: string} $exclusion The document's uuid, the reason (one of
	 *                          {@see self::REASONS}), what the handler wrote and who sets it aside.
	 *
	 * @return array<string, mixed> The exclusion as stored.
	 *
	 * @throws DisclosureCorpusRefused 400 for an unknown reason, 404 for a document not on the case,
	 *                          409 for an assessed or already excluded document.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	#[Override]
	public function exclude(string $caseId, array $exclusion): array {
		['documentRef' => $documentRef, 'reason' => $reason, 'note' => $note, 'userId' => $userId] = $exclusion;
		$this->assertExcludable(caseId: $caseId, documentRef: $documentRef, reason: $reason);
		$this->assertNotExcluded(caseId: $caseId, documentRef: $documentRef);

		$provenance = $this->provenance->forDocument(caseId: $caseId, documentId: $documentRef);

		return $this->record(
			caseId: $caseId,
			fields: [
				'documentRef' => $documentRef,
				'custodian' => $provenance['custodian'],
				'reason' => $reason,
				'note' => $note,
				'excludedBy' => $userId,
			]
		);
	}//end exclude()

	/**
	 * Refuse an unknown reason, a document not on the case, or an assessed document.
	 *
	 * @param string $caseId      The case uuid.
	 * @param string $documentRef The document's uuid.
	 * @param string $reason      One of {@see self::REASONS}.
	 *
	 * @return void
	 *
	 * @throws DisclosureCorpusRefused 400 for an unknown reason, 404 for a document not on the case,
	 *                          409 for an assessed document.
	 */
	private function assertExcludable(string $caseId, string $documentRef, string $reason): void {
		if (in_array($reason, self::REASONS, true) === false) {
			throw new DisclosureCorpusRefused(reason: 'unknown_reason', status: 400);
		}

		if (in_array($documentRef, $this->caseDocuments->idsFor(caseId: $caseId), true) === false) {
			throw new DisclosureCorpusRefused(reason: 'document_not_on_case', status: 404);
		}

		if ($this->assessments->findAssessment(caseId: $caseId, documentRef: $documentRef) !== null) {
			throw new DisclosureCorpusRefused(reason: 'document_assessed', status: 409);
		}
	}//end assertExcludable()

	/**
	 * Refuse a document the case already set aside.
	 *
	 * @param string $caseId      The case uuid.
	 * @param string $documentRef The document's uuid.
	 *
	 * @return void
	 *
	 * @throws DisclosureCorpusRefused 409 for an already excluded document.
	 */
	private function assertNotExcluded(string $caseId, string $documentRef): void {
		foreach ($this->exclusionsOfCase(caseId: $caseId) as $exclusion) {
			if ((string)($exclusion['documentRef'] ?? '') === $documentRef) {
				throw new DisclosureCorpusRefused(reason: 'document_excluded', status: 409);
			}
		}
	}//end assertNotExcluded()

	/**
	 * Record a candidate set aside before review.
	 *
	 * @param string               $caseId The case uuid.
	 * @param array<string, mixed> $fields The exclusion's fields; `case` and `excludedAt` are set here.
	 *
	 * @return array<string, mixed> The exclusion as stored.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	public function record(string $caseId, array $fields): array {
		[$objectService, $register, $schema] = $this->target();
		$row = array_filter($fields, static fn (mixed $value): bool => $value !== '' && $value !== null);
		$row['case'] = $caseId;
		$row['excludedAt'] = gmdate('Y-m-d\TH:i:s\Z');

		$saved = $objectService->saveObject(
			object: $row,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);
		if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
			$saved = $saved->jsonSerialize();
		}

		$this->access->reconcileAfterCreate(caseId: $caseId, created: 1);

		return (array)$saved;
	}//end record()

	/**
	 * The case document holding the same bytes, or ''.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $sha256 The candidate's hash.
	 *
	 * @return string The document uuid, or ''.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	public function duplicateOf(string $caseId, string $sha256): string {
		foreach ($this->caseDocuments->idsFor(caseId: $caseId) as $documentId) {
			$record = ($this->store->findRecord(recordId: $documentId) ?? []);
			if ((string)($record['integrity']['value'] ?? '') === $sha256) {
				return $documentId;
			}
		}

		return '';
	}//end duplicateOf()

	/**
	 * The exclusions of the case as the caller may read them: the rows a person is shown.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, array<string, mixed>> The exclusions.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-exclusion-before-review-is-kept-with-its-reason-req-wrc-003
	 */
	public function exclusions(string $caseId): array {
		[$objectService, $register, $schema] = $this->target();
		$filters = ['case' => $caseId, '_limit' => 1000];
		$rows = $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);

		return array_values(array_filter($rows, static fn (array $row): bool => (string)($row['case'] ?? '') === $caseId));
	}//end exclusions()

	/**
	 * Every exclusion of the case whoever asks, for a count or a check; never answered to a person.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return list<array<string, mixed>> The exclusions.
	 */
	private function exclusionsOfCase(string $caseId): array {
		return $this->access->recordsOf(schemaKey: self::EXCLUSION_SCHEMA, caseField: 'case', caseId: $caseId);
	}//end exclusionsOfCase()

	/**
	 * Count one document into its custodian and its system.
	 *
	 * @param string                              $caseId     The case uuid.
	 * @param string                              $documentId The document uuid.
	 * @param array<string, array<string, int>>   $custodians The custodian totals, changed in place.
	 * @param array<string, array<string, int>>   $systems    The system totals, changed in place.
	 *
	 * @return void
	 */
	private function count(string $caseId, string $documentId, array &$custodians, array &$systems): void {
		$record = ($this->store->findRecord(recordId: $documentId) ?? []);
		$provenance = $this->provenance->forDocument(caseId: $caseId, documentId: $documentId, record: $record);
		$bytes = (int)($record['bestandsomvang'] ?? 0);

		$custodian = $provenance['custodian'];
		if ($custodian !== '') {
			$custodians[$custodian] = ($custodians[$custodian] ?? $this->zero());
			$custodians[$custodian]['documents']++;
			$custodians[$custodian]['bytes'] += $bytes;
		}

		$system = $provenance['sourceSystem'];
		if ($system !== '') {
			$systems[$system] = ($systems[$system] ?? $this->zero());
			$systems[$system]['documents']++;
			$systems[$system]['bytes'] += $bytes;
		}
	}//end count()

	/**
	 * An empty total.
	 *
	 * @return array{documents: int, bytes: int, excluded: int}
	 */
	private function zero(): array {
		return ['documents' => 0, 'bytes' => 0, 'excluded' => 0];
	}//end zero()

	/**
	 * Totals keyed by name as a list.
	 *
	 * @param array<string, array<string, int>> $groups The totals.
	 * @param string                            $key    The name's key in each row.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function listed(array $groups, string $key): array {
		$rows = [];
		foreach ($groups as $name => $totals) {
			$rows[] = array_merge([$key => (string)$name], $totals);
		}

		return $rows;
	}//end listed()

	/**
	 * OpenRegister, the register and the exclusion schema.
	 *
	 * @return array{0: object, 1: string, 2: string}
	 *
	 * @throws RuntimeException When they are not there.
	 */
	private function target(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue(self::EXCLUSION_SCHEMA);
		if ($objectService === null || $register === '' || $schema === '') {
			throw new RuntimeException('The Woo exclusion schema is not configured');
		}

		return [$objectService, $register, $schema];
	}//end target()
}//end class
