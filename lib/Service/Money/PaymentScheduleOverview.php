<?php

/**
 * Dossiq payment schedule overview.
 *
 * The instalments of the payment schedules on a case's decisions, each with
 * the state a handler reads off it, and the totals the case page shows beside
 * them. Reads only; raising an instalment is {@see PaymentScheduleRaiser}'s.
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
use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\Contracts\PaymentScheduleOverviewInterface;
use OCA\Dossiq\Kernel\Contracts\SettlementOverviewInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReadsRegisterRows;

/**
 * The instalments and totals of the payment schedules on one case.
 *
 * An instalment is `paid` once the finance app holds its payable, `ready`
 * while it waits only for the next run of the raising job (its condition is
 * met, or it has none and its day has come), `waiting` when its day has come
 * but its condition is not met, and `planned` otherwise.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */
class PaymentScheduleOverview implements PaymentScheduleOverviewInterface {
	use ReadsRegisterRows;

	/**
	 * Decisions read for one case.
	 */
	private const LIMIT = 50;

	/**
	 * Constructor.
	 *
	 * @param SettingsService                  $settings      Reaches OpenRegister's ObjectService.
	 * @param OpenRegisterRowNormaliser        $rowNormaliser Reads a findAll() row as an array.
	 * @param SettlementOverviewInterface|null $grantChain    The case's grant executions, for the totals of a case without a schedule; built over the same register when not given.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
		private readonly ?SettlementOverviewInterface $grantChain = null,
	) {
	}//end __construct()

	/**
	 * The instalments of every decision on the case, in date order, and their totals.
	 *
	 * `empty` is true while the case has no instalment and no grant amount, so
	 * a card can say so rather than show zeros. A case whose decisions carry no
	 * schedule still has totals when its grant is known: the granted amount of
	 * its executions and the advances they record as paid (board DqGrant,
	 * Bedragen), with nothing ready and the rest still to pay.
	 *
	 * @param string            $caseId The case UUID.
	 * @param DateTimeImmutable $today  The day the states count from.
	 *
	 * @return array{empty: bool, instalments: list<array<string, mixed>>, totals: array<string, float>}
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	public function forCase(string $caseId, DateTimeImmutable $today): array {
		$instalments = [];
		foreach ($this->decisionsOf(caseId: $caseId) as $decision) {
			foreach ((array)($decision['paymentSchedule']['instalments'] ?? []) as $instalment) {
				$instalments[] = $this->rowOf(held: ['decision' => $decision, 'instalment' => (array)$instalment], today: $today);
			}
		}

		usort($instalments, fn (array $left, array $right): int => $this->compareByDueDate(left: $left, right: $right));

		if ($instalments === []) {
			$totals = $this->grantTotalsOf(caseId: $caseId);
			return [
				'empty' => $totals['total'] === 0.0 && $totals['paid'] === 0.0,
				'instalments' => [],
				'totals' => $totals,
			];
		}

		return [
			'empty' => false,
			'instalments' => $instalments,
			'totals' => $this->totalsOf(instalments: $instalments),
		];
	}//end forCase()

	/**
	 * The totals of a case without a schedule, from its grant executions: the
	 * granted amount, the advances paid, nothing ready, and the rest to pay.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/tasks.md#3.3
	 */
	private function grantTotalsOf(string $caseId): array {
		$chain   = ($this->grantChain ?? new SettlementOverview(settings: $this->settings, rowNormaliser: $this->rowNormaliser));
		$granted = 0.0;
		$paid    = 0.0;
		foreach ($chain->chainForCase(caseId: $caseId)['executions'] as $execution) {
			$granted += (float)($execution['grantedAmount'] ?? 0.0);
			$paid    += (float)($execution['advancesPaid'] ?? 0.0);
		}

		return [
			'total' => round($granted, 2),
			'paid' => round($paid, 2),
			'ready' => 0.0,
			'toPay' => round(max($granted - $paid, 0.0), 2),
		];
	}//end grantTotalsOf()

	/**
	 * One instalment as the case page reads it.
	 *
	 * @param array{decision: array<string, mixed>, instalment: array<string, mixed>} $held  The instalment, and the decision that holds it.
	 * @param DateTimeImmutable                                                       $today The day the state counts from.
	 *
	 * @return array<string, mixed>
	 */
	private function rowOf(array $held, DateTimeImmutable $today): array {
		['decision' => $decision, 'instalment' => $instalment] = $held;
		return [
			'decisionId' => (string)($decision['id'] ?? $decision['uuid'] ?? ''),
			'label' => (string)($instalment['label'] ?? ''),
			'dueOn' => substr((string)($instalment['dueOn'] ?? ''), 0, 10),
			'amount' => round((int)($instalment['amountCents'] ?? 0) / 100, 2),
			'condition' => (string)($instalment['condition'] ?? ''),
			'state' => $this->stateOf(instalment: $instalment, today: $today),
			'raisedAt' => (string)($instalment['raisedAt'] ?? ''),
		];
	}//end rowOf()

	/**
	 * The state of one instalment: paid, ready, waiting or planned.
	 *
	 * @param array<string, mixed> $instalment The instalment.
	 * @param DateTimeImmutable    $today      The day the state counts from.
	 *
	 * @return string
	 */
	private function stateOf(array $instalment, DateTimeImmutable $today): string {
		if ((string)($instalment['payableId'] ?? '') !== '') {
			return 'paid';
		}

		$dueOn      = substr((string)($instalment['dueOn'] ?? ''), 0, 10);
		$hasCome    = $dueOn !== '' && $dueOn <= $today->format('Y-m-d');
		$conditions = (string)($instalment['condition'] ?? '') !== '';
		$met        = ($instalment['conditionMet'] ?? false) === true;

		if ($conditions === true && $met === true) {
			return 'ready';
		}

		if ($hasCome === false) {
			return 'planned';
		}

		if ($conditions === true) {
			return 'waiting';
		}

		return 'ready';
	}//end stateOf()

	/**
	 * The schedule's total and how much of it is paid, ready and still to pay.
	 *
	 * @param list<array<string, mixed>> $instalments The instalments.
	 *
	 * @return array<string, float>
	 */
	private function totalsOf(array $instalments): array {
		$totals = ['total' => 0.0, 'paid' => 0.0, 'ready' => 0.0, 'toPay' => 0.0];
		foreach ($instalments as $instalment) {
			$totals['total'] += $instalment['amount'];
			if ($instalment['state'] === 'paid' || $instalment['state'] === 'ready') {
				$totals[$instalment['state']] += $instalment['amount'];
				continue;
			}

			$totals['toPay'] += $instalment['amount'];
		}

		return array_map(static fn (float $amount): float => round($amount, 2), $totals);
	}//end totalsOf()

	/**
	 * Order two instalments by due date; one without a date comes last.
	 *
	 * @param array<string, mixed> $left  An instalment.
	 * @param array<string, mixed> $right Another.
	 *
	 * @return int
	 */
	private function compareByDueDate(array $left, array $right): int {
		return strcmp($this->sortDay(instalment: $left), $this->sortDay(instalment: $right));
	}//end compareByDueDate()

	/**
	 * The day an instalment sorts on; one without a date sorts after every date.
	 *
	 * @param array<string, mixed> $instalment An instalment.
	 *
	 * @return string
	 */
	private function sortDay(array $instalment): string {
		$day = (string)$instalment['dueOn'];
		if ($day === '') {
			return '9999-99-99';
		}

		return $day;
	}//end sortDay()

	/**
	 * The decisions on the case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function decisionsOf(string $caseId): array {
		$rows = $this->registerRows(
			id: $caseId,
			filters: ['schema' => PaymentScheduleRaiser::DECISION_SCHEMA, 'caseId' => $caseId]
		);

		$decisions = [];
		foreach ($rows as $row) {
			$decisions[] = $this->rowNormaliser->normalise(row: $row)['data'];
		}

		return $decisions;
	}//end decisionsOf()
}//end class
