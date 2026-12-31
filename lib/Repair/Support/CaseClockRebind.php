<?php

/**
 * Dossiq CaseClockRebind
 *
 * One open case that ran its own deadline clock, moved onto its case type's
 * statutory term: a term instance is bound when it has none, its own timer is
 * cancelled, and a date that moved is recorded as a `rebound` event.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use OCA\Dossiq\Exception\NoTermDefinitionException;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCA\Dossiq\Service\Support\ReferencedUuid;
use OCA\Dossiq\Service\TermKind;

/**
 * Moves one case's own clock onto its statutory term.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */
final class CaseClockRebind {
	/**
	 * The case already had a statutory term; only its old timer was cancelled.
	 */
	public const KEPT = 'kept';

	/**
	 * A statutory term was bound.
	 */
	public const BOUND = 'bound';

	/**
	 * No statutory term could be bound: the case type resolves to no definition.
	 */
	public const UNBOUND = 'unbound';

	/**
	 * Constructor.
	 *
	 * @param TermServiceInterface          $terms      The case's term instances, and where one is created.
	 * @param TermResolutionInterface       $resolution Which definition the case gets.
	 * @param CaseTypeSlugResolverInterface $slugs      The case type uuid to its slug.
	 * @param IntakeTermStartInterface      $intake     When the term starts: at receipt.
	 * @param FlowTimerEngine               $timers     Cancels the case's own timer.
	 * @param string                        $timerSuffix The subject suffix of the case's own timer, e.g. `:dso`.
	 */
	public function __construct(
		private readonly TermServiceInterface $terms,
		private readonly TermResolutionInterface $resolution,
		private readonly CaseTypeSlugResolverInterface $slugs,
		private readonly IntakeTermStartInterface $intake,
		private readonly FlowTimerEngine $timers,
		private readonly string $timerSuffix,
	) {
	}//end __construct()

	/**
	 * Move one case onto its statutory term.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array{outcome: string, from: string, to: string} What happened, and the old and new date when it moved.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	public function rebind(array $case): array {
		$caseId = (string)($case['id'] ?? ($case['uuid'] ?? ''));
		$answer = ['outcome' => self::UNBOUND, 'from' => '', 'to' => ''];
		if ($caseId === '') {
			return $answer;
		}

		$this->timers->cancel(subjectUuid: $caseId.$this->timerSuffix, reason: 'The case runs its statutory term', logContext: ['case' => $caseId]);
		if ($this->hasStatutoryTerm(caseId: $caseId) === true) {
			return ['outcome' => self::KEPT] + $answer;
		}

		$instance = $this->bind(caseId: $caseId, case: $case);
		if ($instance === null) {
			return $answer;
		}

		return ['outcome' => self::BOUND] + $this->recordMove(case: $case, instance: $instance);
	}//end rebind()

	/**
	 * Whether the case already carries a statutory term instance.
	 *
	 * @param string $caseId The case id.
	 *
	 * @return bool
	 */
	private function hasStatutoryTerm(string $caseId): bool {
		foreach ($this->terms->instancesForCase(caseId: $caseId) as $instance) {
			if ((new TermKind())->ofInstance($instance) === TermKind::STATUTORY) {
				return true;
			}
		}

		return false;
	}//end hasStatutoryTerm()

	/**
	 * Bind the statutory term the case's own values resolve to.
	 *
	 * @param string               $caseId The case id.
	 * @param array<string, mixed> $case   The case.
	 *
	 * @return array<string, mixed>|null The instance, or null when the case type declares no term.
	 */
	private function bind(string $caseId, array $case): ?array {
		$uuid = new ReferencedUuid();
		$caseTypeId = $uuid->inReference(value: ($case['caseType'] ?? null));
		$slug = $this->slugs->toSlug(reference: $caseTypeId);
		if ($slug === '') {
			return null;
		}

		$context = [
			'organisation' => $uuid->inReference(value: ($case['competentAuthority'] ?? null)),
			'service' => $uuid->inReference(value: ($case['procedureType'] ?? null)),
			'priority' => $uuid->inReference(value: ($case['priority'] ?? null)),
			'caseTypeId' => $caseTypeId,
			'case' => $case,
		];
		try {
			return $this->terms->createTermijnInstance(
				$caseId,
				$slug,
				$this->intake->termStartFor(case: $case),
				$this->resolution->resolve(caseType: $slug, context: $context)
			);
		} catch (NoTermDefinitionException) {
			return null;
		}
	}//end bind()

	/**
	 * Record a `rebound` event when the term ends on another day than the case's old deadline.
	 *
	 * @param array<string, mixed> $case     The case, with its old `deadlineDate`.
	 * @param array<string, mixed> $instance The bound instance.
	 *
	 * @return array{from: string, to: string} The old and new date, both '' when nothing moved.
	 */
	private function recordMove(array $case, array $instance): array {
		$from = substr(trim((string)($case['deadlineDate'] ?? '')), 0, 10);
		$to = substr(trim((string)($instance['endDateCurrent'] ?? ($instance['endDateCalculated'] ?? ''))), 0, 10);
		$instanceId = (string)($instance['id'] ?? ($instance['uuid'] ?? ''));
		if ($from === '' || $to === '' || $from === $to || $instanceId === '') {
			return ['from' => '', 'to' => ''];
		}

		$move = ['from' => $from, 'to' => $to];
		$this->terms->recordEvent(event: self::reboundEvent(instanceId: $instanceId, move: $move));

		return $move;
	}//end recordMove()

	/**
	 * The term event that records the case's deadline moving onto the term's end.
	 *
	 * @param string                           $instanceId The term instance.
	 * @param array{from: string, to: string} $move       The old deadline and the term's end, Y-m-d.
	 *
	 * @return array<string, mixed> The event.
	 */
	private static function reboundEvent(string $instanceId, array $move): array {
		return [
			'termInstanceId' => $instanceId,
			'type' => 'rebound',
			'basis' => 'one-term-capability',
			'rationale' => sprintf('The case\'s own deadline %s is now the statutory term\'s end %s.', $move['from'], $move['to']),
			'daysImpact' => (int)round((strtotime($move['to']) - strtotime($move['from'])) / 86400),
		];
	}//end reboundEvent()
}//end class
