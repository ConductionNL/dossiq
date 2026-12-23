<?php

/**
 * Dossiq grant accountability actions.
 *
 * The steps a handler takes on a grant case after the decision: record an
 * interim report the grant holder handed in, assess it, and settle the grant.
 * Each act starts from the case, finds the grant's execution itself and
 * writes through the grant services, so the caller never names an execution
 * or report it could not see. Settling below the advances paid proposes a
 * recovery, which the settlement service creates as a draft. Every act
 * records a line on the case history.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use OCA\Dossiq\Service\Subsidie\TussenrapportageService;
use OCA\Dossiq\Service\Subsidie\VaststellingService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\TimelineKinds;

/**
 * Record and assess interim reports and settle a grant, from its case.
 *
 * A refusal because of the case's state throws DomainException (the caller
 * answers 409); a refusal because of the input throws InvalidArgumentException
 * (400). Both are thrown before anything is written.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */
class GrantAccountabilityActions {

	/**
	 * Constructor.
	 *
	 * @param GrantAccountabilityOverview $overview     Finds the case's grant chain.
	 * @param TussenrapportageService     $reports      Writes interim reports.
	 * @param VaststellingService         $settlements  Writes the settlement and its recovery.
	 * @param CaseTimeline                $timeline     Records each act on the case history.
	 */
	public function __construct(
		private readonly GrantAccountabilityOverview $overview,
		private readonly TussenrapportageService $reports,
		private readonly VaststellingService $settlements,
		private readonly CaseTimeline $timeline,
	) {
	}//end __construct()

	/**
	 * Record an interim report the grant holder handed in; it then waits for an assessment.
	 *
	 * @param string $caseId    The case UUID.
	 * @param string $periodEnd The last day the report covers (Y-m-d).
	 * @param string $progress  What the grant holder reports, may be empty.
	 *
	 * @return array<string, mixed> The stored report.
	 *
	 * @throws InvalidArgumentException When the period end is not a date.
	 * @throws DomainException          When the case has no running grant.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function recordInterimReport(string $caseId, string $periodEnd, string $progress): array {
		$periodEnd = $this->dayOf(value: $periodEnd);
		$execution = $this->runningExecution(chain: $this->overview->chainOf(caseId: $caseId));

		$payload = ['rapportagePeriodEnd' => $periodEnd];
		if (trim($progress) !== '') {
			$payload['substantiveProgress'] = trim($progress);
		}

		$report = $this->reports->recordReceived(uitvoeringId: $execution, payload: $payload);

		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKinds::DOCUMENT,
			message: 'Interim report received for the period up to '.$periodEnd,
			fields: ['act' => 'added', 'documentId' => (string)($report['id'] ?? ''), 'title' => 'Interim report'],
		);

		return $report;
	}//end recordInterimReport()

	/**
	 * Assess the interim report that waits for it: approved, or sent back with corrections.
	 *
	 * @param string     $caseId         The case UUID.
	 * @param string     $outcome        `approved` or `corrections`.
	 * @param string     $explanation    The assessment; required with corrections.
	 * @param float|null $approvedAmount The amount approved, when the report claims one.
	 *
	 * @return array<string, mixed> The assessed report.
	 *
	 * @throws InvalidArgumentException On an unknown outcome or corrections without an explanation.
	 * @throws DomainException          When no report waits for an assessment.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function assessInterimReport(string $caseId, string $outcome, string $explanation, ?float $approvedAmount): array {
		$explanation = trim($explanation);
		if (in_array($outcome, ['approved', 'corrections'], true) === false) {
			throw new InvalidArgumentException('Choose whether the report is approved or needs corrections.');
		}

		if ($outcome === 'corrections' && $explanation === '') {
			throw new InvalidArgumentException('Say which corrections the report needs.');
		}

		$chain = $this->overview->chainOf(caseId: $caseId);
		$this->runningExecution(chain: $chain);
		$report = $this->overview->awaitingReport(reports: $chain['reports']);
		if ($report === null) {
			throw new DomainException('No interim report on this case waits for an assessment.');
		}

		if ($outcome === 'approved') {
			$assessed = $this->reports->approveReport(reportId: $report['id'], beoordelingsoordeel: $explanation === '' ? null : $explanation, approvedAmount: $approvedAmount);
			$message  = 'Interim report up to '.$report['periodEnd'].' approved';
		} else {
			$assessed = $this->reports->partialApprove(reportId: $report['id'], correctionRequest: $explanation, currentTeller: $report['amendments']);
			$message  = 'Interim report up to '.$report['periodEnd'].' sent back for corrections';
		}

		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKinds::DOCUMENT,
			message: $message,
			fields: ['act' => 'reviewed', 'documentId' => $report['id'], 'title' => 'Interim report'],
		);

		return $assessed;
	}//end assessInterimReport()

	/**
	 * Settle the grant on its actual costs; advances paid above the settled amount propose a recovery.
	 *
	 * @param string            $caseId     The case UUID.
	 * @param float             $actualCost The total actual costs accounted for.
	 * @param DateTimeImmutable $today      The day the paid advances count up to.
	 *
	 * @return array{determination: array<string, mixed>, terugvordering: array<string, mixed>|null}
	 *
	 * @throws InvalidArgumentException When the actual costs are negative.
	 * @throws DomainException          When the case has no running grant or no decision with an amount.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function settle(string $caseId, float $actualCost, DateTimeImmutable $today): array {
		if ($actualCost < 0.0) {
			throw new InvalidArgumentException('The actual costs cannot be negative.');
		}

		$chain     = $this->overview->chainOf(caseId: $caseId);
		$execution = $this->runningExecution(chain: $chain);
		$granted   = $this->overview->grantedOf(chain: $chain);
		if ($granted === null) {
			throw new DomainException('This grant has no decision with a granted amount to settle against.');
		}

		$draftId = (string)($chain['settlement']['id'] ?? '');
		if ($draftId === '') {
			$draftId = (string)($this->settlements->openDraft(uitvoeringId: $execution, actualCost: $actualCost)['id'] ?? '');
		}

		$result = $this->settlements->finalize(
			determinationId: $draftId,
			grantedAmount: $granted,
			actualCost: $actualCost,
			totalAdvances: $this->overview->advancesPaid(caseId: $caseId, today: $today),
		);

		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKinds::TERM_EVENT,
			message: $this->settledSentence(result: $result),
			fields: ['event' => 'grant-settled', 'term' => 'settlement', 'occurredAt' => $today->format('Y-m-d')],
		);

		return $result;
	}//end settle()

	/**
	 * The execution id of a grant that is not settled yet.
	 *
	 * @param array<string, mixed> $chain The case's grant chain.
	 *
	 * @return string
	 *
	 * @throws DomainException When there is no execution, or it is settled.
	 */
	private function runningExecution(array $chain): string {
		$execution = (string)($chain['execution']['id'] ?? '');
		if ($execution === '') {
			throw new DomainException('This case has no grant in execution.');
		}

		if (($chain['settlement']['status'] ?? '') === 'determined') {
			throw new DomainException('This grant is already settled.');
		}

		return $execution;
	}//end runningExecution()

	/**
	 * A Y-m-d day from the input.
	 *
	 * @param string $value The input.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not a date.
	 */
	private function dayOf(string $value): string {
		$day = DateTimeImmutable::createFromFormat('!Y-m-d', substr(trim($value), 0, 10));
		if ($day === false) {
			throw new InvalidArgumentException('Give the last day the report covers.');
		}

		return $day->format('Y-m-d');
	}//end dayOf()

	/**
	 * What the case history says about a settlement.
	 *
	 * @param array<string, mixed> $result The settlement result.
	 *
	 * @return string
	 */
	private function settledSentence(array $result): string {
		$sentence = 'Grant settled at '.number_format((float)($result['determination']['determinedAmount'] ?? 0), 2, '.', '');
		if (is_array($result['terugvordering'] ?? null) === true) {
			$sentence .= '; a recovery of '.number_format((float)($result['terugvordering']['amount'] ?? 0), 2, '.', '').' is proposed';
		}

		return $sentence;
	}//end settledSentence()
}//end class
