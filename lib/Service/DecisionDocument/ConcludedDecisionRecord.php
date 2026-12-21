<?php

/**
 * Dossiq concluded decision record.
 *
 * The domain record a concluded decision belongs to: which case owns it,
 * which decision reference it already carries, and, when the decision
 * departs from an advice it was referred for, the deviation mirrored onto
 * that advice request's audit trail.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Kernel\Contracts\AdvisoryCommitteeServiceInterface;
use OCA\Dossiq\Service\Audit\EntryNotWrittenException;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the record and case of a concluded decision, and records an advice deviation.
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */
class ConcludedDecisionRecord {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param AdvisoryCommitteeServiceInterface $bacService Advice-request audit writer (Awb art. 7:13 lid 7).
	 * @param LoggerInterface          $logger     Logger.
	 */
	public function __construct(
		private readonly AdvisoryCommitteeServiceInterface $bacService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the owning case UUID and any existing besluitRef for a decision.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $register The subject register (numeric ID or slug, may be empty).
	 * @param string $schema The subject schema (numeric ID or slug, may be empty).
	 * @param string $decisionId The decidesk decisionId stored on the record as `decisionRef`.
	 * @param string $subjectId The subject id from the event.
	 * @param string $externalRef The external reference (often the case/subject UUID).
	 *
	 * @return array{0:string,1:string,2:array<string,mixed>|null} [caseId, besluitId, decisionRecord].
	 *
	 * @spec openspec/changes/archive/2026-09-09-dossiq-delegation-via-events/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-003-the-zgw-besluit-is-materialised-from-the-decisionconcludedevent
	 */
	public function resolveCaseAndDecision(
		object $objectService,
		string $register,
		string $schema,
		string $decisionId,
		string $subjectId,
		string $externalRef,
	): array {
		return $this->caseAndDecisionOf(
			record: $this->decisionRecord(store: [$objectService, $register, $schema], decisionId: $decisionId),
			refs: ['subjectId' => $subjectId, 'externalRef' => $externalRef]
		);
	}//end resolveCaseAndDecision()

	/**
	 * The owning case and besluit a decision record names, or the case the references name when there is no record.
	 *
	 * @param mixed                                         $record The decision record, or null when none matched.
	 * @param array{subjectId: string, externalRef: string} $refs   The subject id and the external reference from the event.
	 *
	 * @return array{0:string,1:string,2:array<string,mixed>|null} [caseId, besluitId, decisionRecord].
	 */
	private function caseAndDecisionOf(mixed $record, array $refs): array {
		$externalRef = $refs['externalRef'];
		if (is_array($record) === true) {
			$caseId = (string)($record['case'] ?? $record['caseRef'] ?? $externalRef);
			$besluitId = (string)($record['besluitRef'] ?? '');
			return [$caseId, $besluitId, $record];
		}

		// No record matched: use the external reference (then subjectId) as the
		// case identifier; no existing besluit is known.
		$caseId = $refs['subjectId'];
		if ($externalRef !== '') {
			$caseId = $externalRef;
		}

		return [$caseId, '', null];
	}//end caseAndDecisionOf()

	/**
	 * The record that stores this decision as its `decisionRef`, when one is found.
	 *
	 * @param array{0: object, 1: string, 2: string} $store      The OpenRegister ObjectService, the subject register and
	 *                                                          the subject schema (numeric IDs or slugs, may be empty).
	 * @param string                                 $decisionId The decidesk decisionId.
	 *
	 * @return mixed The first match, or null when there is none or the lookup failed.
	 *
	 * @spec openspec/changes/archive/2026-09-09-dossiq-delegation-via-events/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-003-the-zgw-besluit-is-materialised-from-the-decisionconcludedevent
	 */
	private function decisionRecord(array $store, string $decisionId): mixed {
		$record = null;
		if ($store[1] !== '' && $store[2] !== '' && $decisionId !== '') {
			try {
				$record = $this->firstByDecisionRef(store: $store, decisionId: $decisionId);
			} catch (Throwable $e) {
				$this->logLookupFailed(error: $e->getMessage());
			}
		}

		return $record;
	}//end decisionRecord()

	/**
	 * The first record whose `decisionRef` is this decision, or null.
	 *
	 * @param array{0: object, 1: string, 2: string} $store      The ObjectService, the register and the schema.
	 * @param string                                 $decisionId The decidesk decisionId.
	 *
	 * @return mixed The first match, or null.
	 *
	 * @spec openspec/changes/archive/2026-09-09-dossiq-delegation-via-events/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-003-the-zgw-besluit-is-materialised-from-the-decisionconcludedevent
	 */
	private function firstByDecisionRef(array $store, string $decisionId): mixed {
		$matches = $this->searchObjectsAsArrays(
			objectService: $store[0],
			register: $store[1],
			schema: $store[2],
			filters: ['decisionRef' => $decisionId]
		);

		return ($matches[0] ?? null);
	}//end firstByDecisionRef()

	/**
	 * Log that the decisionRef lookup failed.
	 *
	 * @param string $error The failure message.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-09-dossiq-delegation-via-events/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-003-the-zgw-besluit-is-materialised-from-the-decisionconcludedevent
	 */
	private function logLookupFailed(string $error): void {
		$this->logger->warning('Dossiq DecisionConcludedListener: decisionRef lookup failed: ' . $error);
	}//end logLookupFailed()

	/**
	 * Mirror an Awb art. 7:13 lid 7 council deviation onto the linked BAC
	 * advice request.
	 *
	 * `DecisionValidator::assertPublishable()` already REFUSES to raise a
	 * bezwaarDecision that sets `advisoryOpinion`, clears `followsAdvice`
	 * and leaves `deviationRationale` empty, so by the time decidesk
	 * concludes, a deviating decision is guaranteed to carry its motivation.
	 * This method only records that fact on the advice request's own
	 * OpenRegister audit trail so the beroep dossier export can demonstrate
	 * compliance from either side of the referral.
	 *
	 * A decision that follows the advice, or that was never referred to a
	 * committee, is a no-op. An entry that cannot be written is logged here at
	 * error level with the full entry, so a failure never blocks besluit
	 * materialisation and is never swallowed silently.
	 *
	 * @param array<string,mixed>|null $decision The bezwaarDecision record, when one matched.
	 * @param string $decisionId The materialised ZGW Besluit ref, when known.
	 * @param string $subjectId The bezwaarDecision UUID from the event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-advisory-committee/spec.md
	 */
	public function recordCouncilDeviation(
		?array $decision,
		string $decisionId,
		string $subjectId,
	): void {
		$requestId = $this->deviatedRequestId(decision: $decision);
		if ($decision === null || $requestId === '') {
			return;
		}

		$rationale = (string)($decision['deviationRationale'] ?? '');

		// Prefer the materialised ZGW Besluit; fall back to the bezwaarDecision
		// itself, which IS the besluit op bezwaar when no ZGW ref is known yet.
		$reference = $decisionId;
		if ($reference === '') {
			$reference = (string)($decision['@self']['id'] ?? ($decision['id'] ?? $subjectId));
		}

		$this->writeDeviation(requestId: $requestId, deviation: ['reference' => $reference, 'rationale' => $rationale]);
	}//end recordCouncilDeviation()

	/**
	 * The advice request a decision deviates from, or '' when there is no deviation to record.
	 *
	 * @param array<string,mixed>|null $decision The bezwaarDecision record, when one matched.
	 *
	 * @return string The advice request id, or ''.
	 *
	 * @spec openspec/specs/bezwaar-advisory-committee/spec.md
	 */
	private function deviatedRequestId(?array $decision): string {
		if ($decision === null) {
			return '';
		}

		$requestId = (string)($decision['advisoryOpinion'] ?? '');
		if ($requestId === '') {
			// Never referred to a committee — there is no advice to deviate from.
			return '';
		}

		if ((bool)($decision['followsAdvice'] ?? true) === true) {
			return '';
		}

		return $requestId;
	}//end deviatedRequestId()

	/**
	 * Write the deviation on the advice request's audit trail, logging a failed entry.
	 *
	 * @param string                                      $requestId The advice request id.
	 * @param array{reference: string, rationale: string} $deviation The besluit reference and the deviation rationale.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-advisory-committee/spec.md
	 */
	private function writeDeviation(string $requestId, array $deviation): void {
		try {
			$this->bacService->recordCouncilDeviation(
				requestId: $requestId,
				decisionId: $deviation['reference'],
				rationaleRef: $deviation['rationale']
			);
		} catch (EntryNotWrittenException $notWritten) {
			// The besluit stands; the Awb art. 7:13 record of the deviation did
			// not land. Log the whole entry so it is not lost silently.
			$this->logger->error(
				'Dossiq DecisionConcludedListener: council deviation entry not written',
				$notWritten->logContext()
			);
		}
	}//end writeDeviation()
}//end class
