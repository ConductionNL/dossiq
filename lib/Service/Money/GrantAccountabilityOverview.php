<?php

/**
 * Dossiq grant accountability overview.
 *
 * What a grant case owes and where it stands after the decision: the
 * obligations of the decision with the evidence handed in for each, the
 * interim reports with their assessment, the settlement and any recovery.
 * They hang off the grant's execution, two references away from the case,
 * so the case page reads them through this one answer. Reads only; the acts
 * are {@see GrantAccountabilityActions}'.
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
use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Service\SettingsService;

/**
 * The obligations, interim reports, settlement and recovery of one grant case.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */
class GrantAccountabilityOverview {
	/**
	 * Rows read per schema for one case.
	 */
	private const LIMIT = 50;

	/**
	 * Interim report states that wait for an assessment.
	 */
	public const AWAITING_ASSESSMENT = ['submitted', 'in_assessment'];

	/**
	 * How a stored interim report status reads on the case page.
	 */
	private const REPORT_STATES = [
		'expected' => 'expected',
		'submitted' => 'received',
		'in_assessment' => 'received',
		'approved' => 'approved',
		'gedeeltelijk_approved' => 'corrections',
		'rejected' => 'rejected',
	];

	/**
	 * Obligation statuses that count as met.
	 */
	private const MET = ['voldaan', 'met', 'done', 'fulfilled', 'completed'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService           $settings      Reaches OpenRegister's ObjectService.
	 * @param PaymentScheduleOverview   $schedule      What the case's advances paid out.
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a findAll() row as an array.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly PaymentScheduleOverview $schedule,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
	) {
	}//end __construct()

	/**
	 * The case's obligations, accountability steps, amounts and what can be done next.
	 *
	 * `empty` is true while the case has no granted decision or execution, so
	 * the cards say so rather than show an empty chain.
	 *
	 * @param string            $caseId The case UUID.
	 * @param DateTimeImmutable $today  The day the paid advances count up to.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function forCase(string $caseId, DateTimeImmutable $today): array {
		$chain    = $this->chainOf(caseId: $caseId);
		$decided  = $chain['settlement'] !== null && ($chain['settlement']['status'] ?? '') === 'determined';
		$running  = $chain['execution'] !== null && $decided === false;
		$awaiting = $this->awaitingReport(reports: $chain['reports']);

		return [
			'empty' => $chain['execution'] === null && $chain['decision'] === null,
			'granted' => $this->grantedOf(chain: $chain),
			'advancesPaid' => $this->advancesPaid(caseId: $caseId, today: $today),
			'obligations' => $this->obligationsOf(chain: $chain),
			'steps' => $this->stepsOf(chain: $chain),
			'awaitingReport' => $awaiting,
			'canRecordInterimReport' => $running,
			'canAssessInterimReport' => $running === true && $awaiting !== null,
			'canSettle' => $running === true && $chain['decision'] !== null,
		];
	}//end forCase()

	/**
	 * The grant chain of a case: application, decision, execution and what hangs off the execution.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{application: ?array, decision: ?array, execution: ?array, reports: list<array<string, mixed>>, settlement: ?array, recovery: ?array}
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function chainOf(string $caseId): array {
		$chain = ['application' => null, 'decision' => null, 'execution' => null, 'reports' => [], 'settlement' => null, 'recovery' => null];
		if ($caseId === '') {
			return $chain;
		}

		$chain['application'] = ($this->rows(schema: 'subsidieAanvraag', filters: ['case' => $caseId])[0] ?? null);
		$applicationId        = $this->idOf(row: $chain['application']);
		if ($applicationId === '') {
			return $chain;
		}

		$chain['decision']  = $this->grantedDecision(decisions: $this->rows(schema: 'subsidieBeschikking', filters: ['subsidieaanvraag' => $applicationId]));
		$chain['execution'] = ($this->rows(schema: 'subsidieUitvoering', filters: ['subsidieaanvraag' => $applicationId])[0] ?? null);
		$executionId        = $this->idOf(row: $chain['execution']);
		if ($executionId === '') {
			return $chain;
		}

		$reports = $this->rows(schema: 'interimReport', filters: ['subsidieuitvoering' => $executionId]);
		usort($reports, static fn (array $left, array $right): int => strcmp((string)($left['rapportagePeriodEnd'] ?? ''), (string)($right['rapportagePeriodEnd'] ?? '')));

		$chain['reports']    = $reports;
		$chain['settlement'] = $this->latest(rows: $this->rows(schema: 'subsidieVaststelling', filters: ['subsidieuitvoering' => $executionId]));
		$chain['recovery']   = $this->latest(rows: $this->rows(schema: 'terugvordering', filters: ['subsidieuitvoering' => $executionId]));

		return $chain;
	}//end chainOf()

	/**
	 * The last report that waits for an assessment, as the assess act reads it.
	 *
	 * @param list<array<string, mixed>> $reports The execution's reports, oldest period first.
	 *
	 * @return array{id: string, periodEnd: string, amendments: int}|null
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function awaitingReport(array $reports): ?array {
		foreach (array_reverse($reports) as $report) {
			if (in_array((string)($report['status'] ?? ''), self::AWAITING_ASSESSMENT, true) === true) {
				return [
					'id' => $this->idOf(row: $report),
					'periodEnd' => substr((string)($report['rapportagePeriodEnd'] ?? ''), 0, 10),
					'amendments' => (int)($report['amendmentNumerator'] ?? 0),
				];
			}
		}

		return null;
	}//end awaitingReport()

	/**
	 * The granted amount of the chain's decision, or null without one.
	 *
	 * @param array<string, mixed> $chain The chain.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function grantedOf(array $chain): ?float {
		if ($chain['decision'] === null || isset($chain['decision']['grantedAmount']) === false) {
			return null;
		}

		return round((float)$chain['decision']['grantedAmount'], 2);
	}//end grantedOf()

	/**
	 * The advances paid out on the case, from its payment schedule.
	 *
	 * @param string            $caseId The case UUID.
	 * @param DateTimeImmutable $today  The day the schedule's states count from.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function advancesPaid(string $caseId, DateTimeImmutable $today): float {
		return (float)$this->schedule->forCase(caseId: $caseId, today: $today)['totals']['paid'];
	}//end advancesPaid()

	/**
	 * The decision's obligations, each with the evidence handed in for it.
	 *
	 * @param array<string, mixed> $chain The chain.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function obligationsOf(array $chain): array {
		$decisionId = $this->idOf(row: $chain['decision']);
		if ($decisionId === '') {
			return [];
		}

		$evidence = $this->evidenceByObligation(refs: array_filter([$decisionId, $this->idOf(row: $chain['execution'])]));
		$rows     = [];
		foreach ($this->listOf(value: $chain['decision']['verplichtingen'] ?? []) as $obligation) {
			$id     = (string)($obligation['id'] ?? '');
			$titles = ($evidence[$id] ?? []);
			$rows[] = [
				'id' => $id,
				'label' => (string)($obligation['beschrijving'] ?? $obligation['label'] ?? ''),
				'deadline' => substr((string)($obligation['deadline'] ?? ''), 0, 10),
				'evidence' => implode(', ', $titles),
				'evidenceCount' => count($titles),
				'state' => $this->obligationState(obligation: $obligation, evidenceCount: count($titles)),
			];
		}

		return $rows;
	}//end obligationsOf()

	/**
	 * Met when the obligation says so, running once evidence is in, open otherwise.
	 *
	 * @param array<string, mixed> $obligation    The obligation.
	 * @param int                  $evidenceCount How much evidence is handed in for it.
	 *
	 * @return string
	 */
	private function obligationState(array $obligation, int $evidenceCount): string {
		if (in_array(strtolower((string)($obligation['status'] ?? '')), self::MET, true) === true) {
			return 'met';
		}

		if ($evidenceCount > 0) {
			return 'running';
		}

		return 'open';
	}//end obligationState()

	/**
	 * The titles of the obligation evidence linked to the given objects, by obligation id.
	 *
	 * @param array<int, string> $refs The decision and execution ids.
	 *
	 * @return array<string, list<string>>
	 */
	private function evidenceByObligation(array $refs): array {
		$byObligation = [];
		foreach ($refs as $ref) {
			foreach ($this->rows(schema: 'bewijsstuk', filters: ['gekoppeldObjectRef' => $ref]) as $evidence) {
				$obligationId = (string)($evidence['linkedCommitmentId'] ?? '');
				if ($obligationId !== '') {
					$byObligation[$obligationId][] = (string)($evidence['title'] ?? '');
				}
			}
		}

		return $byObligation;
	}//end evidenceByObligation()

	/**
	 * The accountability steps: one row per interim report, then the settlement and the recovery.
	 *
	 * @param array<string, mixed> $chain The chain.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function stepsOf(array $chain): array {
		if ($chain['execution'] === null) {
			return [];
		}

		$steps = [];
		foreach ($chain['reports'] as $report) {
			$status  = (string)($report['status'] ?? 'expected');
			$steps[] = [
				'step' => 'interimReport',
				'id' => $this->idOf(row: $report),
				'state' => (self::REPORT_STATES[$status] ?? 'expected'),
				'date' => substr((string)($report['beoordelingsdatum'] ?? $report['rapportagePeriodEnd'] ?? ''), 0, 10),
				'amount' => $this->amountOrNull(value: $report['approvedAmount'] ?? null),
			];
		}

		if ($steps === []) {
			$steps[] = ['step' => 'interimReport', 'id' => '', 'state' => 'none', 'date' => '', 'amount' => null];
		}

		$settlement = $chain['settlement'];
		$steps[]    = [
			'step' => 'settlement',
			'id' => $this->idOf(row: $settlement),
			'state' => (string)($settlement['status'] ?? 'notYet'),
			'date' => substr((string)($settlement['determinationDate'] ?? ''), 0, 10),
			'amount' => $this->amountOrNull(value: $settlement['determinedAmount'] ?? null),
		];

		$recovery = $chain['recovery'];
		$steps[]  = [
			'step' => 'recovery',
			'id' => $this->idOf(row: $recovery),
			'state' => (string)($recovery['status'] ?? 'none'),
			'date' => substr((string)($recovery['paymentTermEnd'] ?? ''), 0, 10),
			'amount' => $this->amountOrNull(value: $recovery['amount'] ?? null),
		];

		return $steps;
	}//end stepsOf()

	/**
	 * The granted decision among an application's decisions, else the first.
	 *
	 * @param list<array<string, mixed>> $decisions The decisions.
	 *
	 * @return array<string, mixed>|null
	 */
	private function grantedDecision(array $decisions): ?array {
		foreach ($decisions as $decision) {
			if (($decision['status'] ?? '') === 'granted') {
				return $decision;
			}
		}

		return ($decisions[0] ?? null);
	}//end grantedDecision()

	/**
	 * The last of a list of rows, or null when empty.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, mixed>|null
	 */
	private function latest(array $rows): ?array {
		if ($rows === []) {
			return null;
		}

		return $rows[count($rows) - 1];
	}//end latest()

	/**
	 * A stored JSON array (a string in the schema) or a list, as a list of arrays.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function listOf(mixed $value): array {
		if (is_string($value) === true) {
			$value = json_decode($value, true);
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_array'));
	}//end listOf()

	/**
	 * A money value rounded to cents, or null when not set.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return float|null
	 */
	private function amountOrNull(mixed $value): ?float {
		if ($value === null || $value === '') {
			return null;
		}

		return round((float)$value, 2);
	}//end amountOrNull()

	/**
	 * The id of a row, or '' for none.
	 *
	 * @param array<string, mixed>|null $row The row.
	 *
	 * @return string
	 */
	private function idOf(?array $row): string {
		if ($row === null) {
			return '';
		}

		return (string)($row['id'] ?? $row['uuid'] ?? '');
	}//end idOf()

	/**
	 * The rows of one schema matching the filters.
	 *
	 * @param string                $schema  The schema slug.
	 * @param array<string, string> $filters Field filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$found = $objectService->findAll(
			[
				'filters' => array_merge(['register' => Application::REGISTER_SLUG, 'schema' => $schema], $filters),
				'limit' => self::LIMIT,
			]
		);

		$rows = [];
		foreach ((array)$found as $row) {
			$normalised = $this->rowNormaliser->normalise(row: $row);
			$rows[]     = array_merge(['id' => $normalised['uuid']], $normalised['data']);
		}

		return $rows;
	}//end rows()
}//end class
