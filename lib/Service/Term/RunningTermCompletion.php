<?php

/**
 * Dossiq RunningTermCompletion
 *
 * Completes the running term instances of one kind on a case, optionally only
 * those bound for one decision. A remedy term completed by an objection lodged
 * in time is the first caller: a completed term breaches no more, so its
 * declared expiry acts never run.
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
use OCA\Dossiq\Service\TermKind;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Completes a case's running terms of one kind.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
class RunningTermCompletion {
	/**
	 * Statuses of a term that still runs.
	 *
	 * @var array<int, string>
	 */
	private const RUNNING = ['lopend', 'paused', 'verlengd'];

	/**
	 * Constructor.
	 *
	 * @param TermServiceInterface $terms  The case's term instances.
	 * @param LoggerInterface      $logger Logs a store that could not be asked.
	 */
	public function __construct(
		private readonly TermServiceInterface $terms,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Complete the running terms of a kind, those naming another decision excepted.
	 *
	 * A term that names no decision is completed too: it was bound before
	 * terms named their decision. A failure is logged and completes nothing.
	 *
	 * @param string $caseId     The case.
	 * @param string $kind       The term kind.
	 * @param string $decisionId The decision, '' for any.
	 * @param string $rationale  Why the term ended, as the timeline reads it.
	 *
	 * @return int How many terms were completed.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	public function complete(string $caseId, string $kind, string $decisionId, string $rationale): int {
		$completed = 0;
		try {
			foreach ($this->terms->instancesForCase(caseId: $caseId) as $instance) {
				$completed += $this->completeIfMatching(instance: $instance, match: ['kind' => $kind, 'decisionId' => $decisionId], rationale: $rationale);
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq termijn: running terms could not be completed',
				['case' => $caseId, 'kind' => $kind, 'error' => $e->getMessage()]
			);
		}

		return $completed;
	}//end complete()

	/**
	 * Complete one instance when it is a running term of the kind, for the decision or for none named.
	 *
	 * @param array<string, mixed>                    $instance  The instance.
	 * @param array{kind: string, decisionId: string} $match     The kind and the decision, '' for any.
	 * @param string                                  $rationale Why the term ended.
	 *
	 * @return int 1 when it was completed, else 0.
	 *
	 * @throws Throwable When the completion cannot be written.
	 */
	private function completeIfMatching(array $instance, array $match, string $rationale): int {
		if ($this->matches(instance: $instance, kind: $match['kind'], decisionId: $match['decisionId']) === false) {
			return 0;
		}

		$this->terms->markTermijnCompleted(termInstanceId: (string)($instance['id'] ?? ''), rationale: $rationale);
		return 1;
	}//end completeIfMatching()

	/**
	 * Whether an instance is a running term of the kind, for the decision or for none named.
	 *
	 * @param array<string, mixed> $instance   The instance.
	 * @param string               $kind       The kind.
	 * @param string               $decisionId The decision, '' for any.
	 *
	 * @return bool
	 */
	private function matches(array $instance, string $kind, string $decisionId): bool {
		$named = trim((string)($instance['decision'] ?? ''));

		return (new TermKind())->ofInstance($instance) === $kind
			&& in_array((string)($instance['status'] ?? ''), self::RUNNING, true) === true
			&& ($decisionId === '' || $named === '' || $named === $decisionId);
	}//end matches()
}//end class
