<?php

/**
 * The timeline entry a status move writes.
 *
 * SPLIT OUT OF `CaseStatusStore` RATHER THAN WRITTEN INSIDE IT. The store
 * exists to reach OpenRegister for the four schemas a transition touches, and
 * building a sentence, resolving two status names and deciding who the actor
 * was is none of that. Folding it in took the store's complexity from 41 to 53
 * for one concern that has nothing to do with persistence, which is what phpmd
 * was pointing at. The store still decides WHEN a move is recorded: it calls
 * this class once, from the one method all four movers reach.
 *
 * IT NEVER THROWS AT ITS CALLER. The case has already moved by the time the
 * entry is attempted, and refusing the move because the log could not be
 * written would trade a missing line for a lost transition.
 * {@see CaseTimeline::record()} answers rather than throws, and the name
 * lookup around it is guarded the same way.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Timeline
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
 * @spec openspec/specs/case-history-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Timeline;

use OCA\Dossiq\Service\Transitions\StatusTypeLookup;
use OCA\Dossiq\Service\Transitions\TransitionAsk;
use OCP\IUserSession;

/**
 * Writes one `statuswijziging` entry per recorded status move.
 *
 * @spec openspec/specs/case-history-surface/spec.md
 */
class StatusMoveEntry {

	/**
	 * The name a status is shown under.
	 *
	 * @var StatusDisplayName
	 */
	private readonly StatusDisplayName $statusNames;

	/**
	 * Constructor.
	 *
	 * @param CaseTimeline     $timeline    The one seam that writes a timeline entry.
	 * @param StatusTypeLookup $statuses    Resolves a statusType id to its administered name.
	 * @param IUserSession     $userSession Who is signed in, when the caller does not say.
	 */
	public function __construct(
		private readonly CaseTimeline $timeline,
		private readonly StatusTypeLookup $statuses,
		private readonly IUserSession $userSession,
	) {
		$this->statusNames = new StatusDisplayName(statuses: $statuses);
	}//end __construct()

	/**
	 * Record one status move on the case's timeline.
	 *
	 * THE MESSAGE CARRIES NAMES, THE FIELDS CARRY IDS. A status is a uuid on
	 * the case, and a timeline that read `a1b2c3…` at a handler would be worse
	 * than no line at all, so both statuses are resolved to their administered
	 * names for the sentence while `from` and `to` keep the ids a consumer can
	 * filter on.
	 *
	 * @param array<string, mixed> $move   The move: `caseId` (the case that moved), `toStatus` (the statusType it
	 *                                     moved into), `fromStatus` (the one it left, '' on a first status), `label`
	 *                                     (the transition's own label), `comment` (what the mover said, or null) and,
	 *                                     optionally, `actor` (who the caller says made the move, '' when unsaid).
	 * @param array<string, mixed> $record The statusRecord just written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public function record(array $move, array $record): void {
		$caseId = (string) ($move['caseId'] ?? '');
		$toStatus = (string) ($move['toStatus'] ?? '');
		if ($caseId === '' || $toStatus === '') {
			return;
		}

		$this->recordMove(caseId: $caseId, move: $this->moveOf(move: $move, record: $record));
	}//end record()

	/**
	 * The fields `recordMove` takes, read off the move the caller passed.
	 *
	 * @param array<string, mixed> $move   The move as `record` takes it.
	 * @param array<string, mixed> $record The statusRecord just written.
	 *
	 * @return array<string, mixed> The `to`, `from`, `label`, `comment`, `record` and `actor` fields.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	private function moveOf(array $move, array $record): array {
		return [
			'to' => (string) ($move['toStatus'] ?? ''),
			'from' => (string) ($move['fromStatus'] ?? ''),
			'label' => (string) ($move['label'] ?? ''),
			'comment' => ($move['comment'] ?? null),
			'record' => $record,
			'actor' => (string) ($move['actor'] ?? ''),
		];
	}//end moveOf()

	/**
	 * Write the timeline entry for one status move.
	 *
	 * @param string               $caseId The case that moved.
	 * @param array<string, mixed> $move   The `to` and `from` statusTypes, the transition's `label`, the mover's `comment`,
	 *                                     the statusRecord just written as `record` and the `actor` the caller named.
	 *
	 * @return void
	 *
	 * The record says how the actor made the move (`via`, REQ-CRS-24): the
	 * entry carries it in its fields, and the handler's sentence names it.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	private function recordMove(string $caseId, array $move): void {
		$publicLabel = $this->statuses->announcedLabelOf(statusTypeId: $move['to']);
		$via = (string)($move['record']['via'] ?? '');

		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKinds::STATUS_CHANGE,
			message: $this->sentence(move: ($move + ['via' => $via]), publicLabel: $publicLabel),
			options: [
				'fields' => $this->moveFields(move: $move, via: $via),
				'visibility' => $this->visibility(publicLabel: $publicLabel),
			],
		);
	}//end recordMove()

	/**
	 * The timeline fields of one status move: where from and to, who, why and how.
	 *
	 * @param array<string, mixed> $move The move, as recordMove() takes it.
	 * @param string               $via  How the actor made the move, '' when the record does not say.
	 *
	 * @return array<string, string> The fields, `via` only when the record names it.
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	private function moveFields(array $move, string $via): array {
		$record = $move['record'];
		$fields = [
			'from' => $move['from'],
			'to' => $move['to'],
			'actor' => $this->actor(named: $move['actor']),
			'explanation' => (string)($move['comment'] ?? ''),
			'label' => $move['label'],
			'statusRecordId' => (string)($record['id'] ?? ($record['@self']['id'] ?? '')),
		];
		if ($via !== '') {
			$fields['via'] = $via;
		}

		return $fields;
	}//end moveFields()

	/**
	 * Which side of the counter a status move belongs on.
	 *
	 * A status the organisation gave public words to is a status the applicant
	 * is meant to hear about. Every other move stays inside, which is the
	 * default the whole feed runs on.
	 *
	 * @param string $publicLabel The status's public label, '' when it has none.
	 *
	 * @return string `internal` or `public`.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	private function visibility(string $publicLabel): string {
		if ($publicLabel === '') {
			return CaseTimeline::INTERNAL;
		}

		return CaseTimeline::PUBLIC_ENTRY;
	}//end visibility()

	/**
	 * What a reader sees on the line.
	 *
	 * A PUBLIC ENTRY READS THE PUBLIC WORDS, AND ONLY THOSE. One entry is read
	 * by the handler and by the applicant, so a public move that spelled out
	 * the administered from-and-to names would hand the applicant the internal
	 * vocabulary of a workflow they are not part of. A status that was given
	 * public words is announced in them: "Status: In behandeling". Every other
	 * move keeps the handler's sentence, because nobody outside reads it.
	 *
	 * A MOVE MADE THROUGH THE ASSISTANT SAYS SO on the handler's sentence:
	 * the handler confirmed it and it ran with their rights, and the history
	 * names them and that it went through the assistant (REQ-CRS-24). The
	 * public words stay as they are; how a handler works is internal.
	 *
	 * @param array<string, mixed> $move        The statusType entered as `to`, the one left as `from` ('' on a first status),
	 *                                          and `via`.
	 * @param string               $publicLabel The status's public label, '' when it has none.
	 *
	 * @return string The sentence.
	 *
	 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	private function sentence(array $move, string $publicLabel): string {
		if ($publicLabel !== '') {
			return 'Status: ' . $publicLabel;
		}

		$suffix = '';
		if ((string)($move['via'] ?? '') === TransitionAsk::VIA_ASSISTANT) {
			$suffix = ' (via de assistent)';
		}

		$to = $this->statusName(statusTypeId: (string)$move['to']);
		$from = $this->statusName(statusTypeId: (string)$move['from']);

		if ($from === '') {
			return 'Status gezet op ' . $to . $suffix;
		}

		return 'Status gewijzigd van ' . $from . ' naar ' . $to . $suffix;
	}//end sentence()

	/**
	 * The administered name of a statusType, or its id when the name is not readable.
	 *
	 * The id is the honest fallback: a sentence reading "Status gewijzigd naar
	 * a1b2c3" is poor, and one reading "Status gewijzigd naar " is a bug report
	 * nobody can act on.
	 *
	 * @param string $statusTypeId The statusType uuid, or ''.
	 *
	 * @return string The name, the id, or '' when nothing was asked for.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function statusName(string $statusTypeId): string {
		return $this->statusNames->nameOf(statusTypeId: $statusTypeId);
	}//end statusName()

	/**
	 * Who made the move, as a user id, or '' for a move nobody signed.
	 *
	 * THE CALLER'S ANSWER WINS. `writeStatusRecord()` takes the actor, because
	 * the four-eyes rule needs to know who TOOK a step rather than who wrote
	 * the row, and the two are not the same claim. The session is the fallback
	 * for the callers that do not name one yet.
	 *
	 * A background job and a timer both move cases, and '' is the true answer
	 * for those rather than a name invented to fill the field.
	 *
	 * @param string $named Who the caller says made the move, '' when it did not say.
	 *
	 * @return string The uid, or ''.
	 */
	private function actor(string $named = ''): string {
		if (trim($named) !== '') {
			return trim($named);
		}

		return (string)($this->userSession->getUser()?->getUID() ?? '');
	}//end actor()
}//end class
