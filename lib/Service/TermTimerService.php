<?php

/**
 * Dossiq TermTimerService.
 *
 * The arm mapping between the AWB termijnbewaking and OpenRegister's
 * business-timer engine (flow-business-timers). One `due`/`wettelijk`
 * FlowTimer measures each active TermijnInstance; opschorting maps onto
 * engine suspend/resume; verdaging onto extend/extendWithOverride;
 * completion cancels. The engine decides WHEN, dossiq keeps the domain
 * WHAT (escalation bookkeeping, dwangsom arithmetic, case data).
 *
 * OpenRegister is an optional runtime dependency: every call resolves the
 * engine lazily through {@see SettingsService::getOpenRegisterClass()} and
 * degrades to a logged no-op when it is unavailable, so the domain flow
 * never breaks on an absent engine.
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
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Service\Term\ThresholdShares;
use OCA\Dossiq\Service\Term\EngineTimerCalls;
use OCA\Dossiq\Service\Term\TermEndRoll;
use OCA\Dossiq\Service\Term\TermTimerConfigs;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Arms, suspends, resumes, extends and cancels engine timers for AWB terms.
 *
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */
class TermTimerService implements TermTimerServiceInterface {

	/**
	 * The engine's working-calendar resolver, resolved lazily.
	 *
	 * @var string
	 */
	public const CALENDAR_SERVICE_CLASS = 'OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService';

	/**
	 * The engine's business-time calculator, resolved lazily. Its
	 * `businessDays` walk IS the Algemene termijnenwet roll: adding zero
	 * business days from a date returns that date when the calendar calls
	 * it a working day, and the next ordinary day when it does not.
	 *
	 * @var string
	 */
	public const SLA_CALCULATOR_CLASS = 'OCA\OpenRegister\Service\Flow\Timer\SlaCalculator';

	/**
	 * The unit whose walk skips non-working days.
	 *
	 * @var string
	 */
	public const UNIT_BUSINESS_DAYS = 'businessDays';

	/**
	 * The seeded 14/7/2/0 escalation ladder — the same matrix
	 * {@see DeadlineEscalationService::DEFAULT_MATRIX} hardcodes.
	 *
	 * @var string
	 */
	public const LADDER_DEFAULT = TermTimerConfigs::LADDER_DEFAULT;

	/**
	 * Metadata kinds.
	 */
	public const KIND_BESLISTERMIJN = TermTimerConfigs::KIND_BESLISTERMIJN;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Lazy OpenRegister access.
	 * @param LoggerInterface $logger Logger.
	 * @param CaseDateNormaliser $dates The one date write path.
	 * @param WorkingDayCalculator|null $fallbackCalendar The documented fallback for
	 *        an absent engine; built here when the container does not supply one.
	 * @param TermCalendarGuard|null $calendarGuard Refuses a term whose NAMED calendar
	 *        does not resolve. The container always supplies it; the parameter is
	 *        nullable so a test that builds this service by hand and never names a
	 *        calendar keeps working, which is every such test written before
	 *        REQ-TERM-060.
	 * @param ThresholdShares|null $thresholdShares The rungs a term notifies on, as
	 *        shares of its own length. Defaulted rather than required for the same
	 *        reason as the two above it.
	 * @param WorkingDayRoll|null $roll Counts a term in working days when its
	 *        definition asks for them, and answers null when the calendar is absent.
	 * @param TermEndRoll|null $endRoll The Algemene termijnenwet roll. Defaulted for
	 *        the same reason as the three above it; built here when it was not wired.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		SettingsService $settingsService,
		LoggerInterface $logger,
		private readonly CaseDateNormaliser $dates,
		private readonly ?WorkingDayCalculator $fallbackCalendar = null,
		private readonly ?TermCalendarGuard $calendarGuard = null,
		private readonly ?ThresholdShares $thresholdShares = null,
		?WorkingDayRoll $roll = null,
		private readonly ?TermEndRoll $endRoll = null,
	) {
		// The ladder shares compute and read nothing, so they are built here
		// when not injected: an instance that did not wire them must not
		// thereby ignore the ladders a case type declares.
		$this->configs = new TermTimerConfigs(dates: $dates, shares: ($thresholdShares ?? new ThresholdShares()), roll: $roll);
		$this->calls   = new EngineTimerCalls(settingsService: $settingsService, logger: $logger);
		$this->ends = ($endRoll ?? new TermEndRoll(
			settingsService: $settingsService,
			logger: $logger,
			fallbackCalendar: $fallbackCalendar,
			calendarGuard: $calendarGuard,
		));
	}//end __construct()

	/**
	 * The Algemene termijnenwet roll, resolved once.
	 *
	 * @var TermEndRoll
	 */
	private TermEndRoll $ends;

	/**
	 * Roll a computed end date onto the first ordinary day.
	 *
	 * Always rolls. A term that may or may not roll goes through
	 * {@see rollTermEndFor()}, which reads the declared flag and calls this
	 * only when the term carries it.
	 *
	 * @param DateTimeImmutable $date         The computed end date.
	 * @param string|null       $calendarSlug The calendar named on the term, when any.
	 * @param string|null       $organisation The subject's organisation, when any.
	 *
	 * @return DateTimeImmutable The day the term actually ends on.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function rollTermEnd(
		DateTimeImmutable $date,
		?string $calendarSlug = null,
		?string $organisation = null,
	): DateTimeImmutable {
		return $this->ends->rollTermEnd(
			date: $date,
			calendarSlug: $calendarSlug,
			organisation: $organisation,
		);
	}//end rollTermEnd()

	/**
	 * The call every term site makes: roll this end date if the term declares it.
	 *
	 * @param DateTimeImmutable    $date         The computed end date.
	 * @param array<string, mixed> $definitie    The term definition, when one is known.
	 * @param string|null          $calendarSlug The calendar named on the term, when any.
	 * @param string|null          $organisation The subject's organisation, when any.
	 *
	 * @return DateTimeImmutable The day the term actually ends on.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	#[Override]
	public function rollTermEndFor(
		DateTimeImmutable $date,
		array $definitie = [],
		?string $calendarSlug = null,
		?string $organisation = null,
	): DateTimeImmutable {
		return $this->ends->rollTermEndFor(
			date: $date,
			definitie: $definitie,
			calendarSlug: $calendarSlug,
			organisation: $organisation,
		);
	}//end rollTermEndFor()

	/**
	 * Builds the engine arm configuration of a term's timer.
	 *
	 * @var TermTimerConfigs
	 */
	private readonly TermTimerConfigs $configs;

	/**
	 * The engine timer calls: arm, suspend, resume, extend and cancel.
	 *
	 * @var EngineTimerCalls
	 */
	private readonly EngineTimerCalls $calls;

	/**
	 * Arm the beslistermijn timer for a TermijnInstance.
	 *
	 * Maps the instance onto a `due`/`wettelijk` FlowTimer: SLA in
	 * `calendarDays` spanning startDate to endDateCurrent (so an in-flight
	 * instance arms at its CURRENT deadline, pauses and extensions
	 * included), ladder `nl-termijn-default`, anchored at `case_created`
	 * on the start date, extension ceiling from the TermijnDefinitie. No
	 * onExpiry: reaching the beslistermijn never transitions the case.
	 *
	 * @param array<string, mixed> $instance The TermijnInstance row.
	 * @param array<string, mixed> $definitie The resolved TermijnDefinitie (may be empty).
	 *
	 * @return string|null The armed timer uuid, or null when the engine is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-a-term-is-late-only-from-the-day-after-its-last-day-everywhere-req-ote-05
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function armBeslistermijn(array $instance, array $definitie): ?string {
		$instanceId = (string)($instance['id'] ?? '');
		$start = $this->dates->tryParse($instance['startDate'] ?? null);
		if ($instanceId === '' || $start === null) {
			return null;
		}

		return $this->calls->arm(
			config: $this->configs->beslistermijn(instance: $instance, definitie: $definitie, instanceId: $instanceId, start: $start),
			term: ['kind' => 'beslistermijn', 'instance' => $instanceId]
		);
	}//end armBeslistermijn()

	/**
	 * Arm the timer of a remedy term (bezwaar, beroep), counted from the day the decision went out.
	 *
	 * Its one rung is the term running out; the term core then runs what the
	 * case type declares on its remedy (`onExpiry`).
	 *
	 * @param array<string, mixed> $instance The remedy TermijnInstance row.
	 * @param int                  $days     How many calendar days the term runs.
	 *
	 * @return string|null The armed timer uuid, or null when the engine is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	public function armRemedy(array $instance, int $days): ?string {
		$instanceId = (string)($instance['id'] ?? '');
		$start = $this->dates->tryParse($instance['startDate'] ?? null);
		if ($instanceId === '' || $start === null || $days <= 0) {
			return null;
		}

		return $this->calls->arm(
			config: $this->configs->remedy(instance: $instance, days: $days, start: $start),
			term: ['kind' => TermTimerServiceInterface::KIND_REMEDY, 'instance' => $instanceId]
		);
	}//end armRemedy()

	/**
	 * Arm the advisory hersteltermijn helper timer for a paused instance.
	 *
	 * `legalEffect: none` with a single explicit `slaBreached` rule (message
	 * `pauze-verlopen`), so no ladder rungs fire on a short pause and the
	 * pause-expiry signal survives the daily scan's retirement. The engine
	 * has no single-timer cancel, so a helper outliving an on-time
	 * aanvulling is dropped by the listener's still-paused guard instead.
	 *
	 * A pause reason with a chasing schedule adds one `preBreach` rung per
	 * reminder inside its budget, so the engine fires the reminders on the same
	 * clock it fires the expiry on and dossiq keeps no schedule of its own. The
	 * rungs are advisory in the same way the expiry rung is: the listener
	 * re-reads the instance and lets {@see \OCA\Dossiq\Service\Pause\ChaseSchedule}
	 * decide, so a rung that fires after a resume, or twice, sends nothing.
	 *
	 * @param array<string, mixed> $instance The TermijnInstance row.
	 * @param int $durationDays The hersteltermijn length in days.
	 * @param array<int, int> $chaseOffsets Days before the pause ends, one per reminder.
	 *
	 * @return string|null The armed timer uuid, or null when the engine is unavailable.
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function armHersteltermijn(array $instance, int $durationDays, array $chaseOffsets = []): ?string {
		$instanceId = (string)($instance['id'] ?? '');
		if ($instanceId === '' || $durationDays <= 0) {
			return null;
		}

		$config = $this->configs->hersteltermijn(instance: $instance, chase: ['days' => $durationDays, 'offsets' => $chaseOffsets]);

		return $this->calls->arm(config: $config, term: ['kind' => 'hersteltermijn', 'instance' => $instanceId]);
	}//end armHersteltermijn()

	/**
	 * Suspend the beslistermijn timer (opschorting, AWB 4:5).
	 *
	 * The engine banks the consumed budget: while suspended the timer
	 * neither fires nor escalates nor reports overdue, and resuming
	 * re-projects from the unconsumed remainder.
	 *
	 * @param array<string, mixed> $instance The TermijnInstance row (carries `engineTimerId`).
	 * @param string $reason The opschorting rationale (recorded as evidence).
	 * @param DateTimeImmutable|null $until The expected pause end, display-only.
	 *
	 * @return bool True when the engine suspended the timer.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function suspendBeslistermijn(array $instance, string $reason, ?DateTimeImmutable $until): bool {
		return $this->calls->suspend(timerId: (string)($instance['engineTimerId'] ?? ''), reason: $reason, until: $until);
	}//end suspendBeslistermijn()

	/**
	 * Resume the beslistermijn timer after an aanvulling (AWB 4:15).
	 *
	 * @param array<string, mixed> $instance The TermijnInstance row (carries `engineTimerId`).
	 * @param string $reason Why the term resumes.
	 *
	 * @return bool True when the engine resumed the timer.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function resumeBeslistermijn(array $instance, string $reason): bool {
		return $this->calls->resume(timerId: (string)($instance['engineTimerId'] ?? ''), reason: $reason);
	}//end resumeBeslistermijn()

	/**
	 * Mirror a verdaging (AWB 4:14) to the engine timer.
	 *
	 * The standard mode uses the engine's bounded `extend()`; the
	 * supervisor mode (AWB 4:14 lid 3) uses the separately authorized
	 * `extendWithOverride()`. Dossiq's own ceiling check has already run:
	 * the domain is authoritative, the engine records the same decision on
	 * the clock.
	 *
	 * @param array<string, mixed> $instance The TermijnInstance row (carries `engineTimerId`).
	 * @param int $days How many days the deadline moves.
	 * @param string $rationale The verdaging motivering.
	 * @param bool $supervisor True for the AWB 4:14 lid 3 override path.
	 *
	 * @return bool True when the engine extended the timer.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function extendBeslistermijn(array $instance, int $days, string $rationale, bool $supervisor): bool {
		return $this->calls->extendBy(
			timerId: (string)($instance['engineTimerId'] ?? ''),
			days: $days,
			rationale: $rationale,
			supervisor: $supervisor
		);
	}//end extendBeslistermijn()

	/**
	 * Cancel every open timer of an instance, in the operation that made
	 * the term terminal.
	 *
	 * @param string $instanceId The TermijnInstance id.
	 * @param string $reason Why, recorded on each timer.
	 *
	 * @return int How many timers were cancelled.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function cancelForInstance(string $instanceId, string $reason): int {
		return $this->calls->cancel(instanceId: $instanceId, reason: $reason);
	}//end cancelForInstance()

}//end class
