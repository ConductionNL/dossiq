<?php

/**
 * Dossiq Term Timer Configs
 *
 * The engine arm configuration of a term's timer: a beslistermijn (its SLA
 * in the mode the definition declares, its ladder, its anchor and its
 * metadata) and an advisory hersteltermijn.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\Term\ThresholdShares;
use OCA\Dossiq\Service\TermTimerFields;
use OCA\Dossiq\Service\TimerArmRun;

/**
 * Builds the engine arm configuration of a term's timer.
 *
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class TermTimerConfigs {

	/**
	 * The seeded 14/7/2/0 escalation ladder.
	 *
	 * @var string
	 */
	public const LADDER_DEFAULT = 'nl-termijn-default';

	/**
	 * The metadata kind of a beslistermijn timer.
	 *
	 * @var string
	 */
	public const KIND_BESLISTERMIJN = 'beslistermijn';

	/**
	 * Constructor.
	 *
	 * @param CaseDateNormaliser   $dates  The one date write path.
	 * @param ThresholdShares      $shares Resolves a declared ladder's rungs to offsets.
	 * @param WorkingDayRoll|null  $roll   Counts a term in working days; null when not wired.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly CaseDateNormaliser $dates,
		private readonly ThresholdShares $shares,
		private readonly ?WorkingDayRoll $roll = null,
	) {
	}//end __construct()

	/**
	 * The engine configuration of a beslistermijn timer.
	 *
	 * @param array<string, mixed> $instance   The TermijnInstance row.
	 * @param array<string, mixed> $definitie  The resolved TermijnDefinitie (may be empty).
	 * @param string               $instanceId The instance id.
	 * @param DateTimeImmutable    $start      The term's start.
	 *
	 * @return array<string, mixed> The configuration.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function beslistermijn(array $instance, array $definitie, string $instanceId, DateTimeImmutable $start): array {
		$run = new TimerArmRun(instance: $instance, definitie: $definitie, instanceId: $instanceId, start: $start);

		return $this->beslistermijnConfig(run: $run);
	}//end beslistermijn()

	/**
	 * The engine arm configuration of a remedy term: it only runs out.
	 *
	 * No escalation ladder and no handler notice: nobody owes anything while a
	 * bezwaartermijn runs. The one rung is the term running out, on which the
	 * term core runs what the case type declares (`remedy.onExpiry`).
	 *
	 * @param array<string, mixed> $instance The TermijnInstance row.
	 * @param int                  $days     How many calendar days the term runs.
	 * @param DateTimeImmutable    $start    The day the decision went out.
	 *
	 * @return array<string, mixed> The arm configuration.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	public function remedy(array $instance, int $days, DateTimeImmutable $start): array {
		return (new TermTimerFields())->subject(instance: $instance, label: 'Rechtsmiddeltermijn') + [
			'legalEffect' => 'none',
			'sla' => [
				'value' => $days,
				'unit' => 'calendarDays',
			],
			'escalationRules' => $this->breachEscalation(message: 'rechtsmiddeltermijn-verlopen'),
			'anchorEvent' => 'decision_sent',
			'anchorEventAt' => $this->anchorFor(start: $start),
			'metadata' => (new TermTimerFields())->metadata(instance: $instance, kind: TermTimerServiceInterface::KIND_REMEDY),
		];
	}//end remedy()

	/**
	 * The one escalation of a term that only says so when it is breached.
	 *
	 * @param string $message The message key of the escalation.
	 *
	 * @return array<int, array<string, mixed>> The escalation rules.
	 */
	private function breachEscalation(string $message): array {
		return [
			[
				'trigger' => 'slaBreached',
				'offset' => 0,
				'offsetUnit' => 'calendarDays',
				'notifyRole' => [],
				'escalateToRole' => [],
				'priority' => 'medium',
				'message' => $message,
				'openIncident' => false,
			],
		];
	}//end breachEscalation()

	/**
	 * The engine arm configuration of a hersteltermijn (AWB 4:5).
	 *
	 * @param array<string, mixed>                                $instance The TermijnInstance row.
	 * @param array{days: int, offsets: array<int, int>}          $chase    How many calendar days the hersteltermijn runs,
	 *                                                                      and the days before its end to chase on.
	 *
	 * @return array<string, mixed> The arm configuration.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function hersteltermijn(array $instance, array $chase): array {
		return (new TermTimerFields())->subject(instance: $instance, label: 'Hersteltermijn') + [
			'legalEffect' => 'none',
			'sla' => [
				'value' => $chase['days'],
				'unit' => 'calendarDays',
			],
			'escalationRules' => (new TermTimerFields())->pauseRules(offsets: $chase['offsets']),
			'anchorEvent' => 'hersteltermijn_start',
			'metadata' => (new TermTimerFields())->metadata(
				instance: $instance,
				kind: TermTimerServiceInterface::KIND_HERSTELTERMIJN
			) + ['basis' => 'AWB 4:5'],
		];
	}//end hersteltermijn()

	/**
	 * The engine configuration of a beslistermijn timer.
	 *
	 * @param TimerArmRun $run The term being armed.
	 *
	 * @return array<string, mixed> The configuration.
	 */
	private function beslistermijnConfig(TimerArmRun $run): array {
		$config = (new TermTimerFields())->subject(instance: $run->instance, label: 'Beslistermijn') + [
			'legalEffect' => 'wettelijk',
			'sla' => $this->slaFor(run: $run),
			'ladder' => self::LADDER_DEFAULT,
			'extensionMax' => max(1, (int)($run->definitie['countExtensions'] ?? 1)),
			'anchorEvent' => 'case_created',
			'anchorEventAt' => $this->anchorFor(start: $run->start),
			'metadata' => $this->beslistermijnMetadata(run: $run),
		];

		return $this->withDeclaredLadder(config: $config, run: $run);
	}//end beslistermijnConfig()

	/**
	 * The metadata of a beslistermijn timer.
	 *
	 * @param TimerArmRun $run The term being armed.
	 *
	 * @return array<string, string> The metadata.
	 */
	private function beslistermijnMetadata(TimerArmRun $run): array {
		return (new TermTimerFields())->metadata(instance: $run->instance, kind: self::KIND_BESLISTERMIJN) + [
			'deadlineDefinition' => (string)($run->instance['deadlineDefinition'] ?? ''),
			'basis' => (string)($run->definitie['legalBasis'] ?? 'AWB 4:13'),
		];
	}//end beslistermijnMetadata()

	/**
	 * The SLA of a beslistermijn timer, its value and its unit.
	 *
	 * The mode the definition declares decides BOTH halves of the SLA. A
	 * value counted in calendar days under `unit: businessDays` would give
	 * a ten working day term fourteen working days, which is two weeks the
	 * case is not entitled to, so the unit never moves without the value.
	 *
	 * @param TimerArmRun $run The term being armed.
	 *
	 * @return array{value: int, unit: string} The SLA.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function slaFor(TimerArmRun $run): array {
		$mode = (new TermDefinitionReadings())->countingModeOf(definitie: $run->definitie);
		$slaUnit = WorkingDayRoll::UNIT_CALENDAR_DAYS;
		if ($mode === WorkingDayRoll::MODE_WORKING_DAYS) {
			$slaUnit = WorkingDayRoll::UNIT_BUSINESS_DAYS;
		}

		return [
			'value' => $this->slaDaysFor(run: $run, mode: $mode),
			'unit' => $slaUnit,
		];
	}//end slaFor()

	/**
	 * The configuration with the ladder the definition declares, when it declares one.
	 *
	 * A declared ladder REPLACES the seeded one rather than sitting beside
	 * it. Two ladders on one timer is two escalations for one term, and
	 * the whole reason a share is resolved here, at the one moment the
	 * length of the term is known, is that the engine's ladder stays the
	 * ladder. An extension re-arms this timer, so the shares are resolved
	 * again from the new length.
	 *
	 * @param array<string, mixed> $config The configuration with the seeded ladder.
	 * @param TimerArmRun          $run    The term being armed.
	 *
	 * @return array<string, mixed> The configuration.
	 */
	private function withDeclaredLadder(array $config, TimerArmRun $run): array {
		$rules = $this->ladderRulesFor(run: $run, slaDays: $config['sla']['value']);
		if ($rules !== []) {
			unset($config['ladder']);
			$config['escalationRules'] = $rules;
		}

		return $config;
	}//end withDeclaredLadder()

	/**
	 * The escalation rules of the declared ladder, else the default rungs that fit the term.
	 *
	 * @param TimerArmRun $run     The term being armed.
	 * @param int         $slaDays The term's length.
	 *
	 * @return array<int, array<string, mixed>> The rules, empty when the named ladder fits.
	 */
	private function ladderRulesFor(TimerArmRun $run, int $slaDays): array {
		$rules = $this->shares->rulesFor(
			ladder: (array)($run->definitie['escalationLadder'] ?? []),
			slaDays: $slaDays
		);
		if ($rules === []) {
			$rules = $this->shares->defaultRulesFor(
				startDay: $this->dates->parse($this->dates->formatCalendarDate($run->start), 'startDate'),
				end: $this->dates->tryParse($run->instance['endDateCurrent'] ?? null)
			);
		}

		return $rules;
	}//end ladderRulesFor()

	/**
	 * Where a beslistermijn timer counts from: the start of the day after the
	 * term's start day.
	 *
	 * 🔴 NOT THE START MOMENT. Anchored at the moment a request arrived (say
	 * 14:00) with an SLA spanning to the end date, the timer breached at 14:00
	 * on the term's LAST day, and the fired listener marked the term exceeded
	 * while it still had ten hours to run (REQ-TERM-DAY-001 says a term is
	 * late only from the day after its last day). The Algemene termijnenwet
	 * counts a term from the day after the event that starts it, so anchoring
	 * there with the term's own length breaches at the start of the day after
	 * the end day, and the ladder's shares, computed from the same length, do
	 * not move.
	 *
	 * @param DateTimeImmutable $start The term's start.
	 *
	 * @return DateTimeImmutable The anchor, at midnight in the administered zone.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-a-term-is-late-only-from-the-day-after-its-last-day-everywhere-req-ote-05
	 */
	private function anchorFor(DateTimeImmutable $start): DateTimeImmutable {
		$startDay = $this->dates->parse($this->dates->formatCalendarDate($start), 'startDate');

		return $startDay->setDate(
			(int)$startDay->format('Y'),
			(int)$startDay->format('n'),
			((int)$startDay->format('j') + 1)
		);
	}//end anchorFor()

	/**
	 * The SLA in calendar days: start to the CURRENT deadline when known,
	 * else the definition's standard duration.
	 *
	 * @param TimerArmRun $run  The term being armed.
	 * @param string      $mode Which days the term counts, calendar or working.
	 *
	 * @return int Calendar days, at least 1 (the engine refuses 0).
	 */
	private function slaDaysFor(TimerArmRun $run, string $mode): int {
		$end = $this->dates->tryParse($run->instance['endDateCurrent'] ?? null);
		if ($end !== null) {
			// Both sides at day granularity in the administered zone. Reading
			// one of them through the process zone is how a term lost a day
			// between two servers.
			$startDay = $this->dates->parse($this->dates->formatCalendarDate($run->start), 'startDate');
			$days = $this->spanFor(from: $startDay, to: $end, mode: $mode);
			if ($end >= $startDay && $days !== null && $days > 0) {
				return $days;
			}
		}

		return max(1, (int)($run->definitie['standardDurationDays'] ?? 1));
	}//end slaDaysFor()

	/**
	 * The span between two dates in one counting mode, or null when working
	 * days were asked for and the organisation calendar did not answer.
	 *
	 * Null rather than the calendar-day span, so the caller falls back to the
	 * DECLARED duration instead of arming a working-day timer with a number
	 * counted the other way.
	 *
	 * @param DateTimeImmutable $from The start.
	 * @param DateTimeImmutable $to   The end.
	 * @param string            $mode The declared mode.
	 *
	 * @return int|null The span.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
	 */
	private function spanFor(DateTimeImmutable $from, DateTimeImmutable $to, string $mode): ?int {
		if ($mode !== WorkingDayRoll::MODE_WORKING_DAYS) {
			return $this->dates->daysBetween(from: $from, to: $to);
		}

		return $this->roll?->daysBetween(from: $from, to: $to, mode: $mode);
	}//end spanFor()
}//end class
