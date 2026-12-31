<?php

/**
 * Dossiq case document provenance
 *
 * Where a document collected onto a case was found, read the same way for
 * every case type (document-provenance, REQ-DPV-001 and REQ-DPV-002): the
 * source, the system it came from, the custodian whose files held it, where
 * it sat, the search terms, and when and by whom it was collected.
 *
 * A copied file carries `provenance` on its own informatieobject. A document
 * linked from another case carries it on this case's zaakinformatieobject
 * join, because the record also belongs to the other case. This class hides
 * that difference from every reader: a collection report, a review batch
 * filter, a triage rule.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-provenance/spec.md#requirement-a-collected-document-carries-its-provenance-for-any-case-type-req-dpv-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentProvenanceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCaseDocumentsInterface;
use Override;

/**
 * Reads and filters the provenance of the documents on a case.
 *
 * @spec openspec/specs/document-provenance/spec.md#requirement-a-collected-document-carries-its-provenance-for-any-case-type-req-dpv-001
 */
class CaseDocumentProvenance implements CaseDocumentProvenanceInterface {

	/**
	 * The provenance fields, in the order a reader shows them.
	 */
	public const FIELDS = ['source', 'sourceSystem', 'custodian', 'location', 'terms', 'searchedAt', 'searchedBy'];

	/**
	 * Constructor.
	 *
	 * @param DocumentRecordStore $store         A document's record and its join to the case.
	 * @param DisclosureCaseDocumentsInterface    $caseDocuments Which documents are on the case.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentRecordStore $store,
		private readonly DisclosureCaseDocumentsInterface $caseDocuments,
	) {
	}//end __construct()

	/**
	 * One document's provenance on one case, with every field present.
	 *
	 * The record's own provenance wins (a copied file); otherwise this case's
	 * join (a linked document). `sourceSystem` falls back to `source` for a
	 * document collected before the system was recorded separately.
	 *
	 * @param string                    $caseId     The case uuid.
	 * @param string                    $documentId The document uuid.
	 * @param array<string, mixed>|null $record     The record when the caller already read it.
	 *
	 * @return array<string, string> Every field of FIELDS; '' where unknown.
	 *
	 * @spec openspec/specs/document-provenance/spec.md#requirement-a-collected-document-carries-its-provenance-for-any-case-type-req-dpv-001
	 */
	#[Override]
	public function forDocument(string $caseId, string $documentId, ?array $record = null): array {
		return $this->normalise(stored: $this->stored(document: [$caseId, $documentId], record: $record));
	}//end forDocument()

	/**
	 * Every document on the case with its provenance.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, array<string, string>> Keyed by document uuid.
	 *
	 * @spec openspec/specs/document-provenance/spec.md#requirement-a-collected-document-carries-its-provenance-for-any-case-type-req-dpv-001
	 */
	public function forCase(string $caseId): array {
		$rows = [];
		foreach ($this->caseDocuments->idsFor(caseId: $caseId) as $documentId) {
			$rows[$documentId] = $this->forDocument(caseId: $caseId, documentId: $documentId);
		}

		return $rows;
	}//end forCase()

	/**
	 * The documents of the case whose provenance matches every field of the filter.
	 *
	 * @param string                $caseId The case uuid.
	 * @param array<string, string> $filter Field => value; fields outside FILTER_FIELDS are refused.
	 *
	 * @return list<string> The matching document uuids.
	 *
	 * @throws InvalidArgumentException When the filter names a field provenance does not carry.
	 *
	 * @spec openspec/specs/document-provenance/spec.md#requirement-documents-are-selected-by-their-provenance-req-dpv-002
	 */
	#[Override]
	public function select(string $caseId, array $filter): array {
		$unknown = array_diff(array_keys($filter), self::FILTER_FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException('Unknown provenance filter field: ' . implode(', ', $unknown));
		}

		$selected = [];
		foreach ($this->forCase(caseId: $caseId) as $documentId => $provenance) {
			if ($this->matches(provenance: $provenance, filter: $filter) === true) {
				$selected[] = (string)$documentId;
			}
		}

		return $selected;
	}//end select()

	/**
	 * Whether a provenance matches every field of the filter; an empty filter matches all.
	 *
	 * @param array<string, string> $provenance The provenance, as forDocument() answers it.
	 * @param array<string, string> $filter     Field => value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/document-provenance/spec.md#requirement-documents-are-selected-by-their-provenance-req-dpv-002
	 */
	public function matches(array $provenance, array $filter): bool {
		foreach ($filter as $field => $value) {
			if (($provenance[$field] ?? '') !== trim((string)$value)) {
				return false;
			}
		}

		return true;
	}//end matches()

	/**
	 * The distinct non-empty values of one field over the case's documents, sorted.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $field  One of FILTER_FIELDS.
	 *
	 * @return list<string> The values.
	 *
	 * @spec openspec/specs/document-provenance/spec.md#requirement-documents-are-selected-by-their-provenance-req-dpv-002
	 */
	public function valuesOf(string $caseId, string $field): array {
		if (in_array($field, self::FILTER_FIELDS, true) === false) {
			return [];
		}

		$values = [];
		foreach ($this->forCase(caseId: $caseId) as $provenance) {
			if ($provenance[$field] !== '') {
				$values[$provenance[$field]] = true;
			}
		}

		$names = array_map('strval', array_keys($values));
		sort($names);

		return $names;
	}//end valuesOf()

	/**
	 * The mail header fields of one document on one case, as `provenance.mail` stores them.
	 *
	 * Addresses come back lower-cased and `senderDomain` is the part of
	 * `from` after the @. A document that is no mail, or was collected
	 * before its headers were read, answers `known` false and empty fields.
	 *
	 * @param string                    $caseId     The case uuid.
	 * @param string                    $documentId The document uuid.
	 * @param array<string, mixed>|null $record     The record when the caller already read it.
	 *
	 * @return array{
	 *     known: bool,
	 *     unreadable: bool,
	 *     from: string,
	 *     senderDomain: string,
	 *     to: list<string>,
	 *     cc: list<string>,
	 *     date: string,
	 *     messageId: string
	 * }
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
	 */
	#[Override]
	public function mailOf(string $caseId, string $documentId, ?array $record = null): array {
		return $this->mailFields(stored: $this->stored(document: [$caseId, $documentId], record: $record));
	}//end mailOf()

	/**
	 * The mail header fields of a stored provenance.
	 *
	 * @param array<string, mixed> $stored The provenance as stored.
	 *
	 * @return array<string, mixed> The fields mailOf() answers.
	 */
	private function mailFields(array $stored): array {
		$mail = self::storedMail(stored: $stored);
		$from = strtolower(trim($this->scalar(value: ($mail['from'] ?? ''))));

		return [
			'known' => $mail !== [],
			'unreadable' => (($mail['unreadable'] ?? false) === true),
			'from' => $from,
			'senderDomain' => self::domainOf(address: $from),
			'to' => $this->addresses(value: ($mail['to'] ?? [])),
			'cc' => $this->addresses(value: ($mail['cc'] ?? [])),
			'date' => trim($this->scalar(value: ($mail['date'] ?? ''))),
			'messageId' => trim($this->scalar(value: ($mail['messageId'] ?? ''))),
		];
	}//end mailFields()

	/**
	 * The stored mail headers, [] when the provenance holds none.
	 *
	 * @param array<string, mixed> $stored The provenance as stored.
	 *
	 * @return array<string, mixed> The mail headers.
	 */
	private static function storedMail(array $stored): array {
		$mail = ($stored['mail'] ?? null);
		if (is_array($mail) === false) {
			return [];
		}

		return $mail;
	}//end storedMail()

	/**
	 * The domain of an address, after its last @; '' when it has none.
	 *
	 * @param string $address The address.
	 *
	 * @return string The domain.
	 */
	private static function domainOf(string $address): string {
		if (str_contains($address, '@') === false) {
			return '';
		}

		return substr($address, (strrpos($address, '@') + 1));
	}//end domainOf()

	/**
	 * The mail header fields of every collected mail on the case.
	 *
	 * Only documents with mail fields (`known`) are listed; an unreadable
	 * mail is listed with `unreadable` true so a report can count it.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, array<string, mixed>> mailOf() per document uuid.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-collection-reported-by-sender-recipient-and-domain-req-wrr-004
	 */
	public function mailForCase(string $caseId): array {
		$mails = [];
		foreach ($this->caseDocuments->idsFor(caseId: $caseId) as $documentId) {
			$mail = $this->mailOf(caseId: $caseId, documentId: $documentId);
			if ($mail['known'] === true) {
				$mails[$documentId] = $mail;
			}
		}

		return $mails;
	}//end mailForCase()

	/**
	 * The conversation a collected mail belongs to, as its provenance records it.
	 *
	 * @param string                    $caseId     The case uuid.
	 * @param string                    $documentId The document uuid.
	 * @param array<string, mixed>|null $record     The document's record when the caller already has it.
	 *
	 * @return array{threadId: string, messageId: string, parentIds: list<string>, sentAt: string}
	 *         Every field empty for a document that is no collected mail.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-collected-e-mails-are-grouped-into-the-conversation-they-belong-to-req-wrc-006
	 */
	public function threadOf(string $caseId, string $documentId, ?array $record = null): array {
		return $this->threadFields(stored: $this->stored(document: [$caseId, $documentId], record: $record));
	}//end threadOf()

	/**
	 * The conversation fields of a stored provenance.
	 *
	 * @param array<string, mixed> $stored The provenance as stored.
	 *
	 * @return array{threadId: string, messageId: string, parentIds: list<string>, sentAt: string}
	 */
	private function threadFields(array $stored): array {
		$parentIds = [];
		foreach ((array)($stored['parentIds'] ?? []) as $parentId) {
			$parentId = trim($this->scalar(value: $parentId));
			if ($parentId !== '') {
				$parentIds[] = $parentId;
			}
		}

		return [
			'threadId' => trim($this->scalar(value: ($stored['threadId'] ?? ''))),
			'messageId' => trim($this->scalar(value: ($stored['messageId'] ?? ''))),
			'parentIds' => $parentIds,
			'sentAt' => trim($this->scalar(value: ($stored['sentAt'] ?? ''))),
		];
	}//end threadFields()

	/**
	 * The conversation of every collected mail on the case.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, array{threadId: string, messageId: string, parentIds: list<string>, sentAt: string}>
	 *         threadOf() per document uuid, only documents that carry a thread.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-collected-e-mails-are-grouped-into-the-conversation-they-belong-to-req-wrc-006
	 */
	#[Override]
	public function threadsForCase(string $caseId): array {
		$threads = [];
		foreach ($this->caseDocuments->idsFor(caseId: $caseId) as $documentId) {
			$thread = $this->threadOf(caseId: $caseId, documentId: (string)$documentId);
			if ($thread['threadId'] !== '') {
				$threads[(string)$documentId] = $thread;
			}
		}

		return $threads;
	}//end threadsForCase()

	/**
	 * A list of addresses, lower-cased, from a list or a single address.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return list<string>
	 */
	private function addresses(mixed $value): array {
		$list = [];
		foreach ((array)$value as $address) {
			$address = strtolower(trim($this->scalar(value: $address)));
			if ($address !== '') {
				$list[] = $address;
			}
		}

		return $list;
	}//end addresses()

	/**
	 * A scalar as a string; anything else as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function scalar(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end scalar()

	/**
	 * The provenance as stored: on the record, else on this case's join, else [].
	 *
	 * @param array{0: string, 1: string} $document The case uuid and the document uuid.
	 * @param array<string, mixed>|null   $record   The record when already read.
	 *
	 * @return array<string, mixed>
	 */
	private function stored(array $document, ?array $record): array {
		[$caseId, $documentId] = $document;
		$record = ($record ?? $this->store->findRecord(recordId: $documentId) ?? []);
		if (is_array($record['provenance'] ?? null) === true) {
			return $record['provenance'];
		}

		foreach ($this->store->joinsFor(recordId: $documentId, caseId: $caseId) as $join) {
			if (is_array($join['provenance'] ?? null) === true) {
				return $join['provenance'];
			}
		}

		return [];
	}//end stored()

	/**
	 * Every field present as a string, `sourceSystem` falling back to `source`.
	 *
	 * @param array<string, mixed> $stored The provenance as stored.
	 *
	 * @return array<string, string>
	 */
	private function normalise(array $stored): array {
		$row = [];
		foreach (self::FIELDS as $field) {
			$value = $stored[$field] ?? '';
			$row[$field] = '';
			if (is_scalar($value) === true) {
				$row[$field] = trim((string)$value);
			}
		}

		if ($row['sourceSystem'] === '') {
			$row['sourceSystem'] = $row['source'];
		}

		return $row;
	}//end normalise()
}//end class
