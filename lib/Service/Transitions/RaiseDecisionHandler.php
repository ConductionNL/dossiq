<?php

/**
 * Dossiq raiseDecision action handler.
 *
 * Action config shape: `{type: 'raiseDecision', decisionType: '<slug>'}`.
 * Hands the case to the decision app as a delegated decision of the
 * configured type, through ContractDecisionDelegationService, so the next
 * step (a contract, a decision in decidiq) starts from the case without new
 * code per process. The decision app answers with a decision reference,
 * which the result carries.
 *
 * A failed hand-off never rolls back the transition: the result says it
 * failed and the log says why, so the hand-off can be retried.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Kernel\Contracts\RaiseDecisionHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Raises a delegated decision of a configured type for the case.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3-case-page
 */
class RaiseDecisionHandler implements RaiseDecisionHandlerInterface {

	/**
	 * Constructor.
	 *
	 * @param ContractDecisionDelegationService $decisions Raises the decision in the decision app
	 * @param LoggerInterface                            $logger    Logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContractDecisionDelegationService $decisions,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Raise the configured decision for the case.
	 *
	 * @param array<string, mixed> $actionConfig      The action: `decisionType`.
	 * @param array<string, mixed> $case              The case.
	 * @param array<string, mixed> $transitionContext The transition: `userId`, `transitionLabel`.
	 *
	 * @return ActionResult The decision reference, or why none was raised.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3-case-page
	 */
	#[Override]
	public function handle(array $actionConfig, array $case, array $transitionContext): ActionResult {
		$caseId = trim((string)($case['id'] ?? ($case['uuid'] ?? '')));
		if ($caseId === '') {
			return new ActionResult(succeeded: false, error: 'case_not_found');
		}

		$decisionType = trim((string)($actionConfig['decisionType'] ?? ''));
		if ($decisionType === '') {
			return new ActionResult(succeeded: false, error: 'decision_type_missing');
		}

		return $this->raise(
			request: ['caseId' => $caseId, 'decisionType' => $decisionType, 'caseTitle' => ($case['title'] ?? '')],
			transitionContext: $transitionContext
		);
	}//end handle()

	/**
	 * Raise the decision in decidiq and answer with its reference.
	 *
	 * @param array{caseId: string, decisionType: string, caseTitle: mixed}  $request           The case, the decision type and the case title.
	 * @param array<string, mixed>                                          $transitionContext The transition context (`userId`, `transitionLabel`).
	 *
	 * @return ActionResult The decision reference, or the failure.
	 */
	private function raise(array $request, array $transitionContext): ActionResult {
		try {
			$decisionRef = $this->raised(request: $request, transitionContext: $transitionContext);
		} catch (Throwable $e) {
			return $this->notRaised(request: $request, failure: $e);
		}

		return new ActionResult(succeeded: true, data: ['decisionRef' => $decisionRef, 'decisionType' => $request['decisionType']]);
	}//end raise()

	/**
	 * Ask the decision engine to raise the decision on the case.
	 *
	 * @param array{caseId: string, decisionType: string, caseTitle: mixed} $request           The case, the decision type and the case title.
	 * @param array<string, mixed>                                         $transitionContext The acting user and the transition label.
	 *
	 * @return mixed The decision reference.
	 */
	private function raised(array $request, array $transitionContext): mixed {
		return $this->decisions->raiseDecision(
			refs: ['decisionType' => $request['decisionType'], 'externalReference' => $request['caseId']],
			decision: [
				'subject' => [
					'subjectRegister' => 'dossiq',
					'subjectSchema' => 'case',
					'subjectId' => $request['caseId'],
					'subjectLabel' => (string)$request['caseTitle'],
				],
				'context' => ['actorId' => (string)($transitionContext['userId'] ?? ''), 'transition' => (string)($transitionContext['transitionLabel'] ?? '')],
			]
		);
	}//end raised()

	/**
	 * Log a decision that could not be raised and answer it as failed.
	 *
	 * @param array{caseId: string, decisionType: string, caseTitle: mixed} $request The case, the decision type and the case title.
	 * @param Throwable                                                    $failure What the decision engine threw.
	 *
	 * @return ActionResult
	 */
	private function notRaised(array $request, Throwable $failure): ActionResult {
		$this->logger->error(
			'RaiseDecisionHandler: the decision could not be raised',
			['exception' => $failure->getMessage(), 'case' => $request['caseId'], 'decisionType' => $request['decisionType']]
		);

		return new ActionResult(succeeded: false, error: 'raise_decision_failed');
	}//end notRaised()
}//end class
