<?php

/**
 * Asking decidiq to walk the approval a gated act waits for.
 *
 * {@see ApprovalGate} refuses a gated act until decidiq reports the approval
 * granted, and refuses it too while no approval has been asked for. This is the
 * other half: the handler asks, decidiq starts the walk, and the case records
 * which decidiq decision the act now waits on.
 *
 * 🔴 IT STARTS THE WALK AND KEEPS THE LINK, NOTHING ELSE. decidiq chooses the
 * approvers, holds the route and decides when it is done. What dossiq stores
 * is the act and the decidiq id (ADR-011), so there is never a second record of
 * who signed that could disagree with the first.
 *
 * 🔴 A DECIDIQ THAT CANNOT BE REACHED IS A REFUSAL WITH A STATUS. The raise
 * already fails closed and throws; this turns that into a 503 the handler can
 * read and retry, rather than a 500 that reads as a broken case (ADR-102).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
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
 * @spec openspec/specs/besluitvorming-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ApprovalRequestInterface;
use OCA\Dossiq\Service\CaseType\ApprovalGateDeclaration;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\Governance\GovernanceBodyReader;
use OCA\Dossiq\Service\Lifecycle\LoadsCaseOrRefuses;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use RuntimeException;
use Override;

/**
 * Raises the decidiq decision a gated act waits on, and links it to the case.
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md
 */
class ApprovalRequest implements ApprovalRequestInterface {

	use LoadsCaseOrRefuses {
		load as private foundCase;
	}

	/**
	 * Constructor.
	 *
	 * @param CaseStatusStore                   $store     Reads and writes the case.
	 * @param CaseTypeResolver                  $caseTypes The effective case type.
	 * @param ContractDecisionDelegationService $decisions The one seam that raises a decidiq decision.
	 * @param SettingsService                   $settings  The register and schema the case lives in.
	 * @param GovernanceBodyReader|null         $bodies    Asks decidiq whether the gate's governance body exists.
	 */
	public function __construct(
		private readonly CaseStatusStore $store,
		private readonly CaseTypeResolver $caseTypes,
		private readonly ContractDecisionDelegationService $decisions,
		private readonly SettingsService $settings,
		private readonly ?GovernanceBodyReader $bodies = null,
	) {
	}//end __construct()

	/**
	 * Ask decidiq for the approval one act of one case waits on.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $act    The gated act.
	 * @param string $userId Who is asking.
	 *
	 * @return array{act: string, decisionRef: string, raisedAt: string} The link that was recorded.
	 *
	 * @throws RefusedException When the case is gone, the act is not gated, or decidiq cannot be reached.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	#[Override]
	public function raise(string $caseId, string $act, string $userId): array {
		$case = $this->foundCase(caseId: $caseId);
		$gate = $this->gateOf(case: $case, act: $act);
		$this->refuseWithoutGovernanceBody(gate: $gate);
		$this->refuseAnUnknownGovernanceBody(gate: $gate);

		$decisionRef = $this->raiseDecision(case: $case, request: $gate + ['caseId' => $caseId, 'userId' => $userId]);

		return $this->recordReference(case: $case, link: ['act' => $gate['act'], 'decisionRef' => $decisionRef]);
	}//end raise()

	/**
	 * The approval gate the case type declares for the act.
	 *
	 * @param array<string, mixed> $case The case.
	 * @param string               $act  The gated act.
	 *
	 * @return array{act: string, decisionType: string, label: string} The gate.
	 *
	 * @throws RefusedException When the act is not gated.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	private function gateOf(array $case, string $act): array {
		$caseType = $this->caseTypes->effectiveCaseType(caseTypeId: trim((string)($case['caseType'] ?? '')));
		$gate = (new ApprovalGateDeclaration())->gateFor(caseType: $caseType, act: $act);
		if ($gate === []) {
			throw new RefusedException(
				rule: 'approval-not-declared',
				sentence: 'This act does not wait for an approval, so there is nothing to ask for.',
				status: RefusedException::STATUS_REFUSED,
			);
		}

		return $gate;
	}//end gateOf()

	/**
	 * Refuse a gate that names no governance body.
	 *
	 * Decidiq decides an approval under its governance body's domain. Raised
	 * without one it lands in the restricted domain, where it can never be
	 * decided, and the act would wait forever. So the ask is refused, naming
	 * the missing body (decision 30 Nov 2026, option a).
	 *
	 * @param array{act: string, decisionType: string, label: string, governanceBody?: string} $gate The gate.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the gate names no governance body.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	private function refuseWithoutGovernanceBody(array $gate): void {
		if (trim((string)($gate['governanceBody'] ?? '')) !== '') {
			return;
		}

		throw new RefusedException(
			rule: 'approval-governance-body-missing',
			sentence: 'This case type names no governance body for ' . $gate['label']
				. ', so decidiq could not decide it. Name the governance body on the approval gate of the case type.',
			status: RefusedException::STATUS_UNPROCESSABLE,
		);
	}//end refuseWithoutGovernanceBody()

	/**
	 * Refuse a gate whose governance body decidiq says it does not hold.
	 *
	 * A decision for an unknown body is left unhandled by decidiq, which the raise
	 * reads as an outage (503). A misconfigured case type is not an outage, so
	 * decidiq is asked first; only its explicit "not found" refuses. An absent
	 * or failing decidiq still falls through to the raise and its 503.
	 *
	 * @param array{act: string, decisionType: string, label: string, governanceBody?: string} $gate The gate.
	 *
	 * @return void
	 *
	 * @throws RefusedException When decidiq holds no such governance body.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	private function refuseAnUnknownGovernanceBody(array $gate): void {
		$bodyId = trim((string)($gate['governanceBody'] ?? ''));
		if ($this->bodies?->knownToDecidiq(bodyId: $bodyId) !== false) {
			return;
		}

		throw new RefusedException(
			rule: 'approval-governance-body-unknown',
			sentence: "The governance body '" . $bodyId . "' named for " . $gate['label']
				. ' does not exist in decidiq. Name an existing governance body on the approval gate of the case type.',
			status: RefusedException::STATUS_UNPROCESSABLE,
		);
	}//end refuseAnUnknownGovernanceBody()

	/**
	 * Raise the decidiq decision the gate waits on.
	 *
	 * @param array<string, mixed>                                                                             $case    The case.
	 * @param array{act: string, decisionType: string, label: string, governanceBody?: string, caseId: string, userId: string} $request The gate.
	 *
	 * @return string The decision reference.
	 *
	 * @throws RefusedException When decidiq cannot be reached.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	private function raiseDecision(array $case, array $request): string {
		['caseId' => $caseId, 'userId' => $userId] = $request;
		try {
			$decisionRef = $this->decisions->raiseDecision(
				refs: ['decisionType' => $request['decisionType'], 'externalReference' => $caseId],
				decision: [
					'subject' => [
						'subjectRegister' => $this->settings->getConfigValue('register'),
						'subjectSchema' => $this->settings->getConfigValue('case_schema'),
						'subjectId' => $caseId,
						'subjectLabel' => $request['label'] . ': ' . trim((string)($case['title'] ?? $caseId)),
					],
					'context' => ['actorId' => $userId, 'act' => $request['act']],
					'governanceBody' => (string)($request['governanceBody'] ?? ''),
				],
			);
		} catch (RuntimeException $e) {
			throw new RefusedException(
				rule: ApprovalGate::RULE_UNREADABLE,
				sentence: 'We could not reach the approval service, so ' . $request['label']
					. ' was not asked for. Try again shortly.',
				status: RefusedException::STATUS_INDETERMINATE,
				previous: $e,
			);
		}

		return $decisionRef;
	}//end raiseDecision()

	/**
	 * Record the decision reference on the case.
	 *
	 * @param array<string, mixed>                     $case The case.
	 * @param array{act: string, decisionRef: string} $link The gated act and the decision reference.
	 *
	 * @return array{act: string, decisionRef: string, raisedAt: string} The link that was recorded.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-a-case-is-gated-by-the-approval-outcome-decidiq-walks-req-dec-01
	 */
	private function recordReference(array $case, array $link): array {
		$raisedAt = (new DateTimeImmutable())->format('c');
		$case[ApprovalGateDeclaration::REFERENCES] = (new ApprovalGateDeclaration())->withReference(
			case: $case,
			act: $link['act'],
			decisionRef: $link['decisionRef'],
			raisedAt: $raisedAt,
		);
		$this->store->saveCase(case: $case);

		return $link + ['raisedAt' => $raisedAt];
	}//end recordReference()
}//end class
