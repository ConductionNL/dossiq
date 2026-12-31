<?php

/**
 * Daily, in hourly slices: warn the applicants whose cases are about to close, then close them.
 *
 * The decision is {@see SilenceCloseService}'s and the sweep is this job's, on
 * purpose. A job that also decided would be a job that could only be driven by
 * standing a whole register up, and the interesting cases here are dates: one
 * day before the warning, the day of it, the day of the close.
 *
 * The sweep first reads the case types, one bounded read of configuration.
 * When none opted in it stops there and reads no case at all: on an instance
 * with twenty thousand cases and no opted-in type, the job used to walk the
 * cases anyway. Otherwise it reads only the open, non-draft cases of the
 * opted-in types, per type, in batches, under a budget of cases and seconds
 * per run. A run that spends its budget leaves a {@see SilenceSweepCursor} and
 * the next run, an hour later, continues there; a finished pass waits a day.
 *
 * OFF UNTIL A CASE TYPE OPTS IN. A case type closes its silent cases only
 * when `autoCloseOnSilence` is true; a period alone is not enough, so an
 * upgrade closes nothing on an existing instance. The sweep runs as the
 * background service account, because cron has no user and OpenRegister
 * refuses a write from nobody, and that account may abort a case only when
 * its case type opted in ({@see \OCA\Dossiq\Service\Lifecycle\LifecycleActorGate}).
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SilenceCloseServiceInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sweeps for cases whose case type says silence closes them.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-status-machinery/spec.md
 */
class AutoCloseOnSilenceJob extends TimedJob {


	/**
	 * How many cases one read returns.
	 *
	 * @var int
	 */
	private const BATCH = 100;

	/**
	 * How many cases one run evaluates at most.
	 *
	 * @var int
	 */
	private const MAX_CASES = 1000;

	/**
	 * How many seconds one run reads cases for at most.
	 *
	 * @var int
	 */
	private const TIME_BUDGET = 300;

	/**
	 * How many case types the opt-in read returns at most.
	 *
	 * @var int
	 */
	private const CASE_TYPE_LIMIT = 500;

	/**
	 * Where this run reads its cases, set at the start of a sweep.
	 *
	 * @var OpenCaseSweep|null
	 */
	private ?OpenCaseSweep $cases = null;

	/**
	 * This run's tally and time limit.
	 *
	 * @var array{warn: int, close: int, seen: int, until: int}
	 */
	private array $state = ['warn' => 0, 'close' => 0, 'seen' => 0, 'until' => 0];

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The time factory.
	 * @param SilenceCloseServiceInterface $silence Decides and performs.
	 * @param SettingsServiceInterface $settingsService Bridge to OpenRegister plus config.
	 * @param IAppManager $appManager Establishes that OpenRegister is present.
	 * @param LoggerInterface $logger The logger.
	 * @param BackgroundServiceAccount $serviceAccount The account the sweep acts as.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly SilenceCloseServiceInterface $silence,
		private readonly SettingsServiceInterface $settingsService,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
		private readonly BackgroundServiceAccount $serviceAccount,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 3600);
	}//end __construct()

	/**
	 * Sweep every open case for the silence its type declares.
	 *
	 * @param mixed $argument The job argument, unused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	#[Override]
	protected function run($argument): void {
		// Without a usable account this runs nothing: that is already logged as an
		// error and told to the admins. Nothing was read, warned or
		// closed; the next run tries again.
		$this->serviceAccount->runAsWhenAvailable(operation: fn () => $this->sweep());
	}//end run()

	/**
	 * Warn and close, as the background service account.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function sweep(): void {
		$cursor = new SilenceSweepCursor(settings: $this->settingsService);
		$now = $this->time->getTime();
		$types = $this->dueTypes(cursor: $cursor, now: $now);
		if ($types === []) {
			return;
		}

		$this->state = ['warn' => 0, 'close' => 0, 'seen' => 0, 'until' => ($now + self::TIME_BUDGET)];
		$finished = $this->sweepTypes(types: $types, cursor: $cursor);
		if ($finished === true) {
			$cursor->finish(now: $now);
		}

		$this->reportSweep(state: $this->state, finished: $finished);
	}//end sweep()

	/**
	 * The opted-in case types when a pass is due, else none; sets where the cases are read.
	 *
	 * One read of the case types; when none opted in, no case is read.
	 *
	 * @param SilenceSweepCursor $cursor Where the last pass stopped.
	 * @param int                $now    The time of this run.
	 *
	 * @return list<string> The case types, empty when nothing is to be swept.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function dueTypes(SilenceSweepCursor $cursor, int $now): array {
		$this->cases = $this->caseSweep();
		if ($this->cases === null) {
			return [];
		}

		$types = $this->optedInTypes(sweep: $this->cases);
		if ($types === [] || $cursor->due(now: $now) === false) {
			return [];
		}

		return $types;
	}//end dueTypes()

	/**
	 * Walk the opted-in case types from where the cursor stopped, until done or out of budget.
	 *
	 * @param list<string>       $types  The opted-in case types, sorted.
	 * @param SilenceSweepCursor $cursor Where the last pass stopped.
	 *
	 * @return bool True when the pass ended, false when the budget stopped it.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function sweepTypes(array $types, SilenceSweepCursor $cursor): bool {
		$start = $cursor->start();
		foreach ($this->typesFrom(types: $types, first: $start['type']) as $type) {
			$offset = 0;
			if ($type === $start['type']) {
				$offset = $start['offset'];
			}

			$stoppedAt = $this->sweepType(type: $type, offset: $offset);
			if ($stoppedAt >= 0) {
				$cursor->stopAt(type: $type, offset: $stoppedAt);
				return false;
			}
		}

		return true;
	}//end sweepTypes()

	/**
	 * Read and evaluate one case type's open cases in batches, until done or out of budget.
	 *
	 * The offset moves past the cases that stayed open only: a closed case
	 * leaves the open set, so counting it would skip a case.
	 *
	 * @param string $type   The case type.
	 * @param int    $offset How many of its open cases to skip.
	 *
	 * @return int The offset to continue from when the budget ran out, -1 when the type is done.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function sweepType(string $type, int $offset): int {
		$today = new DateTimeImmutable('today');
		while ($this->budgetSpent(state: $this->state) === false) {
			$batch = $this->cases?->openCasesMatching(filters: $this->batchFilters(type: $type, offset: $offset)) ?? [];
			$closed = $this->evaluateBatch(batch: $batch, today: $today);
			if (count($batch) < self::BATCH) {
				return -1;
			}

			$offset += (count($batch) - $closed);
		}

		return $offset;
	}//end sweepType()

	/**
	 * The filters of one batch read of a case type's open cases.
	 *
	 * @param string $type   The case type.
	 * @param int    $offset How many of its open cases to skip.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private function batchFilters(string $type, int $offset): array {
		$filters = ['caseType' => $type, '_limit' => self::BATCH];
		if ($offset > 0) {
			$filters['_offset'] = $offset;
		}

		return $filters;
	}//end batchFilters()

	/**
	 * Evaluate one batch of cases and count what was done in the run's tally.
	 *
	 * @param array<int, array<string, mixed>> $batch The cases read.
	 * @param DateTimeImmutable                $today The day of the sweep.
	 *
	 * @return int How many of the cases were closed.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function evaluateBatch(array $batch, DateTimeImmutable $today): int {
		$closed = 0;
		foreach ($batch as $case) {
			$done = $this->evaluate(row: $case, today: $today);
			$this->state['seen']++;
			if ($done === 'warn' || $done === 'close') {
				$this->state[$done]++;
			}

			$closed += (int)($done === 'close');
		}

		return $closed;
	}//end evaluateBatch()

	/**
	 * Whether this run has evaluated enough cases or read for long enough.
	 *
	 * @param array{warn: int, close: int, seen: int, until: int} $state The run's tally and time limit.
	 *
	 * @return bool True when the run stops reading.
	 */
	private function budgetSpent(array $state): bool {
		return $state['seen'] >= self::MAX_CASES || $this->time->getTime() >= $state['until'];
	}//end budgetSpent()

	/**
	 * The ids of the case types that opted in to closing their silent cases, sorted.
	 *
	 * @param OpenCaseSweep $sweep Where the case types live.
	 *
	 * @return list<string> The ids, empty when none opted in.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function optedInTypes(OpenCaseSweep $sweep): array {
		$rows = $sweep->caseTypes(
			caseTypeSchema: $this->settingsService->getConfigValue('case_type_schema'),
			limit: self::CASE_TYPE_LIMIT,
		);

		$ids = [];
		foreach ($rows as $row) {
			$id = $this->caseIdOf(row: $row);
			if ($id !== '' && ($row['autoCloseOnSilence'] ?? false) === true) {
				$ids[] = $id;
			}
		}

		sort($ids);
		return $ids;
	}//end optedInTypes()

	/**
	 * The case types from the one a stopped pass reached, or all of them.
	 *
	 * @param list<string> $types The opted-in case types, sorted.
	 * @param string       $first The case type to start at, '' for the top.
	 *
	 * @return list<string> The case types this run walks.
	 */
	private function typesFrom(array $types, string $first): array {
		$at = array_search($first, $types, true);
		if ($at === false) {
			return $types;
		}

		return array_slice($types, (int)$at);
	}//end typesFrom()

	/**
	 * Decide one case and act on it; one case that cannot be evaluated never ends the sweep.
	 *
	 * @param array<string, mixed> $row   The case as the sweep read it.
	 * @param DateTimeImmutable    $today The day of the sweep.
	 *
	 * @return string `warn` or `close` when that was done, else ''.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function evaluate(array $row, DateTimeImmutable $today): string {
		$caseId = $this->caseIdOf(row: $row);
		if ($caseId === '') {
			return '';
		}

		try {
			return $this->act(row: $row, decision: $this->silence->decide(case: $row, today: $today));
		} catch (Throwable $e) {
			// One case that cannot be evaluated must not end the sweep:
			// the next four hundred are unrelated to it.
			$this->logger->warning(
				'AutoCloseOnSilenceJob: one case could not be evaluated',
				['caseId' => $caseId, 'exception' => $e->getMessage()],
			);
			return '';
		}//end try
	}//end evaluate()

	/**
	 * Warn or close as the decision says.
	 *
	 * @param array<string, mixed> $row      The case.
	 * @param array<string, mixed> $decision The silence decision.
	 *
	 * @return string `warn` or `close` when that was done, else ''.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	private function act(array $row, array $decision): string {
		if ($decision['action'] === 'warn') {
			$this->silence->warn(caseId: $this->caseIdOf(row: $row), case: $row, closesOn: $decision['closesOn']);
			return 'warn';
		}

		if ($decision['action'] === 'close') {
			$this->silence->close(caseId: $this->caseIdOf(row: $row), decision: $decision);
			return 'close';
		}

		return '';
	}//end act()

	/**
	 * The case's id, from the row or its `@self`.
	 *
	 * @param array<string, mixed> $row The case.
	 *
	 * @return string The id, or ''.
	 */
	private function caseIdOf(array $row): string {
		return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
	}//end caseIdOf()

	/**
	 * Log what the sweep did, when it did anything or stopped on its budget.
	 *
	 * @param array{warn: int, close: int, seen: int, until: int} $state    The run's tally.
	 * @param bool                                                   $finished Whether the pass ended.
	 *
	 * @return void
	 */
	private function reportSweep(array $state, bool $finished): void {
		if (($state['warn'] + $state['close']) > 0 || $finished === false) {
			$this->logger->info(
				'AutoCloseOnSilenceJob: swept the declared silence periods',
				['warned' => $state['warn'], 'closed' => $state['close'], 'evaluated' => $state['seen'], 'finished' => $finished],
			);
		}
	}//end reportSweep()

	/**
	 * The configured case register, or null without OpenRegister or its configuration.
	 *
	 * @return OpenCaseSweep|null The sweep.
	 *
	 * @spec exclude one read behind run(), which carries the requirement
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function caseSweep(): ?OpenCaseSweep {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			return null;
		}

		return (new OpenCaseSweep())->ofSettings(settingsService: $this->settingsService);
	}//end caseSweep()
}//end class
