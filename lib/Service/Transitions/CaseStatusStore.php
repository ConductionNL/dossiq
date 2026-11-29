<?php

/**
 * Dossiq Case Status Store.
 *
 * Every OpenRegister read and write the status-transition engine performs.
 * Split out of StatusTransitionService so that service keeps only the
 * decision logic — which transition is available, whether its guards pass,
 * whether a concurrent write landed — while the mechanics of reaching the
 * object store live here: resolving the ObjectService bridge, reading the
 * register/schema ids out of configuration, coercing ObjectEntity results
 * to plain arrays, and translating a missing bridge or an unconfigured
 * schema into the engine's static error codes.
 *
 * The store covers four schemas the engine touches — `case`, `statusRecord`,
 * `caseType` and `statusType` — because they share exactly one concern:
 * they are the persistence surface of a single `case.status` transition.
 * Static error messages only; never bubble exception detail to callers.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\JsonEncodedStringProperties;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCA\Dossiq\Service\Timeline\StatusMoveEntry;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * OpenRegister persistence for the status-transition engine.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseStatusStore {
	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settingsService  Bridge to OpenRegister + config.
	 * @param StatusTypeLookup  $statusTypeLookup Reads a statusType, by id or by name.
	 * @param LoggerInterface   $logger           The logger.
	 * @param StatusMoveEntry|null $moveEntry    The timeline entry a recorded move writes.
	 * @param TranslatedText       $text         Reads a translatable status description as text, in the reader's language.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly StatusTypeLookup $statusTypeLookup,
		private readonly LoggerInterface $logger,
		private readonly ?StatusMoveEntry $moveEntry = null,
		private readonly TranslatedText $text = new TranslatedText(),
	) {
	}//end __construct()

	/**
	 * Load a case from OpenRegister.
	 *
	 * @param string $caseId Case UUID.
	 *
	 * @return array<string, mixed>|null The case, or null when unavailable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function loadCase(string $caseId): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$caseSchema = $this->settingsService->getConfigValue(key: 'case_schema');
		if ($register === '' || $caseSchema === '') {
			return null;
		}

		try {
			return $this->toArray(value: $objectService->find($caseId, new ObjectFindOptions(register: $register, schema: $caseSchema)));
		} catch (\Throwable $e) {
			$this->logger->error(
				'StatusTransitionService: loadCase failed',
				['exception' => $e->getMessage(), 'caseId' => $caseId],
			);
			return null;
		}
	}//end loadCase()

	/**
	 * Persist the (mutated) case via ObjectService.
	 *
	 * The case's JSON-encoded string properties are written encoded, whatever
	 * shape the loaded case carried them in.
	 *
	 * @param array<string, mixed> $case Case payload.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @throws RuntimeException When OpenRegister or the case schema is unavailable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function saveCase(array $case): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('storage_unavailable');
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$caseSchema = $this->settingsService->getConfigValue(key: 'case_schema');
		if ($register === '' || $caseSchema === '') {
			throw new RuntimeException('case_schema_not_configured');
		}

		// A case loaded from OpenRegister carries its JSON-encoded string
		// properties DECODED (skippedPhases, statusHistory, ...), and this is a
		// whole-object write, so they go back in their declared string shape;
		// otherwise every act that saves a case after an early ending is
		// refused with "skippedPhases should be type 'string or null'".
		$case = (new JsonEncodedStringProperties())->reencode(object: $case, schemaSlug: 'case');

		return $this->toArray(
			value: $objectService->saveObject(
				object: $case,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $caseSchema))
			)
		);
	}//end saveCase()

	/**
	 * Write a statusRecord row for a transition.
	 *
	 * @param string $caseId Case UUID.
	 * @param string $toStatus Target statusType UUID.
	 * @param string $fromStatus Prior statusType UUID.
	 * @param string $label Transition label.
	 * @param string|null $comment Free-form comment.
	 * @param array<int, array<string, mixed>> $evaluatedGuards Guard snapshots.
	 * @param bool $noWorkflowTemplate Flag for free-form transitions.
	 * @param string $actor Who made the move, or the empty string when the caller names nobody.
	 * @param string $via How the actor made it: '' by hand, `assistant` on confirming the assistant's proposal.
	 *
	 * @return array<string, mixed> The written statusRecord.
	 *
	 * @throws RuntimeException When OpenRegister or the statusRecord schema is unavailable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	public function writeStatusRecord(
		string $caseId,
		string $toStatus,
		string $fromStatus,
		string $label,
		?string $comment,
		array $evaluatedGuards,
		bool $noWorkflowTemplate,
		string $actor = '',
		string $via = '',
	): array {
		$move = ['caseId' => $caseId, 'toStatus' => $toStatus, 'fromStatus' => $fromStatus];
		$move += ['label' => $label, 'comment' => $comment, 'actor' => $actor, 'via' => $via];
		$record = $this->saveStatusRecord(move: $move, verdict: ['evaluatedGuards' => $evaluatedGuards, 'noWorkflowTemplate' => $noWorkflowTemplate]);
		$this->recordMoveEntry(move: $move, record: $record);

		return $record;
	}//end writeStatusRecord()

	/**
	 * Save the statusRecord row of a move.
	 *
	 * @param array<string, mixed> $move    The move: caseId, toStatus, fromStatus, label, comment, actor, via.
	 * @param array<string, mixed> $verdict The evaluatedGuards snapshots and the noWorkflowTemplate flag.
	 *
	 * @return array<string, mixed> The written statusRecord.
	 *
	 * @throws RuntimeException When OpenRegister or the statusRecord schema is unavailable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function saveStatusRecord(array $move, array $verdict): array {
		[$objectService, $register, $recordSchema] = $this->statusRecordStore();

		$payload = [
			'case' => $move['caseId'],
			'statusType' => $move['toStatus'],
			'transitionLabel' => $move['label'],
			'evaluatedGuards' => $verdict['evaluatedGuards'],
			'dispatchedActions' => [],
			'noWorkflowTemplate' => $verdict['noWorkflowTemplate'],
		];

		// WHO made this move. The four-eyes rule reads this chain to find who
		// performed a named earlier act, and before this property the only
		// answer was the row's OpenRegister owner, which is a fact about who
		// wrote the record rather than about who took the step. They agree
		// today and they are not the same claim. Written only when the caller
		// names somebody: an empty string is not an actor, and a record
		// stamped with one would read as a move nobody made.
		if (trim($move['actor']) !== '') {
			$payload['actor'] = $move['actor'];
		}

		// The prior statusType UUID, the comment and how the actor made the
		// move (REQ-CRS-24), each only when neither null nor empty.
		foreach (['fromStatus' => $move['fromStatus'], 'description' => $move['comment'], 'via' => $move['via']] as $key => $value) {
			if ((string)$value !== '') {
				$payload[$key] = $value;
			}
		}

		return $this->toArray(
			value: $objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $recordSchema))
			)
		);
	}//end saveStatusRecord()

	/**
	 * Hand a written move to the timeline.
	 *
	 * @param array<string, mixed> $move   The move: caseId, toStatus, fromStatus, label, comment, actor.
	 * @param array<string, mixed> $record The written statusRecord.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function recordMoveEntry(array $move, array $record): void {
		$this->moveEntry?->record(
			caseId: $move['caseId'],
			toStatus: $move['toStatus'],
			fromStatus: $move['fromStatus'],
			label: $move['label'],
			comment: $move['comment'],
			record: $record,
			actor: $move['actor'],
			via: $move['via'],
		);
	}//end recordMoveEntry()

	/**
	 * The object service, register and statusRecord schema.
	 *
	 * @return array{0: object, 1: string, 2: string} The store.
	 *
	 * @throws RuntimeException When OpenRegister or the statusRecord schema is unavailable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function statusRecordStore(): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('storage_unavailable');
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$recordSchema = $this->settingsService->getConfigValue(key: 'status_record_schema');
		if ($register === '' || $recordSchema === '') {
			throw new RuntimeException('status_record_schema_not_configured');
		}

		return [$objectService, $register, $recordSchema];
	}//end statusRecordStore()

	/**
	 * Where the move's timeline entry is built.
	 *
	 * Nothing here. {@see StatusMoveEntry} builds it, and this class calls it
	 * once, from {@see self::writeStatusRecord()}. That method is the one place
	 * all four movers reach: the guarded transition, the admin free-form move,
	 * the ending acts and a reopen. A writer placed in the engine instead would
	 * have covered the first two and left a closed case with no line saying it
	 * closed.
	 *
	 * A derived move writes no statusRecord and never reaches here.
	 * `DerivedStatusTimelineListener` records that one, after the save lands.
	 *
	 * @see StatusMoveEntry
	 * @see \OCA\Dossiq\Listener\DerivedStatusTimelineListener
	 */

	/**
	 * Persist an updated statusRecord.
	 *
	 * Returns the record untouched when OpenRegister is unavailable — the
	 * caller treats a failed dispatched-action write-back as non-fatal.
	 *
	 * @param array<string, mixed> $record Current record payload.
	 *
	 * @return array<string, mixed> The saved (or unchanged) statusRecord.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function updateStatusRecord(array $record): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return $record;
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$recordSchema = $this->settingsService->getConfigValue(key: 'status_record_schema');
		if ($register === '' || $recordSchema === '') {
			return $record;
		}

		return $this->toArray(
			value: $objectService->saveObject(
				object: $record,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $recordSchema))
			)
		);
	}//end updateStatusRecord()

	/**
	 * Fetch every statusRecord written for a case, unordered.
	 *
	 * OpenRegister's ObjectService exposes `searchObjects($query)` — there is
	 * NO `findObjects()` method. Register/schema context lives under the
	 * `@self` block; the `case` field filter sits at the top level as a
	 * server-side equality match.
	 *
	 * @param string $caseId Case UUID.
	 *
	 * @return array<int, array<string, mixed>>|null The records, or null when
	 *                                               the history cannot be read.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function findStatusRecords(string $caseId): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$query = $this->statusRecordQuery(caseId: $caseId);
		if ($query === null) {
			return null;
		}

		$records = $this->searchStatusRecords(objectService: $objectService, query: $query);
		if ($records === null) {
			return null;
		}

		return $this->recordArrays(records: $records);
	}//end findStatusRecords()

	/**
	 * The searchObjects() query for a case's status records, or null when they are not configured.
	 *
	 * @param string $caseId Case UUID.
	 *
	 * @return array<string, mixed>|null The query.
	 */
	private function statusRecordQuery(string $caseId): ?array {
		$register = $this->settingsService->getConfigValue(key: 'register');
		$recordSchema = $this->settingsService->getConfigValue(key: 'status_record_schema');
		if ($register === '' || $recordSchema === '') {
			return null;
		}

		return [
			'@self' => [
				'register' => (int)$register,
				'schema' => (int)$recordSchema,
			],
			'case' => $caseId,
		];
	}//end statusRecordQuery()

	/**
	 * Run the status record search; a failed read is logged and answers null.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $query         The query, its `case` the case UUID.
	 *
	 * @return array<int, mixed>|null The records found, or null when the history cannot be read.
	 */
	private function searchStatusRecords(object $objectService, array $query): ?array {
		try {
			$records = $objectService->searchObjects($query);
		} catch (\Throwable $e) {
			$this->logger->error(
				'StatusTransitionService: replay searchObjects failed',
				['exception' => $e->getMessage(), 'caseId' => $query['case']],
			);
			return null;
		}//end try

		if (is_array($records) === true) {
			return $records;
		}

		return [];
	}//end searchStatusRecords()

	/**
	 * Every record as an array.
	 *
	 * @param array<int, mixed> $records The records found.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 */
	private function recordArrays(array $records): array {
		$list = [];
		foreach ($records as $record) {
			$list[] = $this->toArray(value: $record);
		}

		return $list;
	}//end recordArrays()

	/**
	 * Look up a human-readable status name for the case-detail panel header.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return string The status name, or the empty string when unresolvable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function lookupStatusName(string $statusTypeId): string {
		return $this->statusTypeLookup->nameFor(statusTypeId: $statusTypeId);
	}//end lookupStatusName()

	/**
	 * Look up the colour a status is drawn in.
	 *
	 * The case page's transition strip renders the current status as a badge,
	 * and a badge with no colour says the same thing about every status. The
	 * colour travels with the status name rather than being fetched a second
	 * time by the browser: both come off the same row, and a second round trip
	 * to colour a label the page already has is a request nobody needs.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return string The colour name, or the empty string when the status
	 *                carries none. The frontend falls back to grey.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function lookupStatusColour(string $statusTypeId): string {
		$colour = ($this->statusTypeLookup->rowFor(statusTypeId: $statusTypeId)['colour'] ?? '');

		if (is_string($colour) === false) {
			return '';
		}

		return $colour;
	}//end lookupStatusColour()

	/**
	 * The explanation an administrator wrote on a status.
	 *
	 * `statusType.description` has existed for as long as the schema has, and
	 * nothing rendered it: an administrator who wrote one was writing into a
	 * field nobody read. It travels with the name and the colour because all
	 * three come off the same row, and a second round trip to fetch a sentence
	 * the page is already asking about is a request nobody needs.
	 *
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return string The description, or the empty string.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function lookupStatusDescription(string $statusTypeId): string {
		return $this->text->forReader(value: ($this->statusTypeLookup->rowFor(statusTypeId: $statusTypeId)['description'] ?? ''));
	}//end lookupStatusDescription()

	/**
	 * Validate that a statusType belongs to the case's caseType.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 * @param string $statusTypeId StatusType UUID.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the statusType is not a child of the caseType.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function assertStatusBelongsToCaseType(string $caseTypeId, string $statusTypeId): void {
		$unconfigured = in_array('', [$caseTypeId, $statusTypeId], true);
		if ($unconfigured === true) {
			throw new RuntimeException('case_type_not_configured');
		}

		// 🔴 THE LINK LIVES ON THE CHILD. This asked the CASE TYPE for a
		// `statusTypes` list, a property the schema does not declare — every
		// `statusType` carries a `caseType` back-reference instead. The list was
		// therefore empty on every real case type, the membership loop matched
		// nothing, and an admin's free-form move was refused with
		// `status_type_not_in_case_type` whatever it was asked to do. Reading
		// the back-reference asks the question the schema can answer.
		$parent = ($this->statusTypeLookup->rowFor(statusTypeId: $statusTypeId)['caseType'] ?? '');
		if (is_array($parent) === true) {
			$parent = ($parent['id'] ?? ($parent['uuid'] ?? ''));
		}

		if ((string)$parent !== $caseTypeId) {
			throw new RuntimeException('status_type_not_in_case_type');
		}
	}//end assertStatusBelongsToCaseType()

	/**
	 * Coerce ObjectService results to an array.
	 *
	 * @param mixed $value Raw result.
	 *
	 * @return array<string, mixed> The coerced array, empty when uncoercible.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function toArray(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		if (is_object($value) === true) {
			if (method_exists($value, 'jsonSerialize') === true) {
				$serialized = $value->jsonSerialize();
				if (is_array($serialized) === true) {
					return $serialized;
				}
			}
		}

		return [];
	}//end toArray()
}//end class
