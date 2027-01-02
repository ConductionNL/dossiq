<?php

/**
 * Dossiq PhaseTermService.
 *
 * A phase carries its own clock, and it never moves the case's.
 *
 * `statusType` had an order and no clock, so an ontvankelijkheidstoets with two
 * weeks inside an eight week term was invisible until the eight weeks ran out.
 * Entering a phase starts a term instance of kind `phase`; leaving it stops that
 * instance. A phase over its term reads overdue on the case while the case term
 * still reads on time, which is exactly the pair a handler needs to see.
 *
 * 🔴 A PHASE TERM IS NOT A SECOND SOURCE OF TRUTH FOR THE CASE TERM.
 * The case term is bound at creation and stays bound. A phase running over eats
 * into it and says so; it never extends it. Nothing in this file writes to a
 * statutory instance.
 *
 * The chain term is the same mechanism read the other way: when a case type
 * declares one term for the whole chain, {@see ChainTermSplitter} splits it over
 * the phases by the share each declares, and a phase that overran shrinks the
 * ones after it. The chain's end does not move.
 *
 * This is NOT the maximum dwell of `what-a-status-declares` REQ-SDC-03. That one
 * is a ceiling on how long a case may sit in a status, breaching on its own
 * timer; this is the share of the case's own term a phase is given.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\PhaseTermServiceInterface;
use OCA\Dossiq\Service\Term\DayCount;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Starting, stopping and splitting phase terms (REQ-TERM-061, REQ-TERM-065).
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class PhaseTermService implements PhaseTermServiceInterface {
	/**
	 * The status a stopped phase term carries.
	 *
	 * @var string
	 */
	public const STATUS_COMPLETED = 'completed';

	/**
	 * Counts the days between two moments.
	 *
	 * @var DayCount
	 */
	private readonly DayCount $days;

	/**
	 * Constructor.
	 *
	 * @param TermService $termService The one writer of a term instance.
	 * @param CaseTermsService $terms Binding and reading the clocks on a case.
	 * @param TermDeclarationReader $declarations What the case type and its phases declare.
	 * @param ChainTermSplitter $splitter Splitting one chain term over its steps.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly TermService $termService,
		private readonly CaseTermsService $terms,
		private readonly TermDeclarationReader $declarations,
		private readonly ChainTermSplitter $splitter,
		private readonly LoggerInterface $logger,
	) {
		$this->days = new DayCount();
	}//end __construct()

	/**
	 * A case enters a phase: stop the phase clock it left, start this one.
	 *
	 * One call, because the two halves are one move. Two calls let a handler
	 * arrive in a new phase with the previous phase's clock still running, and
	 * the case then reads as overdue in a phase it has left.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $caseTypeId The case type UUID.
	 * @param string $statusTypeId The phase being entered.
	 * @param DateTimeImmutable|null $when When the move happened (default now).
	 *
	 * @return array<string, mixed>|null The started phase term, or null when the
	 *         phase declares no clock and the chain declares no term either.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	#[Override]
	public function enterPhase(string $caseId, string $caseTypeId, string $statusTypeId, ?DateTimeImmutable $when = null): ?array {
		if ($caseId === '' || $statusTypeId === '') {
			return null;
		}

		return $this->clockPhase(
			phase: ['caseId' => $caseId, 'caseTypeId' => $caseTypeId, 'statusTypeId' => $statusTypeId],
			moment: ($when ?? new DateTimeImmutable())
		);
	}//end enterPhase()

	/**
	 * Stop the other running phases and start this phase's clock, when it has days of its own.
	 *
	 * @param array<string, string> $phase  The `caseId`, the `caseTypeId` and the phase's `statusTypeId`.
	 * @param DateTimeImmutable     $moment The moment the case enters it.
	 *
	 * @return array<string, mixed>|null The started clock, or null when the phase has no term.
	 */
	private function clockPhase(array $phase, DateTimeImmutable $moment): ?array {
		$caseId = $phase['caseId'];
		$statusTypeId = $phase['statusTypeId'];
		$this->stopRunningPhases(caseId: $caseId, when: $moment, except: $statusTypeId);

		$days = $this->daysForPhase(caseId: $caseId, caseTypeId: $phase['caseTypeId'], statusTypeId: $statusTypeId);
		if ($days <= 0) {
			return null;
		}

		return $this->startPhaseClock(clock: ['case' => $caseId, 'phase' => $statusTypeId, 'days' => $days], moment: $moment);
	}//end clockPhase()

	/**
	 * Start a phase's clock on a case.
	 *
	 * @param array{case: string, phase: string, days: int} $clock  The case UUID, the phase being entered and its term in days.
	 * @param DateTimeImmutable                            $moment When the move happened.
	 *
	 * @return array<string, mixed>|null The started phase term.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	private function startPhaseClock(array $clock, DateTimeImmutable $moment): ?array {
		$instance = $this->terms->bindLeadTime(
			clock: new LeadTimeClock(
				caseId: $clock['case'],
				kind: TermKind::PHASE,
				days: $clock['days'],
				start: $moment,
				extra: ['statusType' => $clock['phase']],
			)
		);

		$this->logger->info('Dossiq phase term: a phase clock started', $clock);

		return $instance;
	}//end startPhaseClock()

	/**
	 * Stop every running phase clock on a case.
	 *
	 * @param string $caseId The case UUID.
	 * @param DateTimeImmutable|null $when When they stopped (default now).
	 * @param string $except A phase to leave running, when the case is entering it.
	 *
	 * @return int How many clocks were stopped.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function stopRunningPhases(string $caseId, ?DateTimeImmutable $when = null, string $except = ''): int {
		$moment = ($when ?? new DateTimeImmutable());

		return $this->stopRunning(rows: $this->termService->instancesForCase(caseId: $caseId), stop: ['moment' => $moment, 'except' => $except]);
	}//end stopRunningPhases()

	/**
	 * Complete every running phase clock among the term rows, except the named phase's own.
	 *
	 * @param iterable<array<string, mixed>>                   $rows The case's term instances.
	 * @param array{moment: DateTimeImmutable, except: string} $stop The moment they stop, and the status type left running.
	 *
	 * @return int How many were stopped.
	 */
	private function stopRunning(iterable $rows, array $stop): int {
		$stopped = 0;
		foreach ($rows as $row) {
			if ($this->isRunningPhase(row: $row, except: $stop['except']) === false) {
				continue;
			}

			$this->completePhase(row: $row, moment: $stop['moment']);
			$stopped++;
		}

		return $stopped;
	}//end stopRunning()

	/**
	 * Whether a term instance is a running phase clock other than the one to leave running.
	 *
	 * @param array<string, mixed> $row    The term instance.
	 * @param string               $except A phase to leave running.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function isRunningPhase(array $row, string $except): bool {
		if ((new TermKind())->ofInstance($row) !== TermKind::PHASE) {
			return false;
		}

		if ((string)($row['statusType'] ?? '') === $except) {
			return false;
		}

		if (in_array((string)($row['status'] ?? ''), ['lopend', 'verlengd', 'paused'], true) === false) {
			return false;
		}

		return true;
	}//end isRunningPhase()

	/**
	 * Mark one phase clock completed on the given day.
	 *
	 * @param array<string, mixed> $row    The term instance.
	 * @param DateTimeImmutable    $moment When it stopped.
	 *
	 * @return void
	 */
	private function completePhase(array $row, DateTimeImmutable $moment): void {
		$this->termService->updateTermijnInstance(
			termInstanceId: (string)($row['id'] ?? ''),
			patch: [
				'status' => self::STATUS_COMPLETED,
				'voltooiDatum' => $moment->format('Y-m-d'),
			]
		);
	}//end completePhase()

	/**
	 * How many days this phase gets.
	 *
	 * A phase that declares its own term in days gets that. Otherwise, when the
	 * case type declares one term for the whole chain, this phase gets what the
	 * splitter leaves it: its declared share of whatever the phases already
	 * finished have not spent. A phase that overran therefore shrinks the ones
	 * after it, and the chain end stays where it was.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $caseTypeId The case type UUID.
	 * @param string $statusTypeId The phase being entered.
	 *
	 * @return int The phase's days, 0 when nothing declares any.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function daysForPhase(string $caseId, string $caseTypeId, string $statusTypeId): int {
		$own = $this->declarations->forStatusType(statusTypeId: $statusTypeId);
		if ($own['termDays'] > 0) {
			return $own['termDays'];
		}

		return $this->chainDays(phase: ['caseId' => $caseId, 'caseTypeId' => $caseTypeId, 'statusTypeId' => $statusTypeId]);
	}//end daysForPhase()

	/**
	 * The phase's share of its case type's chain term, or 0 when the case type declares none.
	 *
	 * @param array<string, string> $phase The `caseId`, the `caseTypeId` and the phase's `statusTypeId`.
	 *
	 * @return int The days.
	 */
	private function chainDays(array $phase): int {
		$declared = $this->declarations->forCaseType(caseTypeId: $phase['caseTypeId']);
		if ($declared['chainTermDays'] <= 0) {
			return 0;
		}

		$plan = $this->chainPlan(
			caseId: $phase['caseId'],
			caseTypeId: $phase['caseTypeId'],
			chainTermDays: $declared['chainTermDays'],
			statusTypeId: $phase['statusTypeId']
		);

		return (int)($plan['days'] ?? 0);
	}//end chainDays()

	/**
	 * What is left of the chain term, and how it splits over the phases ahead.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $caseTypeId The case type UUID.
	 * @param int $chainTermDays The whole chain term in days.
	 * @param string $statusTypeId The phase being entered.
	 *
	 * @return array{days: int, remainingDays: int, exhausted: bool, steps: array<int, int>}
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function chainPlan(
		string $caseId,
		string $caseTypeId,
		int $chainTermDays,
		string $statusTypeId,
	): array {
		$phases = $this->declarations->phasesOf(caseTypeId: $caseTypeId);
		$shares = array_map(static fn (array $phase): float => (float)$phase['share'], $phases);
		$position = $this->positionOf(phases: $phases, statusTypeId: $statusTypeId);

		$spent = $this->spentPerPhase(caseId: $caseId, finished: array_slice($phases, 0, $position));
		$plan = $this->splitter->recompute(termDays: $chainTermDays, shares: $shares, consumed: $spent);

		return self::phasePlan(plan: $plan);
	}//end chainPlan()

	/**
	 * The splitter's recomputed plan as the phase reads it: its own days first.
	 *
	 * @param array<string, mixed> $plan The recomputed plan.
	 *
	 * @return array{days: int, remainingDays: int, exhausted: bool, steps: mixed}
	 */
	private static function phasePlan(array $plan): array {
		return [
			'days' => (int)($plan['steps'][0] ?? 0),
			'remainingDays' => (int)$plan['remainingDays'],
			'exhausted' => (bool)$plan['exhausted'],
			'steps' => $plan['steps'],
		];
	}//end phasePlan()

	/**
	 * Where a phase sits in the declared order.
	 *
	 * @param array<int, array<string, mixed>> $phases The phases, in order.
	 * @param string $statusTypeId The phase to locate.
	 *
	 * @return int The zero-based position, 0 when the phase is not declared.
	 */
	private function positionOf(array $phases, string $statusTypeId): int {
		foreach ($phases as $index => $phase) {
			if ((string)($phase['id'] ?? '') === $statusTypeId) {
				return $index;
			}
		}//end foreach

		return 0;
	}//end positionOf()

	/**
	 * How many days each finished phase actually used.
	 *
	 * Read off the phase instances the case carries, so an early phase and a
	 * late one are both counted at what they cost rather than at what they were
	 * given. A phase the case never visited counts as zero, which is the
	 * reading that leaves its days to the phases ahead.
	 *
	 * @param string $caseId The case UUID.
	 * @param array<int, array<string, mixed>> $finished The phases behind the case, in order.
	 *
	 * @return array<int, int> Days spent, one per finished phase.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function spentPerPhase(string $caseId, array $finished): array {
		$byPhase = $this->daysByPhaseId(caseId: $caseId);

		$spent = [];
		foreach ($finished as $phase) {
			$phaseId = (string)($phase['id'] ?? '');
			$spent[] = (int)($byPhase[$phaseId] ?? 0);
		}//end foreach

		return $spent;
	}//end spentPerPhase()

	/**
	 * The days each visited phase of a case took, keyed by the phase's status type id.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, int> Days per phase id; a phase without both dates is left out.
	 */
	private function daysByPhaseId(string $caseId): array {
		$byPhase = [];
		foreach ($this->termService->instancesForCase(caseId: $caseId) as $row) {
			$days = $this->phaseDays(row: $row);
			if ($days !== null) {
				$byPhase[$days[0]] = $days[1];
			}
		}

		return $byPhase;
	}//end daysByPhaseId()

	/**
	 * The phase a term instance covers and the days it took, or null when it is no finished phase term.
	 *
	 * @param array<string, mixed> $row One term instance.
	 *
	 * @return array{0: string, 1: int}|null The phase's status type id and its days, or null.
	 */
	private function phaseDays(array $row): ?array {
		if ((new TermKind())->ofInstance($row) !== TermKind::PHASE) {
			return null;
		}

		$phaseId = (string)($row['statusType'] ?? '');
		$start = (string)($row['startDate'] ?? '');
		$stop = (string)($row['voltooiDatum'] ?? '');
		if ($phaseId === '' || $start === '' || $stop === '') {
			return null;
		}

		return [$phaseId, $this->daysBetween(start: $start, stop: $stop)];
	}//end phaseDays()

	/**
	 * Whole days between two readable dates.
	 *
	 * @param string $start The start.
	 * @param string $stop The stop.
	 *
	 * @return int The count, 0 when either side does not read as a date.
	 */
	private function daysBetween(string $start, string $stop): int {
		try {
			$from = (new DateTimeImmutable($start))->setTime(0, 0);
			$to = (new DateTimeImmutable($stop))->setTime(0, 0);
		} catch (\Throwable $e) {
			return 0;
		}

		return $this->days->between(from: $from, to: $to);
	}//end daysBetween()
}//end class
