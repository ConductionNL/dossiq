<?php

/**
 * Dossiq settlement overview.
 *
 * The settlements (vaststellingen) of a case. A settlement does not point at
 * the case: it hangs off the execution, which hangs off the application, and
 * only the application names the case. This reads that chain for one case,
 * so the case page can show the settlement on its Overview tab. Reads only.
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
 * @spec openspec/specs/case-page/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\Contracts\SettlementOverviewInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReadsRegisterRows;
use Override;

/**
 * The settlements of one case, reached through its applications and their executions.
 *
 * @spec openspec/specs/case-page/spec.md
 *
 * @phpstan-type Found array{supported: list<string>, reports: list<array<string,mixed>>, recoveries: list<array<string,mixed>>, granted: float|null}
 * @psalm-type Found = array{supported: list<string>, reports: list<array<string,mixed>>, recoveries: list<array<string,mixed>>, granted: float|null}
 */
class SettlementOverview implements SettlementOverviewInterface {

	use ReadsRegisterRows;

	/**
	 * The schema of an application; it names the case.
	 */
	public const APPLICATION_SCHEMA = 'subsidieAanvraag';

	/**
	 * The schema of an execution; it names the application.
	 */
	public const EXECUTION_SCHEMA = 'subsidieUitvoering';

	/**
	 * The schema of a settlement; it names the execution.
	 */
	public const SETTLEMENT_SCHEMA = 'subsidieVaststelling';

	/**
	 * The field each schema names its parent by.
	 */
	private const REFERENCE_FIELD = [
		self::APPLICATION_SCHEMA => 'case',
		self::EXECUTION_SCHEMA => 'subsidieaanvraag',
		self::SETTLEMENT_SCHEMA => 'subsidieuitvoering',
		self::DECISION_SCHEMA => 'subsidieaanvraag',
		self::INTERIM_REPORT_SCHEMA => 'subsidieuitvoering',
		self::RECOVERY_SCHEMA => 'subsidieuitvoering',
		self::EVIDENCE_SCHEMA => 'gekoppeldObjectRef',
	];

	/**
	 * The schema of a grant decision; it names the application.
	 */
	public const DECISION_SCHEMA = 'subsidieBeschikking';

	/**
	 * The schema of an interim report; it names the execution.
	 */
	public const INTERIM_REPORT_SCHEMA = 'interimReport';

	/**
	 * The schema of a recovery (terugvordering); it names the execution.
	 */
	public const RECOVERY_SCHEMA = 'terugvordering';

	/**
	 * The schema of an evidence document; it names the application, interim
	 * report or settlement it supports.
	 */
	public const EVIDENCE_SCHEMA = 'bewijsstuk';

	/**
	 * The states of an interim report that mean it has been assessed.
	 */
	private const ASSESSED_REPORT_STATES = ['approved', 'rejected', 'gedeeltelijk_approved'];

	/**
	 * Rows read per step.
	 */
	private const LIMIT = 50;

	/**
	 * Constructor.
	 *
	 * @param SettingsService           $settings       Reaches OpenRegister's ObjectService.
	 * @param OpenRegisterRowNormaliser $rowNormaliser  Reads a findAll() row as an array.
	 * @param GrantedAmounts            $grantedAmounts Reads what the decisions grant the executions.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
		private readonly GrantedAmounts $grantedAmounts = new GrantedAmounts(),
	) {
	}//end __construct()

	/**
	 * The settlements of the case, the most recent settlement date first, one
	 * without a date (a draft) before them all.
	 *
	 * `empty` is true while the case has no settlement, so a card can say so.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{empty: bool, settlements: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/case-page/spec.md
	 */
	#[Override]
	public function forCase(string $caseId): array {
		$settlements = [];
		foreach ($this->idsOf(rows: $this->rows(schema: self::APPLICATION_SCHEMA, value: $caseId)) as $applicationId) {
			foreach ($this->idsOf(rows: $this->rows(schema: self::EXECUTION_SCHEMA, value: $applicationId)) as $executionId) {
				foreach ($this->rows(schema: self::SETTLEMENT_SCHEMA, value: $executionId) as $settlement) {
					$settlements[] = $this->rowOf(settlement: $settlement, settles: ['applicationId' => $applicationId, 'executionId' => $executionId]);
				}
			}
		}

		usort($settlements, fn (array $left, array $right): int => $this->compareByDate(left: $left, right: $right));

		return [
			'empty' => $settlements === [],
			'settlements' => $settlements,
		];
	}//end forCase()

	/**
	 * The executions of the case's grants, each with what the grant actions
	 * of its case page need: the granted amount, the advances paid, its
	 * interim reports and its settlements.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{empty: bool, executions: list<array<string, mixed>>, granting?: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	#[Override]
	public function chainForCase(string $caseId): array {
		$executions   = [];
		$applications = $this->rows(schema: self::APPLICATION_SCHEMA, value: $caseId);
		$decisions    = [];
		foreach ($applications as $application) {
			$applicationDecisions = $this->rows(schema: self::DECISION_SCHEMA, value: $this->idOf(row: $application));
			$decisions            = array_merge($decisions, $applicationDecisions);
			$granted = $this->grantedAmounts(decisions: $applicationDecisions);
			foreach ($this->rows(schema: self::EXECUTION_SCHEMA, value: $this->idOf(row: $application)) as $execution) {
				$executions[] = $this->executionOf(execution: $execution, application: $application, granted: $granted);
			}
		}

		$chain = [
			'empty' => $executions === [],
			'executions' => $executions,
		];
		if ($applications !== []) {
			$summary           = new GrantingSummary(rowNormaliser: $this->rowNormaliser);
			$scheme            = $summary->schemeTitle(
				objectService: $this->settings->getObjectService(),
				caseTypeId: (string)($applications[0]['subsidyScheme'] ?? '')
			);
			$chain['granting'] = $summary->summaryOf(applications: $applications, decisions: $decisions, scheme: $scheme);
		}

		return $chain;
	}//end chainForCase()

	/**
	 * What the grant's beneficiary has accounted for and what is reclaimed:
	 * every interim report of the case's executions, the latest period first,
	 * every recovery the settlements proposed, and the evidence documents
	 * linked to the case's applications, interim reports and settlements.
	 *
	 * These hang off the execution, two references away from the case, so
	 * this walks application and execution as forCase() does. `empty` is
	 * true while the case has none of them.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{empty: bool, interimReports: list<array<string,mixed>>, recoveries: list<array<string,mixed>>, evidence: list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	#[Override]
	public function accountabilityForCase(string $caseId): array {
		$found = ['supported' => [], 'reports' => [], 'recoveries' => [], 'granted' => null];
		foreach ($this->idsOf(rows: $this->rows(schema: self::APPLICATION_SCHEMA, value: $caseId)) as $applicationId) {
			$found = $this->withApplication(found: $found, applicationId: $applicationId);
		}

		return $this->accountabilityOf(found: $found);
	}//end accountabilityForCase()

	/**
	 * What one application adds: itself as evidence holder, its granted amount, and what its executions add.
	 *
	 * @param Found  $found         What was found so far.
	 * @param string $applicationId The application.
	 *
	 * @return Found
	 */
	private function withApplication(array $found, string $applicationId): array {
		$found['supported'][] = $applicationId;
		$executions           = $this->rows(schema: self::EXECUTION_SCHEMA, value: $applicationId);
		$found['granted']     = $this->grantedAmounts->add(
			sum: $found['granted'],
			executions: $executions,
			granted: $this->grantedAmounts(decisions: $this->decisionsFor(executions: $executions, applicationId: $applicationId))
		);
		foreach ($this->idsOf(rows: $executions) as $executionId) {
			$found = $this->withExecution(found: $found, executionId: $executionId);
		}

		return $found;
	}//end withApplication()

	/**
	 * What one execution adds: its interim reports, its settlements as evidence holders, and its recoveries.
	 *
	 * @param Found  $found       What was found so far.
	 * @param string $executionId The execution.
	 *
	 * @return Found
	 */
	private function withExecution(array $found, string $executionId): array {
		$reports            = $this->rows(schema: self::INTERIM_REPORT_SCHEMA, value: $executionId);
		$found['supported'] = array_merge(
			$found['supported'],
			$this->idsOf(rows: $reports),
			$this->idsOf(rows: $this->rows(schema: self::SETTLEMENT_SCHEMA, value: $executionId))
		);
		$found['reports']    = array_merge($found['reports'], array_map(fn (array $report): array => $this->accountedReportOf(report: $report), $reports));
		$found['recoveries'] = array_merge(
			$found['recoveries'],
			array_map(fn (array $recovery): array => $this->recoveryOf(recovery: $recovery), $this->rows(schema: self::RECOVERY_SCHEMA, value: $executionId))
		);

		return $found;
	}//end withExecution()

	/**
	 * The accountability answer: the reports latest period first, the recoveries, the evidence and the amount granted.
	 *
	 * @param Found $found What was found.
	 *
	 * @return array{empty: bool, interimReports: list<array<string,mixed>>, recoveries: list<array<string,mixed>>, evidence: list<array<string,mixed>>}
	 */
	private function accountabilityOf(array $found): array {
		$reports = $found['reports'];
		usort($reports, fn (array $left, array $right): int => strcmp((string)$right['periodEnd'], (string)$left['periodEnd']));
		$evidence = $this->evidenceFor(objectIds: $found['supported']);

		$accountability = [
			'empty' => $reports === [] && $found['recoveries'] === [] && $evidence === [],
			'interimReports' => $reports,
			'recoveries' => $found['recoveries'],
			'evidence' => $evidence,
		];

		// The amount granted, so "no recovery yet" can say below which costs none follows (board DqGrant).
		if ($found['granted'] !== null) {
			$accountability['granted'] = $found['granted'];
		}

		return $accountability;
	}//end accountabilityOf()

	/**
	 * The evidence documents linked to any of the objects, once each.
	 *
	 * @param list<string> $objectIds The applications, interim reports and settlements of the case.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	private function evidenceFor(array $objectIds): array {
		$evidence = [];
		foreach (array_unique($objectIds) as $objectId) {
			foreach ($this->rows(schema: self::EVIDENCE_SCHEMA, value: $objectId) as $document) {
				$evidence[$this->idOf(row: $document)] = $this->evidenceOf(document: $document);
			}
		}

		return array_values($evidence);
	}//end evidenceFor()

	/**
	 * One evidence document as the evidence card shows it.
	 *
	 * @param array<string, mixed> $document The evidence row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	private function evidenceOf(array $document): array {
		return [
			'id' => $this->idOf(row: $document),
			'title' => (string)($document['title'] ?? ''),
			'sha256' => (string)($document['fileHashSha256'] ?? ''),
			'kind' => (string)($document['evidenceType'] ?? ''),
			'linkedIn' => (string)($document['linkedIn'] ?? ''),
			'keepUntil' => substr((string)($document['retentionPeriodEnd'] ?? ''), 0, 10),
			'keepYears' => filter_var($document['retentionPeriodYears'] ?? null, FILTER_VALIDATE_INT, ['options' => ['default' => null]]),
			'archiveStatus' => (string)($document['archiveStatus'] ?? 'active'),
		];
	}//end evidenceOf()

	/**
	 * One interim report as the accountability card shows it: what the
	 * assess action reads, plus the day it came in (receivedAt, stamped when it
	 * was first found submitted), the day it was assessed and the amount approved.
	 *
	 * @param array<string, mixed> $report The interim report row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	private function accountedReportOf(array $report): array {
		return array_merge(
			$this->reportOf(report: $report),
			[
				'receivedOn' => substr((string)($report['receivedAt'] ?? ''), 0, 10),
				'assessedOn' => substr((string)($report['beoordelingsdatum'] ?? ''), 0, 10),
				'approvedAmount' => $this->amountOf(value: $report['approvedAmount'] ?? null),
			]
		);
	}//end accountedReportOf()

	/**
	 * One recovery as the accountability card shows it.
	 *
	 * @param array<string, mixed> $recovery The recovery row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.1
	 */
	private function recoveryOf(array $recovery): array {
		return [
			'id' => $this->idOf(row: $recovery),
			'number' => (string)($recovery['terugvorderingsnummer'] ?? ''),
			'amount' => $this->amountOf(value: $recovery['amount'] ?? null),
			'paidAmount' => $this->amountOf(value: $recovery['paidAmount'] ?? null),
			'objectionPeriodEnd' => substr((string)($recovery['objectionPeriodEnd'] ?? ''), 0, 10),
			'paymentTermEnd' => substr((string)($recovery['paymentTermEnd'] ?? ''), 0, 10),
			'approved' => ($recovery['managerGoedgekeurd'] ?? false) === true,
			'status' => (string)($recovery['status'] ?? 'draft'),
		];
	}//end recoveryOf()

	/**
	 * One execution as the grant actions read it.
	 *
	 * @param array<string, mixed> $execution   The execution row.
	 * @param array<string, mixed> $application The application it executes.
	 * @param array<string, float> $granted     Granted amount per decision id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	private function executionOf(array $execution, array $application, array $granted): array {
		$executionId   = $this->idOf(row: $execution);
		$settles       = ['applicationId' => $this->idOf(row: $application), 'executionId' => $executionId];
		$grantedAmount = $this->grantedAmounts->ofExecution(execution: $execution, granted: $granted);

		return [
			'id' => $executionId,
			'applicationId' => $settles['applicationId'],
			'applicationNumber' => (string)($application['aanvraagnummer'] ?? ''),
			'status' => (string)($execution['status'] ?? ''),
			'grantedAmount' => $grantedAmount,
			'advancesPaid' => $this->amountOf(value: $execution['betaaldeVoorschotten'] ?? null),
			'interimReports' => array_map(
				fn (array $report): array => $this->reportOf(report: $report),
				$this->rows(schema: self::INTERIM_REPORT_SCHEMA, value: $executionId)
			),
			'settlements' => array_map(
				fn (array $settlement): array => $this->rowOf(settlement: $settlement, settles: $settles),
				$this->rows(schema: self::SETTLEMENT_SCHEMA, value: $executionId)
			),
		];
	}//end executionOf()

	/**
	 * The application's decisions, read only when it has executions to grant.
	 *
	 * @param list<array<string, mixed>> $executions    The application's executions.
	 * @param string $applicationId The application.
	 *
	 * @return list<array<string, mixed>> The decisions, or [] without executions.
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3-checks
	 */
	private function decisionsFor(array $executions, string $applicationId): array {
		if ($executions === []) {
			return [];
		}

		return $this->rows(schema: self::DECISION_SCHEMA, value: $applicationId);
	}//end decisionsFor()

	/**
	 * The amount each decision of the application granted, by decision id.
	 *
	 * @param list<array<string, mixed>> $decisions The application's decisions.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	private function grantedAmounts(array $decisions): array {
		$granted = [];
		foreach ($decisions as $decision) {
			$amount = $this->amountOf(value: $decision['grantedAmount'] ?? null);
			if ($amount !== null) {
				$granted[$this->idOf(row: $decision)] = $amount;
			}
		}

		return $granted;
	}//end grantedAmounts()

	/**
	 * One interim report as the assess action lists it.
	 *
	 * @param array<string, mixed> $report The interim report row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	private function reportOf(array $report): array {
		$status = (string)($report['status'] ?? '');

		return [
			'id' => $this->idOf(row: $report),
			'number' => (string)($report['rapportagenummer'] ?? ''),
			'periodStart' => substr((string)($report['rapportagePeriodStart'] ?? ''), 0, 10),
			'periodEnd' => substr((string)($report['rapportagePeriodEnd'] ?? ''), 0, 10),
			'status' => $status,
			'opinion' => (string)($report['beoordelingsoordeel'] ?? ''),
			'assessed' => in_array($status, self::ASSESSED_REPORT_STATES, true),
		];
	}//end reportOf()

	/**
	 * One settlement as the case page reads it.
	 *
	 * @param array<string, mixed>                              $settlement The settlement.
	 * @param array{applicationId: string, executionId: string} $settles    The application and the execution it settles.
	 *
	 * @return array<string, mixed>
	 */
	private function rowOf(array $settlement, array $settles): array {
		return [
			'id' => $this->idOf(row: $settlement),
			'applicationId' => $settles['applicationId'],
			'executionId' => $settles['executionId'],
			'determinationDate' => substr((string)($settlement['determinationDate'] ?? ''), 0, 10),
			'actualCostTotal' => $this->amountOf(value: $settlement['actualCostTotal'] ?? null),
			'determinedAmount' => $this->amountOf(value: $settlement['determinedAmount'] ?? null),
			'recovery' => ($settlement['recoveryTrigger'] ?? false) === true,
			'status' => $this->statusOf(settlement: $settlement),
		];
	}//end rowOf()

	/**
	 * A settlement's status: `determined` or `draft`.
	 *
	 * @param array<string, mixed> $settlement The settlement.
	 *
	 * @return string
	 */
	private function statusOf(array $settlement): string {
		if (($settlement['status'] ?? '') === 'determined') {
			return 'determined';
		}

		return 'draft';
	}//end statusOf()

	/**
	 * An amount in euros, or null when none is set yet.
	 *
	 * @param mixed $value The stored amount.
	 *
	 * @return float|null
	 */
	private function amountOf(mixed $value): ?float {
		if (is_int($value) === false && is_float($value) === false && (is_string($value) === false || is_numeric($value) === false)) {
			return null;
		}

		return round((float)$value, 2);
	}//end amountOf()

	/**
	 * Order two settlements: undated first, then the latest date first.
	 *
	 * @param array<string, mixed> $left  A settlement.
	 * @param array<string, mixed> $right Another.
	 *
	 * @return int
	 */
	private function compareByDate(array $left, array $right): int {
		$leftDay  = (string)$left['determinationDate'];
		$rightDay = (string)$right['determinationDate'];
		if ($leftDay === '' || $rightDay === '') {
			return (int)($leftDay !== '') - (int)($rightDay !== '');
		}

		return strcmp($rightDay, $leftDay);
	}//end compareByDate()

	/**
	 * The ids of rows, skipping a row without one.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return list<string>
	 */
	private function idsOf(array $rows): array {
		$ids = [];
		foreach ($rows as $row) {
			$id = $this->idOf(row: $row);
			if ($id !== '' && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * A row's id, or its uuid when it has no id.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		$id = ($row['id'] ?? ($row['uuid'] ?? ''));
		if (is_string($id) === false) {
			return '';
		}

		return $id;
	}//end idOf()

	/**
	 * The rows of a schema whose reference field holds the value.
	 *
	 * @param string $schema The schema slug, one of REFERENCE_FIELD's keys.
	 * @param string $value  The id its reference field must hold.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, string $value): array {
		$rows = $this->registerRows(id: $value, filters: ['schema' => $schema, self::REFERENCE_FIELD[$schema] => $value]);

		$found = [];
		foreach ($rows as $row) {
			$normalised = $this->rowNormaliser->normalise(row: $row);
			$data       = $normalised['data'];
			if ($this->idOf(row: $data) === '') {
				$data['id'] = $normalised['uuid'];
			}

			$found[] = $data;
		}

		return $found;
	}//end rows()
}//end class
