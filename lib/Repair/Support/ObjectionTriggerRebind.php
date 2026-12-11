<?php

/**
 * Dossiq ObjectionTriggerRebind
 *
 * One active objection-period trigger handed over to the remedy term of its
 * decision: the remedy term is bound when the case has none for that decision,
 * then the trigger's own timer is cancelled and the trigger switched off. A
 * trigger whose case type declares no remedy keeps its timer: it is reported,
 * and the drain of the old schema waits until none is left.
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCA\Dossiq\Service\TermKind;
use Throwable;

/**
 * Hands one objection-period trigger to the remedy term.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
final class ObjectionTriggerRebind {
	/**
	 * The decision already had a remedy term.
	 */
	public const KEPT = 'kept';

	/**
	 * A remedy term was bound.
	 */
	public const BOUND = 'bound';

	/**
	 * No remedy term could be bound; the trigger keeps its timer.
	 */
	public const UNBOUND = 'unbound';

	/**
	 * Constructor.
	 *
	 * @param TermServiceInterface       $terms     The case's term instances.
	 * @param CaseRemedy                 $remedies  Binds the remedy term of a decision.
	 * @param DecisionDocumentRepository $decisions Reads the decision a trigger names, for its case.
	 * @param FlowTimerEngine            $timers    Cancels the trigger's own timer.
	 */
	public function __construct(
		private readonly TermServiceInterface $terms,
		private readonly CaseRemedy $remedies,
		private readonly DecisionDocumentRepository $decisions,
		private readonly FlowTimerEngine $timers,
	) {
	}//end __construct()

	/**
	 * Hand one trigger to the remedy term of its decision.
	 *
	 * @param array<string, mixed> $trigger The active trigger.
	 *
	 * @return string KEPT, BOUND or UNBOUND; on KEPT and BOUND the caller switches the trigger off.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	public function rebind(array $trigger): string {
		$triggerId = (string)($trigger['id'] ?? ($trigger['uuid'] ?? ''));
		$decisionId = trim((string)($trigger['decisionId'] ?? ''));
		$caseId = $this->caseOf(decisionId: $decisionId);
		if ($triggerId === '' || $caseId === '') {
			return self::UNBOUND;
		}

		$outcome = self::KEPT;
		if ($this->hasRemedyTerm(caseId: $caseId, decisionId: $decisionId) === false) {
			$outcome = $this->bind(caseId: $caseId, decisionId: $decisionId, announcedOn: (string)($trigger['announcementDate'] ?? ''));
		}

		if ($outcome !== self::UNBOUND) {
			$this->timers->cancel(subjectUuid: $triggerId, reason: 'The decision runs its remedy term', logContext: ['trigger' => $triggerId]);
		}

		return $outcome;
	}//end rebind()

	/**
	 * The case of the decision, or '' when it cannot be read.
	 *
	 * @param string $decisionId The decision.
	 *
	 * @return string The case id.
	 */
	private function caseOf(string $decisionId): string {
		if ($decisionId === '') {
			return '';
		}

		try {
			return trim((string)(($this->decisions->find($decisionId) ?? [])['caseId'] ?? ''));
		} catch (Throwable) {
			return '';
		}
	}//end caseOf()

	/**
	 * Whether the case runs a remedy term for this decision already.
	 *
	 * @param string $caseId     The case.
	 * @param string $decisionId The decision.
	 *
	 * @return bool
	 */
	private function hasRemedyTerm(string $caseId, string $decisionId): bool {
		foreach ($this->terms->instancesForCase(caseId: $caseId) as $instance) {
			if ((new TermKind())->ofInstance($instance) === TermKind::REMEDY && (string)($instance['decision'] ?? '') === $decisionId) {
				return true;
			}
		}

		return false;
	}//end hasRemedyTerm()

	/**
	 * Bind the remedy term from the day the decision was announced.
	 *
	 * @param string $caseId      The case.
	 * @param string $decisionId  The decision.
	 * @param string $announcedOn The announcement date the trigger recorded.
	 *
	 * @return string BOUND, or UNBOUND when the case type declares no remedy or the date does not read.
	 */
	private function bind(string $caseId, string $decisionId, string $announcedOn): string {
		if (trim($announcedOn) === '') {
			// Without the announcement day the term would restart today.
			return self::UNBOUND;
		}

		try {
			$bound = $this->remedies->bindTerm(caseId: $caseId, decisionId: $decisionId, sentOn: new DateTimeImmutable($announcedOn));
		} catch (Throwable) {
			return self::UNBOUND;
		}

		if ($bound === null) {
			return self::UNBOUND;
		}

		return self::BOUND;
	}//end bind()
}//end class
