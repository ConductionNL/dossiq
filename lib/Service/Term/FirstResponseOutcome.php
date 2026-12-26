<?php

/**
 * Whether the first response was on time, and by how much it was not.
 *
 * "We answer within five working days" is the promise every service desk
 * makes, and dossiq kept it for complaints alone: `ComplaintService` computed
 * an acknowledgement deadline from a private constant, no other case type had
 * one, and nothing measured whether it was met.
 *
 * 🔴 THE OVERRUN IS A NUMBER, NOT A FLAG. Late and on time is a pass rate, and
 * a service manager improving a process needs to know whether we miss by a day
 * or by three weeks: those are different problems with different fixes. So the
 * size is stored and the rate is derived from it, rather than the other way
 * round.
 *
 * A met term is recorded too. Storing only the misses makes the denominator a
 * second query with different filters, and the two then disagree.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\FirstResponseOutcomeInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReadsConfiguredSource;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use OCA\Dossiq\Service\WorkingDayCalculator;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Records and reports the first-response term.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
 */
class FirstResponseOutcome implements FirstResponseOutcomeInterface {
	use SearchesObjects;
	use ReadsConfiguredSource;

	/**
	 * The three values the case can carry.
	 */
	public const PENDING = 'pending';

	/**
	 * The term was met.
	 */
	public const MET = 'met';

	/**
	 * The term was missed, and the overrun says by how much.
	 */
	public const MISSED = 'missed';

	/**
	 * Constructor.
	 *
	 * @param SettingsService      $settingsService Register and schema ids, and the object service.
	 * @param WorkingDayCalculator $workingDays     Counts the overrun in the term's own mode.
	 * @param LoggerInterface      $logger          Logger.
	 * @param DayCount             $days            Counts the days between two moments.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly WorkingDayCalculator $workingDays,
		private readonly LoggerInterface $logger,
		private readonly DayCount $days = new DayCount(),
	) {
	}//end __construct()

	/**
	 * Record the outcome of a case's first response.
	 *
	 * @param string            $caseId   The case.
	 * @param DateTimeImmutable $due      When the first response was promised.
	 * @param DateTimeImmutable $sent     When it actually went out.
	 * @param string            $countingMode Whether the term counts working or calendar days,
	 *                                        as {@see WorkingDayRoll::MODE_WORKING_DAYS}.
	 *
	 * @return array{status: string, overrunDays: int} What was recorded.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
	 */
	#[Override]
	public function record(
		string $caseId,
		DateTimeImmutable $due,
		DateTimeImmutable $sent,
		string $countingMode = WorkingDayRoll::MODE_WORKING_DAYS,
	): array {
		$outcome = $this->outcome(moments: ['due' => $due, 'sent' => $sent], countingMode: $countingMode);

		$this->write(caseId: $caseId, changes: $this->changesOf(outcome: $outcome, sent: $sent));

		return $outcome;
	}//end record()

	/**
	 * The case fields an outcome is stored in.
	 *
	 * @param array{status: string, overrunDays: int} $outcome The outcome.
	 * @param DateTimeImmutable                       $sent    When the response went out.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function changesOf(array $outcome, DateTimeImmutable $sent): array {
		return [
			'firstResponseStatus' => $outcome['status'],
			'firstResponseOverrunDays' => $outcome['overrunDays'],
			'firstResponseAt' => $sent->format('Y-m-d\TH:i:sP'),
		];
	}//end changesOf()

	/**
	 * Whether the first response met its term, and by how many days it ran
	 * over when it did not.
	 *
	 * @param array{due: DateTimeImmutable, sent: DateTimeImmutable} $moments      When it was promised and when it went out.
	 * @param string                                                 $countingMode Whether the term counts working or calendar days.
	 *
	 * @return array{status: string, overrunDays: int} The outcome.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
	 */
	private function outcome(array $moments, string $countingMode): array {
		['due' => $due, 'sent' => $sent] = $moments;
		if ($sent > $due) {
			return ['status' => self::MISSED, 'overrunDays' => $this->overrunBetween(due: $due, sent: $sent, countingMode: $countingMode)];
		}

		return ['status' => self::MET, 'overrunDays' => 0];
	}//end outcome()

	/**
	 * How many first responses were missed, and by how much on average.
	 *
	 * The average is computed over the STORED overruns rather than recomputed
	 * from dates, because the dates behind a year-old case may have moved and
	 * the number recorded at the time is the one that was true.
	 *
	 * @param array<string, mixed> $filters Case filters, such as a case type or an organisation.
	 *
	 * @return array{missed: int, met: int, averageOverrunDays: float} The report.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
	 */
	#[Override]
	public function report(array $filters = []): array {
		$tally = $this->tallyOf(cases: $this->casesWithAnOutcome(filters: $filters));

		return [
			'missed' => $tally['missed'],
			'met' => $tally['met'],
			'averageOverrunDays' => self::averageOf(total: $tally['total'], count: $tally['missed']),
		];
	}//end report()

	/**
	 * Count the met and missed outcomes and sum the stored overruns.
	 *
	 * @param array<int, array<string, mixed>> $cases The cases that carry an outcome.
	 *
	 * @return array{missed: int, met: int, total: int} The tally.
	 */
	private function tallyOf(array $cases): array {
		$tally = ['missed' => 0, 'met' => 0, 'total' => 0];
		foreach ($cases as $case) {
			$status = (string)($case['firstResponseStatus'] ?? '');
			if ($status === self::MET) {
				$tally['met']++;
			}

			if ($status === self::MISSED) {
				$tally['missed']++;
				$tally['total'] += max(0, (int)($case['firstResponseOverrunDays'] ?? 0));
			}
		}

		return $tally;
	}//end tallyOf()

	/**
	 * The average overrun in days, to two decimals; 0 when nothing was missed.
	 *
	 * @param int $total The summed overrun days.
	 * @param int $count The number of missed first responses.
	 *
	 * @return float The average.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
	 */
	private static function averageOf(int $total, int $count): float {
		if ($count === 0) {
			return 0.0;
		}

		return round(($total / $count), 2);
	}//end averageOf()

	/**
	 * The cases that carry an outcome at all.
	 *
	 * @param array<string, mixed> $filters The caller's filters.
	 *
	 * @return array<int, array<string, mixed>> The cases.
	 */
	private function casesWithAnOutcome(array $filters): array {
		$source = $this->configuredSource(schemaKey: 'case_schema');
		if ($source === null) {
			return [];
		}

		try {
			return $this->searchCases(source: $source, filters: $filters);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the first-response report could not be read: ' . $e->getMessage());

			return [];
		}
	}//end casesWithAnOutcome()

	/**
	 * Search the case schema for the given filters.
	 *
	 * @param array<int, mixed>    $source  The object service, register and schema.
	 * @param array<string, mixed> $filters The caller's filters.
	 *
	 * @return array<int, array<string, mixed>> The cases.
	 */
	private function searchCases(array $source, array $filters): array {
		[$objectService, $register, $schema] = $source;

		return $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: $filters
		);
	}//end searchCases()

	/**
	 * Write the outcome onto the case.
	 *
	 * The three fields (`firstResponseStatus`, `firstResponseOverrunDays`,
	 * `firstResponseAt`) are `readOnly` on the case schema: only the platform
	 * produces them, and OpenRegister refuses a readOnly property outside a
	 * system operation ("Cannot modify readOnly properties"), so a plain patch
	 * recorded nothing. This service IS their writer, so the patch runs as a
	 * system operation, as {@see \OCA\Dossiq\Service\Gdpr\DataSubjectRequestCase}
	 * does for its own platform fields. Only these three fields are written.
	 *
	 * @param string               $caseId  The case.
	 * @param array<string, mixed> $changes The fields to write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
	 */
	private function write(string $caseId, array $changes): void {
		$source = $this->configuredSource(schemaKey: 'case_schema');
		if ($source === null) {
			return;
		}

		try {
			$this->patchObjectAsSystem(source: $source, id: $caseId, changes: $changes);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: the first-response outcome of "' . $caseId . '" was not recorded: ' . $e->getMessage()
			);
		}
	}//end write()

	/**
	 * How far past the promise the response went, in the term's own mode.
	 *
	 * Working days are counted the way the rest of dossiq counts an Awb term:
	 * weekends and Dutch holidays do not count against us, because they do not
	 * count for us either.
	 *
	 * @param DateTimeImmutable $due     When it was promised.
	 * @param DateTimeImmutable $sent    When it went out.
	 * @param string            $countingMode Whether the term counts working or calendar days.
	 *
	 * @return int The overrun.
	 */
	private function overrunBetween(DateTimeImmutable $due, DateTimeImmutable $sent, string $countingMode): int {
		if ($countingMode !== WorkingDayRoll::MODE_WORKING_DAYS) {
			return $this->days->between(from: $due, to: $sent);
		}

		// Counted from the day AFTER the promise. `countWorkingDays()` counts
		// an inclusive range, and the day we promised by is not a day we were
		// late: a response due Wednesday and sent the following Monday is
		// three working days late, not four.
		return $this->workingDays->countWorkingDays(start: $due->modify('+1 day'), end: $sent);
	}//end overrunBetween()

}//end class
