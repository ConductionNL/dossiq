<?php

/**
 * Dossiq RemedyExpiryActs
 *
 * What happens when a remedy term runs out, as the case type declares it on
 * its remedy (`onExpiry`). The list of acts is closed and lives here: a
 * package names acts, it does not ship code. The first act is
 * `archiveDecision`: the decision the remedy instance was bound for moves to
 * archived through its own lifecycle, not by a direct write. An objection
 * lodged in time completes the remedy instance, so no breach fires and no act
 * runs.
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

use OCA\Dossiq\Kernel\Contracts\TermExpiryActsInterface;
use OCA\Dossiq\Service\DecisionLifecycleService;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\TermKind;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Runs a remedy term's declared expiry acts on its breach.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
class RemedyExpiryActs implements TermExpiryActsInterface {
	/**
	 * Archive the decision the remedy term was bound for.
	 */
	public const ARCHIVE_DECISION = 'archiveDecision';

	/**
	 * The closed list of acts a remedy may declare.
	 *
	 * @var array<int, string>
	 */
	public const ACTS = [self::ARCHIVE_DECISION];

	/**
	 * Constructor.
	 *
	 * @param CaseRemedy         $remedies  What the case's case type declares on its remedy.
	 * @param DecisionLifecycleService $decisions Archives a decision through its lifecycle.
	 * @param LoggerInterface    $logger    Logs an act that failed.
	 */
	public function __construct(
		private readonly CaseRemedy $remedies,
		private readonly DecisionLifecycleService $decisions,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run the declared acts when a remedy term ran out; any other kind runs nothing.
	 *
	 * @param array<string, mixed> $instance The term instance, already marked exceeded.
	 *
	 * @return array<int, string> The acts that ran.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	#[Override]
	public function onBreach(array $instance): array {
		$caseId = trim((string)($instance['case'] ?? ''));
		$decisionId = trim((string)($instance['decision'] ?? ''));
		if ((new TermKind())->ofInstance($instance) !== TermKind::REMEDY || $caseId === '' || $decisionId === '') {
			return [];
		}

		$ran = [];
		foreach ($this->declaredFor(caseId: $caseId) as $act) {
			if ($act === self::ARCHIVE_DECISION && $this->archive(decisionId: $decisionId) === true) {
				$ran[] = $act;
			}
		}

		return $ran;
	}//end onBreach()

	/**
	 * The acts the case's case type declares on its remedy.
	 *
	 * A remedy that cannot be read throws on: TermExpiryActsListener logs the
	 * failed expiry acts of the term with the reason, so an unreadable case
	 * type is not mistaken for a case type that declares nothing.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, string> The acts.
	 */
	private function declaredFor(string $caseId): array {
		return $this->remedies->declarationOf(caseId: $caseId)['onExpiry'];
	}//end declaredFor()

	/**
	 * Archive the decision through its lifecycle; a refusal is logged.
	 *
	 * @param string $decisionId The decision.
	 *
	 * @return bool True when archived.
	 */
	private function archive(string $decisionId): bool {
		try {
			$this->decisions->archive($decisionId);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq remedy: archiving the decision after its remedy term failed',
				['decisionId' => $decisionId, 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end archive()
}//end class
