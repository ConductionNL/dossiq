<?php

/**
 * Dossiq status transitions: the status panel of a case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCP\IUserSession;

/**
 * The status panel of a case: where it is, and which moves are offered or withheld and why.
 *
 * Which moves are offered, and which are withheld and why, is ONE decision
 * about one transition asked several ways ({@see CaseDeclarations::offered()}).
 * The handler asks it together with what the current status declares, so both
 * are answered in one round trip.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseStatusPanel {

	/**
	 * Constructor.
	 *
	 * @param WorkflowTemplateLoader $templateLoader The workflow template the case runs on
	 * @param CaseDeclarations       $declarations   What the case declares about its status and its moves
	 * @param CaseMoveLedger         $ledger         Reads the case
	 * @param IUserSession           $userSession    The reader when none is named
	 */
	public function __construct(
		private readonly WorkflowTemplateLoader $templateLoader,
		private readonly CaseDeclarations $declarations,
		private readonly CaseMoveLedger $ledger,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The transitions available to a user on a case, with the status it is in.
	 *
	 * @param string      $caseId Case UUID
	 * @param string|null $userId Optional explicit user UID; defaults to the session's
	 *
	 * @return array{transitions: array<int, array<string, mixed>>, current: array<string, mixed>}
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function getAvailableTransitions(string $caseId, ?string $userId = null): array {
		$userId = ActingUser::uid(session: $this->userSession, explicit: $userId);
		$case = $this->ledger->load(caseId: $caseId);
		if ($case === null) {
			return ['transitions' => [], 'current' => []];
		}

		$currentId = (string)($case['status'] ?? '');
		$result = $this->panelFor(case: $case, currentId: $currentId);
		$transitions = $this->transitionsFor(case: $case);
		if ($transitions === null) {
			return $result;
		}

		$sorted = $this->declarations->offered(
			transitions: $transitions,
			case: $case,
			currentId: $currentId,
			userId: $userId,
		);

		$result['transitions'] = $sorted['transitions'];
		$result['withheld'] = $sorted['withheld'];

		return $result;
	}//end getAvailableTransitions()

	/**
	 * The transitions of the workflow a case runs on, or null when it runs on none.
	 *
	 * THE CASE, NOT ITS CASE TYPE: a case pinned to one of its case type's
	 * routes is offered that route's transitions.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<int|string, mixed>|null The transitions, or null without a template or a transition list.
	 */
	private function transitionsFor(array $case): ?array {
		$template = $this->templateLoader->getTemplateForCase(case: $case);
		if ($template === null) {
			return null;
		}

		$transitions = ($template['transitions'] ?? []);
		if (is_array($transitions) === false) {
			return null;
		}

		return $transitions;
	}//end transitionsFor()

	/**
	 * The status panel of a case, with no transitions offered or withheld yet.
	 *
	 * @param array<string, mixed> $case      The case.
	 * @param string               $currentId The status the case is in.
	 *
	 * @return array<string, mixed> The panel.
	 */
	private function panelFor(array $case, string $currentId): array {
		$declared = $this->declarations->panel(case: $case);

		return [
			'transitions' => [],
			// Always present: a caller that tested for the key would read an
			// absent list as "nothing is in the way".
			'withheld' => [],
			'current' => array_merge(
				['statusId' => $currentId],
				$this->declarations->statusFacts(statusTypeId: $currentId),
				['waitingOn' => $declared['waitingOn'], 'dwell' => $declared['dwell']],
			),
			'derivation' => $declared['derivation'],
		];
	}//end panelFor()
}//end class
