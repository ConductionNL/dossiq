<?php

/**
 * What a move writes, and what earlier moves wrote
 *
 * The write side of the status-transition engine: the case as it is stored,
 * the conflict check before a save, the closing result, the one save of a
 * move, its status record, its side effects and the history of the case. The
 * engine decides; every read of the store and every write goes through here.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Lifecycle\CaseEndingActs;
use OCA\Dossiq\Service\Mandate\MandateUseRecorder;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The store, the closing result and the side effects of a move, behind one class.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseMoveLedger {
	/**
	 * Constructor.
	 *
	 * @param CaseStatusStore $store OpenRegister persistence for the engine.
	 * @param CaseResultWriter $resultWriter Closing-result reader and writer.
	 * @param SideEffectDispatcher $dispatcher Side-effect dispatcher.
	 * @param LoggerInterface $logger The logger.
	 * @param MandateUseRecorder|null $mandateUses Records the mandate uses of a committed move in decidiq.
	 */
	public function __construct(
		private readonly CaseStatusStore $store,
		private readonly CaseResultWriter $resultWriter,
		private readonly SideEffectDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
		private readonly ?MandateUseRecorder $mandateUses = null,
	) {
	}//end __construct()

	/**
	 * The case as stored, or null when it is not there.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function load(string $caseId): ?array {
		return $this->store->loadCase(caseId: $caseId);
	}//end load()

	/**
	 * Re-load the case immediately before writing and refuse when another change landed in the meantime.
	 *
	 * @param string $caseId The case uuid.
	 * @param int $readVersion The `@self.version` captured at read time.
	 * @param string $currentId The status observed at read time.
	 *
	 * @return array<string, mixed> The freshly loaded case.
	 *
	 * @throws RuntimeException When the case is gone.
	 * @throws RefusedException When its version or its status changed.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function reloadUnchanged(string $caseId, int $readVersion, string $currentId): array {
		$caseAtSave = $this->store->loadCase(caseId: $caseId);
		if ($caseAtSave === null) {
			throw new RuntimeException('case_not_found');
		}

		self::assertUnchanged(caseAtSave: $caseAtSave, read: ['version' => $readVersion, 'status' => $currentId]);

		return $caseAtSave;
	}//end reloadUnchanged()

	/**
	 * Refuse the move when the case no longer has the version and status it was read with.
	 *
	 * @param array<string, mixed>               $caseAtSave The case as it is now.
	 * @param array{version: int, status: string} $read       The version and the status it was read with.
	 *
	 * @return void
	 *
	 * @throws RefusedException When another change reached the case first.
	 */
	private static function assertUnchanged(array $caseAtSave, array $read): void {
		$versionAtSave = (int)(($caseAtSave['@self']['version'] ?? ($caseAtSave['version'] ?? 0)));
		$statusAtSave = (string)($caseAtSave['status'] ?? '');
		if ($versionAtSave !== $read['version'] || $statusAtSave !== $read['status']) {
			throw new RefusedException(
				rule: 'transition-conflict',
				sentence: 'Another change reached this case first. Reload it and try again.',
				status: RefusedException::STATUS_REFUSED,
			);
		}
	}//end assertUnchanged()

	/**
	 * Write the result a closing move records onto the case payload. Not saved here.
	 *
	 * Returns the case unchanged when the target status is not final. When it
	 * is, the end date is settled, and with a result the archival future too,
	 * so all of it lands in the one save of the move.
	 *
	 * @param array<string, mixed> $case The case payload about to be saved.
	 * @param string $caseId The case uuid.
	 * @param string $toStatus The status being entered.
	 * @param string|null $resultTypeId The chosen result type, or null.
	 *
	 * @return array<string, mixed> The payload, with `endDate`, `result` and the archival fields when closing.
	 *
	 * @throws RuntimeException When a closing move carries no result type.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function close(array $case, string $caseId, string $toStatus, ?string $resultTypeId): array {
		if ($this->resultWriter->isFinalStatus(statusTypeId: $toStatus) === false) {
			return $case;
		}

		return $this->closed(case: $case, move: ['caseId' => $caseId, 'resultTypeId' => $resultTypeId]);
	}//end close()

	/**
	 * Settle the ending fields of a status set by hand: closed into a final status, cleared out of one.
	 *
	 * A free-form move bypasses the move stamp the guarded path runs, so before
	 * this a case an administrator dropped into a final status kept no end date
	 * (reports and the act menu still read it as open), and a case moved out of
	 * a final status kept its end date and archival claim while open again. Into
	 * a final status it closes as a guarded move does, result rule included; out
	 * of one it withdraws the end date, the ending act and the archival claim, as
	 * a reopen does (zrc-008).
	 *
	 * @param array<string, mixed> $case         The case payload about to be saved.
	 * @param string               $caseId       The case uuid.
	 * @param string               $toStatus     The status being entered.
	 * @param string|null          $resultTypeId The chosen result type, or null.
	 *
	 * @return array<string, mixed> The payload with its ending settled.
	 *
	 * @throws RefusedException When a closing move carries no result type the case type asks for.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function settleEnding(array $case, string $caseId, string $toStatus, ?string $resultTypeId): array {
		if ($this->resultWriter->isFinalStatus(statusTypeId: $toStatus) === true) {
			return $this->closed(case: $case, move: ['caseId' => $caseId, 'resultTypeId' => $resultTypeId]);
		}

		if (trim((string)($case['endDate'] ?? '')) === '') {
			return $case;
		}

		return array_merge(
			$case,
			['endDate' => '', CaseEndingActs::ENDING_FIELD => null, 'archiveNomination' => null, 'archiveActionDate' => null]
		);
	}//end settleEnding()

	/**
	 * The case payload with the end date settled and, when a result resolves, the result and its archival future.
	 *
	 * @param array<string, mixed>                           $case The case payload about to be saved.
	 * @param array{caseId: string, resultTypeId: string|null} $move The case uuid and the chosen result type, or null.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @throws RuntimeException When a closing move carries no result type.
	 */
	private function closed(array $case, array $move): array {
		$endDate = self::endDateOf(case: $case);
		$case['endDate'] = $endDate;

		return $this->withClosingResult(case: $case, move: $move, endDate: $endDate);
	}//end closed()

	/**
	 * The day the case ends: its own end date when it has one, today otherwise.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string Y-m-d.
	 */
	private static function endDateOf(array $case): string {
		$endDate = substr((string)($case['endDate'] ?? ''), 0, 10);
		if ($endDate === '') {
			$endDate = date('Y-m-d');
		}

		return $endDate;
	}//end endDateOf()

	/**
	 * The closed case with its result and the archival dates that result sets; unchanged when there is no result.
	 *
	 * @param array<string, mixed> $case    The case, with its end date.
	 * @param array{caseId: string, resultTypeId: string|null} $move    The case uuid and the chosen result type, or null.
	 * @param string               $endDate The end date, Y-m-d.
	 *
	 * @return array<string, mixed>
	 */
	private function withClosingResult(array $case, array $move, string $endDate): array {
		$resultId = $this->resultWriter->resolveClosingResult(
			caseId: $move['caseId'],
			caseTypeId: (string)($case['caseType'] ?? ''),
			resultTypeId: $move['resultTypeId'],
		);
		if ($resultId === null) {
			return $case;
		}

		$case['result'] = $resultId;

		return array_merge(
			$case,
			$this->resultWriter->archivalFuture(case: $case, resultTypeId: (string)$move['resultTypeId'], endDate: $endDate)
		);
	}//end withClosingResult()

	/**
	 * Save the case in the status it enters, once.
	 *
	 * With a read version the save carries it as `@self.version`, so the store
	 * refuses a write another move got in front of.
	 *
	 * @param array<string, mixed> $case The settled case payload.
	 * @param string $toStatus The status being entered.
	 * @param int|null $readVersion The version captured at read time, or null to save without one.
	 *
	 * @return array{0: array<string, mixed>, 1: int} The saved case and its new version.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function save(array $case, string $toStatus, ?int $readVersion = null): array {
		$case['status'] = $toStatus;
		$saved = $this->store->saveCase(case: self::withReadVersion(case: $case, readVersion: $readVersion));

		return [$saved, (int)(($saved['@self']['version'] ?? ($saved['version'] ?? 0)))];
	}//end save()

	/**
	 * The case payload carrying the version it was read at, so the save is refused when the case moved meanwhile.
	 *
	 * @param array<string, mixed> $case        The case payload.
	 * @param int|null             $readVersion The version it was read at, or null to save without one.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private static function withReadVersion(array $case, ?int $readVersion): array {
		if ($readVersion !== null) {
			$self = ($case['@self'] ?? null);
			if (is_array($self) === false) {
				$self = [];
			}

			$self['version'] = $readVersion;
			$case['@self'] = $self;
		}

		return $case;
	}//end withReadVersion()

	/**
	 * Refuse a status that is not one of the case type's.
	 *
	 * @param string $caseTypeId The case type.
	 * @param string $statusTypeId The status.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the status belongs to another case type.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function assertStatusOfCaseType(string $caseTypeId, string $statusTypeId): void {
		$this->store->assertStatusBelongsToCaseType(caseTypeId: $caseTypeId, statusTypeId: $statusTypeId);
	}//end assertStatusOfCaseType()

	/**
	 * Write the status record of a move.
	 *
	 * A move made through the assistant carries its `via` onto the record (REQ-CRS-24).
	 *
	 * @param string $caseId The case uuid.
	 * @param array<string, mixed> $move `fromStatus`, `toStatus`, `label`, `comment`, `actor`, `evaluatedGuards`, `noWorkflowTemplate`,
	 *                                  and `via` when the actor made it through the assistant.
	 *
	 * @return array<string, mixed> The status record.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	public function record(string $caseId, array $move): array {
		// The move is committed: the mandate uses its guards confirmed are uses now (mandate-matrix-asks-decidiq 1.2).
		$this->mandateUses?->recordConfirmed(caseId: $caseId, evaluatedGuards: (array)($move['evaluatedGuards'] ?? []));

		return $this->store->writeStatusRecord(
			move: [
				'caseId' => $caseId,
				'toStatus' => (string)$move['toStatus'],
				'fromStatus' => (string)$move['fromStatus'],
				'label' => (string)$move['label'],
				'comment' => $move['comment'],
				'actor' => (string)$move['actor'],
				'via' => (string)($move['via'] ?? ''),
			],
			verdict: ['evaluatedGuards' => $move['evaluatedGuards'], 'noWorkflowTemplate' => $move['noWorkflowTemplate']],
		);
	}//end record()

	/**
	 * Run the actions of a move, in order, with the move and its record as their context.
	 *
	 * @param array<int, array<string, mixed>> $actions The actions to run.
	 * @param array<string, mixed> $case The saved case.
	 * @param array<string, mixed> $move The move, as given to {@see self::record()}.
	 * @param array<string, mixed> $record The status record of the move.
	 *
	 * @return array<int, array<string, mixed>> One result row per action.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function dispatch(array $actions, array $case, array $move, array $record): array {
		return $this->dispatcher->dispatch(
			actions: $actions,
			case: $case,
			transitionContext: self::transitionContextOf(move: $move, record: $record)
		);
	}//end dispatch()

	/**
	 * The transition context the action handlers read.
	 *
	 * @param array<string, mixed> $move   The move.
	 * @param array<string, mixed> $record The statusRecord it wrote.
	 *
	 * @return array{fromStatus: string, toStatus: string, transitionLabel: string, userId: string, statusRecordUuid: string}
	 */
	private static function transitionContextOf(array $move, array $record): array {
		return [
			'fromStatus' => (string)$move['fromStatus'],
			'toStatus' => (string)$move['toStatus'],
			'transitionLabel' => (string)$move['label'],
			'userId' => (string)$move['actor'],
			'statusRecordUuid' => (string)($record['id'] ?? ''),
		];
	}//end transitionContextOf()

	/**
	 * Write the results of the dispatched actions back onto the status record.
	 *
	 * A record without an id is left as it is. A write that fails is logged at
	 * error and the record is answered as it stood: the move has happened.
	 *
	 * @param array<string, mixed> $record The status record.
	 * @param array<int, array<string, mixed>> $dispatched The result rows.
	 *
	 * @return array<string, mixed> The record, updated when it could be.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function writeBack(array $record, array $dispatched): array {
		$statusRecordId = (string)($record['id'] ?? '');
		if ($statusRecordId === '') {
			return $record;
		}

		$record['dispatchedActions'] = $dispatched;

		return $this->persisted(record: $record, statusRecordId: $statusRecordId);
	}//end writeBack()

	/**
	 * Store the record; a failure is logged and the record is answered as it stood.
	 *
	 * @param array<string, mixed> $record         The status record with its result rows.
	 * @param string               $statusRecordId The record's id, for the log.
	 *
	 * @return array<string, mixed> The record, updated when it could be.
	 */
	private function persisted(array $record, string $statusRecordId): array {
		try {
			return $this->store->updateStatusRecord(record: $record);
		} catch (\Throwable $e) {
			$this->logger->error(
				'StatusTransitionService: dispatchedActions persist failed',
				['exception' => $e->getMessage(), 'statusRecord' => $statusRecordId],
			);
		}

		return $record;
	}//end persisted()

	/**
	 * The status records of a case, unsorted, or null when they cannot be read.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function history(string $caseId): ?array {
		return $this->store->findStatusRecords(caseId: $caseId);
	}//end history()
}//end class
