<?php

/**
 * Dossiq RemedyTermTimer
 *
 * Arms the engine timer of a remedy term the moment it is bound and records
 * it on the instance. Without it a remedy term never ran out: it was a row
 * with an end date that nothing watched, so what the case type declares to
 * happen on expiry (`remedy.onExpiry`) never ran.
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\TermTimerService;

/**
 * Arms a remedy term's timer and stores its id on the instance.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
class RemedyTermTimer {
	/**
	 * Constructor.
	 *
	 * @param TermTimerService     $timers The engine timer mapping.
	 * @param TermServiceInterface $terms  Stores the timer id on the instance.
	 */
	public function __construct(
		private readonly TermTimerService $timers,
		private readonly TermServiceInterface $terms,
	) {
	}//end __construct()

	/**
	 * Arm the timer of a freshly bound remedy term.
	 *
	 * @param array<string, mixed> $instance The remedy instance.
	 * @param int                  $days     How many calendar days it runs.
	 *
	 * @return array<string, mixed> The instance, with `engineTimerId` when a timer was armed.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	public function arm(array $instance, int $days): array {
		$timerId = $this->timers->armRemedy(instance: $instance, days: $days);
		$instanceId = (string)($instance['id'] ?? '');
		if ($timerId === null || $instanceId === '') {
			return $instance;
		}

		return ($this->terms->updateTermijnInstance(termInstanceId: $instanceId, patch: ['engineTimerId' => $timerId]) ?? $instance);
	}//end arm()
}//end class
