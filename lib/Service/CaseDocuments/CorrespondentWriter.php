<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Service\People\PersonLinkReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Throwable;

/**
 * The one place a document's correspondents are written.
 *
 * Two things happen together and never apart. The document gets `sender` and
 * `recipients`, which is what every surface reads, because those sit on the
 * row a list is already showing. And each correspondent gets a `dispatch`
 * row, which is what carries the date of ONE send to ONE party: a letter sent
 * twice to the same addressee is one recipient and two dispatches, and a
 * field on the document cannot say that.
 *
 * 🔴 THE FIELDS AND THE ROWS ARE WRITTEN IN ONE CALL ON PURPOSE. Two entry
 * points is how a document ends up naming an addressee with no dispatch
 * behind it, or a dispatch pointing at a party the document no longer names.
 * Callers hand in what they know and this decides the rest.
 *
 * 🔴 A FAILED DISPATCH WRITE DOES NOT LOSE THE FIELDS. The fields are the
 * answer to "who was this for"; the dispatch row is the audit of one send.
 * If OpenRegister refuses the second, the caller still gets the first, and
 * the failure is logged rather than thrown, because the act that triggered
 * this was filing a document and that document is already on the case.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */
class CorrespondentWriter {
	use SearchesObjects;

	/**
	 * @param DocumentCorrespondents $rules Which party a submitted value names.
	 * @param PersonLinkReader $people The parties of a case, read from OpenRegister.
	 * @param SettingsService $settingsService OpenRegister access and the dispatch schema.
	 * @param DocumentRecordStore $store The joins, for the case a document is on.
	 * @param DocumentListingLabels $labels The type and party names a listing row shows.
	 */
	public function __construct(
		private readonly DocumentCorrespondents $rules,
		private readonly PersonLinkReader $people,
		private readonly SettingsService $settingsService,
		private readonly DocumentRecordStore $store,
		private readonly DocumentListingLabels $labels,
	) {
	}//end __construct()

	/**
	 * The correspondent fields an edit to one document changes.
	 *
	 * 🔴 AN EDIT THAT NAMES NEITHER FIELD CHANGES NEITHER. A change to the
	 * title must not blank the sender somebody set yesterday, and "write every
	 * field the caller may edit" is exactly how that happens.
	 *
	 * The direction is the one the edit gives, else the one the document
	 * already has, because switching a document to outgoing is precisely when
	 * its sender stops being allowed.
	 *
	 * The case comes from the document's own JOIN, because a PATCH names one
	 * document and no case, and the correspondents of a document are the
	 * parties of the case it is filed on. A document joined to more than one
	 * case resolves against the first: the parties of the others are not this
	 * document's correspondents to offer.
	 *
	 * @param string $documentId The document uuid.
	 * @param array<string, mixed> $current The stored document.
	 * @param array<string, mixed> $metadata The submitted edit.
	 * @param string $direction The direction the document ends up with.
	 *
	 * @return array<string, mixed> The fields to patch, [] when the edit names neither.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-011-a-document-names-its-sender-and-its-recipients-and-both-are-parties
	 */
	public function applyEdit(string $documentId, array $current, array $metadata, string $direction): array {
		$edited = $this->editedCorrespondents(current: $current, metadata: $metadata);
		if ($edited === null) {
			return [];
		}

		$caseId = $this->caseOf(documentId: $documentId);
		$resolved = $this->resolveFor(
			caseId: $caseId,
			sender: $edited['sender'],
			recipients: $edited['recipients'],
			direction: $direction,
		);

		$this->recordDispatches(caseId: $caseId, documentId: $documentId, correspondents: $resolved);

		return ['sender' => $resolved['sender'], 'recipients' => $resolved['recipients']];
	}//end applyEdit()

	/**
	 * The sender and recipients after the edit, or null when the edit names neither.
	 *
	 * @param array<string, mixed> $current  The stored document.
	 * @param array<string, mixed> $metadata The submitted edit.
	 *
	 * @return array{sender: mixed, recipients: mixed}|null The submitted value of each, else the stored one.
	 */
	private function editedCorrespondents(array $current, array $metadata): ?array {
		$namesSender = array_key_exists('sender', $metadata);
		$namesRecipients = array_key_exists('recipients', $metadata);
		if ($namesSender === false && $namesRecipients === false) {
			return null;
		}

		return [
			'sender' => self::submittedOrStored(current: $current, metadata: $metadata, key: 'sender'),
			'recipients' => self::submittedOrStored(current: $current, metadata: $metadata, key: 'recipients'),
		];
	}//end editedCorrespondents()

	/**
	 * The submitted value of one field when the edit names it, else the stored one.
	 *
	 * @param array<string, mixed> $current  The stored document.
	 * @param array<string, mixed> $metadata The submitted edit.
	 * @param string               $key      The field.
	 *
	 * @return mixed The value; an explicitly submitted null stays null.
	 */
	private static function submittedOrStored(array $current, array $metadata, string $key): mixed {
		if (array_key_exists($key, $metadata) === true) {
			return $metadata[$key];
		}

		return ($current[$key] ?? null);
	}//end submittedOrStored()

	/**
	 * The case a document is filed on, read from its joins.
	 *
	 * @param string $documentId The document uuid.
	 *
	 * @return string The case uuid, or ''.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-011-a-document-names-its-sender-and-its-recipients-and-both-are-parties
	 */
	private function caseOf(string $documentId): string {
		try {
			$joins = $this->store->joinsFor(recordId: $documentId);
		} catch (Throwable) {
			return '';
		}

		foreach ($joins as $join) {
			$caseId = trim((string)($join['case'] ?? ''));
			if ($caseId !== '') {
				return $caseId;
			}
		}

		return '';
	}//end caseOf()

	/**
	 * The correspondents a document may carry, resolved against its case.
	 *
	 * Read-only: nothing is stored. The caller merges the answer into the
	 * record it is about to save, so an upload makes one write and not two.
	 *
	 * @param string $caseId The case the document is on.
	 * @param mixed $sender The submitted sender.
	 * @param mixed $recipients The submitted recipients.
	 * @param string $direction The document's direction.
	 *
	 * @return array{sender: string, recipients: array<int, string>} What may be stored.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-011-a-document-names-its-sender-and-its-recipients-and-both-are-parties
	 */
	public function resolveFor(string $caseId, mixed $sender, mixed $recipients, string $direction): array {
		return $this->rules->resolve(
			sender: $sender,
			recipients: $recipients,
			parties: $this->partiesOf(caseId: $caseId),
			direction: $direction,
		);
	}//end resolveFor()

	/**
	 * The party of a case holding an e-mail address, '' when nobody does.
	 *
	 * @param string $caseId The case.
	 * @param string $address The address, in any casing.
	 *
	 * @return string The party's identifier, or ''.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	public function partyHolding(string $caseId, string $address): string {
		if (trim($address) === '') {
			return '';
		}

		return $this->rules->partyHolding(address: $address, parties: $this->partiesOf(caseId: $caseId));
	}//end partyHolding()

	/**
	 * The parties a letter leaving this case is addressed to.
	 *
	 * The roles are asked IN ORDER and the first that answers wins, because
	 * they are not equal claims. A party explicitly named `geadresseerde` was
	 * put there for this; the requester is who a letter goes to when nobody
	 * said otherwise. Merging the two would post the beschikking to the
	 * applicant AND to whoever the handler had already addressed it to.
	 *
	 * @param string $caseId The case.
	 * @param array<int, string> $roles The link roles to try, most specific first.
	 *
	 * @return array<int, string> The identifiers, [] when no role answered.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	public function addressedParties(string $caseId, array $roles): array {
		$parties = $this->partiesOf(caseId: $caseId);
		foreach ($roles as $role) {
			$found = $this->partiesInRole(parties: $parties, role: $role);
			if ($found !== []) {
				return $found;
			}
		}

		return [];
	}//end addressedParties()

	/**
	 * The identifiers of the parties linked in one role, each once, in order.
	 *
	 * @param array<int|string, mixed> $parties The case's parties.
	 * @param string                   $role    The link role.
	 *
	 * @return array<int, string> The identifiers.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-013-the-writers-set-the-correspondent-not-the-person
	 */
	private function partiesInRole(array $parties, string $role): array {
		$inRole = array_filter(
			$parties,
			static fn(mixed $party): bool => is_array($party) === true && (string)($party['role'] ?? '') === $role
		);
		$identifiers = array_map(fn(array $party): string => $this->rules->identifierOf(party: $party), $inRole);

		return array_values(array_unique(array_filter($identifiers, static fn(string $id): bool => $id !== '')));
	}//end partiesInRole()

	/**
	 * A case's documents with their correspondents named, optionally narrowed
	 * to the ones naming one party.
	 *
	 * The parties are read ONCE for the whole listing, not once per document:
	 * a dossier of forty letters would otherwise make forty identical reads
	 * against OpenRegister to render one column.
	 *
	 * Each row also carries `documentType` and `partyName` for the Files tab
	 * (DocumentListingLabels).
	 *
	 * @param string $caseId The case.
	 * @param array<int, array<string, mixed>> $documents The documents.
	 * @param string $correspondent A party identifier to narrow to, or ''.
	 *
	 * @return array<int, array<string, mixed>> The documents, named and narrowed.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-015-the-correspondents-are-on-screen-and-can-be-filtered
	 * @spec openspec/changes/archive/2026-11-25-case-files-list-columns/specs/document-zaakdossier/spec.md#requirement-the-case-files-list-shows-the-document-columns-of-the-board-req-zak-col-01
	 */
	public function describeAll(string $caseId, array $documents, string $correspondent = ''): array {
		$parties = $this->partiesOf(caseId: $caseId);

		return $this->labels->label(documents: $this->described(documents: $documents, reader: ['correspondent' => $correspondent, 'parties' => $parties]));
	}//end describeAll()

	/**
	 * The documents that mention the correspondent, each with its correspondents described.
	 *
	 * @param array<int, mixed>                                            $documents The documents.
	 * @param array{correspondent: string, parties: array<int|string, mixed>} $reader    The correspondent to filter on ('' for
	 *                                                                                all), and the case's parties.
	 *
	 * @return array<int, array<string, mixed>> The described documents.
	 */
	private function described(array $documents, array $reader): array {
		$parties = $reader['parties'];
		$correspondent = $reader['correspondent'];
		$described = [];
		foreach ($documents as $document) {
			if (is_array($document) === false || $this->rules->mentions(document: $document, identifier: $correspondent) === false) {
				continue;
			}

			$described[] = array_merge($document, $this->rules->describe(document: $document, parties: $parties));
		}

		return $described;
	}//end described()

	/**
	 * Record one dispatch per correspondent of a document.
	 *
	 * Idempotent per party and role: a document saved twice with the same
	 * addressee keeps one row, because the second save is a correction and
	 * not a second send. A genuinely repeated send names its own date and is
	 * the caller's to record.
	 *
	 * @param string $caseId The case.
	 * @param string $documentId The informatieobject uuid.
	 * @param array{sender: string, recipients: array<int, string>} $correspondents What the document names.
	 *
	 * @return int How many dispatch rows were created.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-014-a-dispatch-record-is-written-per-correspondent
	 */
	public function recordDispatches(string $caseId, string $documentId, array $correspondents): int {
		if (trim($documentId) === '') {
			return 0;
		}

		return $this->dispatchedTo(document: ['caseId' => $caseId, 'documentId' => $documentId], correspondents: $correspondents);
	}//end recordDispatches()

	/**
	 * Write one dispatch of the document per wanted correspondent.
	 *
	 * @param array{caseId: string, documentId: string}             $document       The case, and the informatieobject uuid.
	 * @param array{sender: string, recipients: array<int, string>} $correspondents What the document names.
	 *
	 * @return int How many dispatch rows were created.
	 */
	private function dispatchedTo(array $document, array $correspondents): int {
		$written = 0;
		foreach (self::wantedDispatches(correspondents: $correspondents) as [$party, $role]) {
			$dispatch = new Dispatch(caseId: $document['caseId'], documentId: $document['documentId'], party: $party, role: $role);
			if ($this->writeDispatch(dispatch: $dispatch) === true) {
				$written++;
			}
		}

		return $written;
	}//end dispatchedTo()

	/**
	 * The party and role of every dispatch a document's correspondents ask for, sender first.
	 *
	 * @param array{sender?: string, recipients?: array<int, string>} $correspondents What the document names.
	 *
	 * @return array<int, array{0: string, 1: string}> Party and role pairs.
	 */
	private static function wantedDispatches(array $correspondents): array {
		$wanted = [];
		$sender = trim((string)($correspondents['sender'] ?? ''));
		if ($sender !== '') {
			$wanted[] = [$sender, DocumentCorrespondents::ROLE_SENDER];
		}

		foreach ((array)($correspondents['recipients'] ?? []) as $recipient) {
			$party = trim((string)$recipient);
			if ($party !== '') {
				$wanted[] = [$party, DocumentCorrespondents::ROLE_RECIPIENT];
			}
		}

		return $wanted;
	}//end wantedDispatches()

	/**
	 * The party links of a case, [] when OpenRegister cannot answer.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>> The links.
	 */
	private function partiesOf(string $caseId): array {
		if (trim($caseId) === '') {
			return [];
		}

		return $this->people->peopleOn(caseId: $caseId);
	}//end partiesOf()

	/**
	 * Write one dispatch row, unless the document already has that one.
	 *
	 * @param Dispatch $dispatch The party, role, document and case.
	 *
	 * @return bool True when a row was created.
	 */
	private function writeDispatch(Dispatch $dispatch): bool {
		$store = $this->dispatchStore();
		if ($store === null) {
			return false;
		}

		try {
			if ($this->hasDispatch(store: $store, dispatch: $dispatch) === true) {
				return false;
			}

			$this->saveDispatch(store: $store, dispatch: $dispatch);
		} catch (Throwable) {
			// The document is already on the case and already names the
			// party; a missing audit row is not worth losing that write.
			return false;
		}//end try

		return true;
	}//end writeDispatch()

	/**
	 * Where dispatch rows are stored, null when that is not configured.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null The store.
	 */
	private function dispatchStore(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue('dispatch_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end dispatchStore()

	/**
	 * Whether the document already has this dispatch.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store    The dispatch store.
	 * @param Dispatch                                                        $dispatch The dispatch.
	 *
	 * @return bool True when a row exists.
	 */
	private function hasDispatch(array $store, Dispatch $dispatch): bool {
		$existing = $this->searchObjectsAsArrays(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			filters: $dispatch->lookup(),
		);

		return $existing !== [];
	}//end hasDispatch()

	/**
	 * Store the dispatch row, dated today.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store    The dispatch store.
	 * @param Dispatch                                                        $dispatch The dispatch.
	 *
	 * @return void
	 */
	private function saveDispatch(array $store, Dispatch $dispatch): void {
		$this->saveObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			object: $dispatch->row(today: date('Y-m-d')),
		);
	}//end saveDispatch()
}//end class
