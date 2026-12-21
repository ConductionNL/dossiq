<?php

/**
 * The numbers one queue computation scores with.
 *
 * The thresholds decide the deadline tier, the weights decide the order inside
 * a tier. They come from the admin settings, and a case type may replace the
 * two thresholds. This value object is what `WorkQueueService::scoreItem()`
 * takes, so the scorer stays a pure function: it is handed the numbers, it
 * never reads them.
 *
 * Every bound lives here, and every way in goes through the constructor. The
 * bounds are what keep the tier in charge of the order: the priority and idle
 * parts together can never reach the 250 points between two tier bases, so a
 * case is never lifted above a case one tier up by how it is weighted.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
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
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

/**
 * Thresholds and weights for one scoring run.
 *
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */
final class UrgencyProfile {

	public const DEFAULT_CRITICAL_DAYS = 3;
	public const DEFAULT_WARNING_DAYS = 7;
	public const DEFAULT_PRIORITY_WEIGHT = 10.0;
	public const DEFAULT_IDLE_WEIGHT = 0.5;

	public const MAX_CRITICAL_DAYS = 60;
	public const MAX_WARNING_DAYS = 120;
	public const MAX_PRIORITY_WEIGHT = 50.0;
	public const MAX_IDLE_WEIGHT = 1.5;

	public const DEFAULT_IN_SIGHT_DAYS = 10;
	public const DEFAULT_RESIDENT_WAIT_WEIGHT = 5.0;
	public const MAX_IN_SIGHT_DAYS = 180;
	public const MAX_RESIDENT_WAIT_WEIGHT = 50.0;

	/**
	 * The default, the upper bound and whether a whole number of days is read, per setting.
	 */
	private const CRITICAL_RANGE = ['default' => self::DEFAULT_CRITICAL_DAYS, 'max' => self::MAX_CRITICAL_DAYS, 'whole' => true];
	private const WARNING_RANGE = ['default' => self::DEFAULT_WARNING_DAYS, 'max' => self::MAX_WARNING_DAYS, 'whole' => true];
	private const PRIORITY_RANGE = ['default' => self::DEFAULT_PRIORITY_WEIGHT, 'max' => self::MAX_PRIORITY_WEIGHT, 'whole' => false];
	private const IDLE_RANGE = ['default' => self::DEFAULT_IDLE_WEIGHT, 'max' => self::MAX_IDLE_WEIGHT, 'whole' => false];
	private const IN_SIGHT_RANGE = ['default' => self::DEFAULT_IN_SIGHT_DAYS, 'max' => self::MAX_IN_SIGHT_DAYS, 'whole' => true];
	private const RESIDENT_WAIT_RANGE = ['default' => self::DEFAULT_RESIDENT_WAIT_WEIGHT, 'max' => self::MAX_RESIDENT_WAIT_WEIGHT, 'whole' => false];

	/**
	 * The critical threshold, in working days left.
	 *
	 * @var int
	 */
	public readonly int $criticalDays;

	/**
	 * The warning threshold, in working days left. Never below the critical one.
	 *
	 * @var int
	 */
	public readonly int $warningDays;

	/**
	 * Points per priority step.
	 *
	 * @var float
	 */
	public readonly float $priorityWeight;

	/**
	 * Points per day lying still.
	 *
	 * @var float
	 */
	public readonly float $idleWeight;

	/**
	 * The in-sight threshold, in working days left. Never below the warning one.
	 *
	 * @var int
	 */
	private int $inSight = self::DEFAULT_IN_SIGHT_DAYS;

	/**
	 * Points while the case waits on the resident.
	 *
	 * @var float
	 */
	private float $residentWait = self::DEFAULT_RESIDENT_WAIT_WEIGHT;

	/**
	 * Build a profile from raw values, each read leniently. With no arguments
	 * it is the default profile: today's numbers.
	 *
	 * A value that does not parse as a number reads as its default; a number
	 * out of bounds is clamped. A warning threshold below the critical one
	 * reads as equal to it, which leaves the type without an almost-due band.
	 * The queue must never fail on a stored setting: a strange order is
	 * something an administrator can see and fix, a failing page is not.
	 *
	 * @param mixed $criticalDays   Raw critical threshold.
	 * @param mixed $warningDays    Raw warning threshold.
	 * @param mixed $priorityWeight Raw priority weight.
	 * @param mixed $idleWeight     Raw idle weight.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	public function __construct(
		mixed $criticalDays = self::DEFAULT_CRITICAL_DAYS,
		mixed $warningDays = self::DEFAULT_WARNING_DAYS,
		mixed $priorityWeight = self::DEFAULT_PRIORITY_WEIGHT,
		mixed $idleWeight = self::DEFAULT_IDLE_WEIGHT,
	) {
		$critical = (int)self::bounded(raw: $criticalDays, range: self::CRITICAL_RANGE);
		$warning = (int)self::bounded(raw: $warningDays, range: self::WARNING_RANGE);

		$this->criticalDays = $critical;
		$this->warningDays = max($warning, $critical);
		$this->priorityWeight = self::bounded(raw: $priorityWeight, range: self::PRIORITY_RANGE);
		$this->idleWeight = self::bounded(raw: $idleWeight, range: self::IDLE_RANGE);
		$this->inSight = max(self::DEFAULT_IN_SIGHT_DAYS, $this->warningDays);
	}//end __construct()

	/**
	 * This profile with the in-sight threshold and the resident wait weight,
	 * each read leniently like the others.
	 *
	 * @param mixed $inSightDays        Raw in-sight threshold, in working days left.
	 * @param mixed $residentWaitWeight Raw points while the case waits on the resident.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/tenant-configuration/spec.md
	 */
	public function withQueueExtras(mixed $inSightDays, mixed $residentWaitWeight): self {
		$copy = clone $this;
		$inSight = (int)self::bounded(raw: $inSightDays, range: self::IN_SIGHT_RANGE);
		$copy->inSight = max($inSight, $this->warningDays);
		$copy->residentWait = self::bounded(raw: $residentWaitWeight, range: self::RESIDENT_WAIT_RANGE);

		return $copy;
	}//end withQueueExtras()

	/**
	 * The in-sight threshold, in working days left.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/tenant-configuration/spec.md
	 */
	public function inSightDays(): int {
		return $this->inSight;
	}//end inSightDays()

	/**
	 * Points while the case waits on the resident.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/tenant-configuration/spec.md
	 */
	public function residentWaitWeight(): float {
		return $this->residentWait;
	}//end residentWaitWeight()

	/**
	 * This profile with a case type's own thresholds, where it sets them.
	 *
	 * Each threshold falls back on its own: a type that sets only the warning
	 * threshold keeps the instance's critical one.
	 *
	 * @param mixed $criticalDays The case type's `queueCriticalDays`, or null/empty.
	 * @param mixed $warningDays  The case type's `queueWarningDays`, or null/empty.
	 *
	 * @return self The profile for cases of that type.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	public function withCaseTypeThresholds(mixed $criticalDays, mixed $warningDays): self {
		$typed = new self(
			criticalDays: self::overriding(raw: $criticalDays, current: $this->criticalDays),
			warningDays: self::overriding(raw: $warningDays, current: $this->warningDays),
			priorityWeight: $this->priorityWeight,
			idleWeight: $this->idleWeight,
		);

		return $typed->withQueueExtras(inSightDays: $this->inSight, residentWaitWeight: $this->residentWait);
	}//end withCaseTypeThresholds()

	/**
	 * The case type's value when it sets one, else the current one.
	 *
	 * @param mixed $raw     The case type's raw value.
	 * @param mixed $current The value in force.
	 *
	 * @return mixed The value to use.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	private static function overriding(mixed $raw, mixed $current): mixed {
		if (self::isSet(raw: $raw) === true) {
			return $raw;
		}

		return $current;
	}//end overriding()

	/**
	 * The profile as the admin settings page reads it.
	 *
	 * @return array{criticalDays: int, warningDays: int, priorityWeight: float, idleWeight: float,
	 *               inSightDays: int, residentWaitWeight: float}
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function toArray(): array {
		return [
			'criticalDays' => $this->criticalDays,
			'warningDays' => $this->warningDays,
			'priorityWeight' => $this->priorityWeight,
			'idleWeight' => $this->idleWeight,
			'inSightDays' => $this->inSight,
			'residentWaitWeight' => $this->residentWait,
		];
	}//end toArray()

	/**
	 * Whether a case-type override carries a usable number.
	 *
	 * @param mixed $raw The stored value.
	 *
	 * @return bool True when it is a number.
	 */
	private static function isSet(mixed $raw): bool {
		if ($raw === null || is_bool($raw) === true) {
			return false;
		}

		if (is_string($raw) === true) {
			$raw = trim($raw);
		}

		return is_numeric($raw);
	}//end isSet()

	/**
	 * Read one raw value into its bounds.
	 *
	 * @param mixed                                                  $raw   The stored value.
	 * @param array{default: int|float, max: int|float, whole: bool} $range The default when it does not parse, the
	 *                                                                    upper bound (the lower bound is 0) and
	 *                                                                    whether the value is a whole number of days.
	 *
	 * @return float The bounded value.
	 */
	private static function bounded(mixed $raw, array $range): float {
		$default = (float)$range['default'];
		if (self::isSet(raw: $raw) === false) {
			return $default;
		}

		$value = self::wholeIf(value: self::numberOf(raw: $raw), whole: $range['whole']);
		if (is_finite($value) === false) {
			return $default;
		}

		return min(max($value, 0.0), (float)$range['max']);
	}//end bounded()

	/**
	 * A stored value as a number, a string read without its surrounding space.
	 *
	 * @param mixed $raw The stored value.
	 *
	 * @return float The number.
	 */
	private static function numberOf(mixed $raw): float {
		if (is_string($raw) === true) {
			return (float)trim($raw);
		}

		return (float)$raw;
	}//end numberOf()

	/**
	 * The value rounded down to a whole number when the setting counts whole days.
	 *
	 * @param float $value The value.
	 * @param bool  $whole Whether it is a whole number of days.
	 *
	 * @return float The value.
	 */
	private static function wholeIf(float $value, bool $whole): float {
		if ($whole === true) {
			return floor($value);
		}

		return $value;
	}//end wholeIf()
}//end class
