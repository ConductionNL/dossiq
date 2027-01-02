<?php

/**
 * Dossiq DecisionSignatureRequest.
 *
 * Asking filinq to have one beschikking signed: the transition check, the
 * refusal while a request is still open, the seat a case type insists on,
 * and the `signing` record the decision waits under.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\People\CoordinatorRequirement;
use OCA\Dossiq\Service\Signing\DocumentSigningRequester;
use OCA\Dossiq\Service\DecisionMoves;
use RuntimeException;

/**
 * Asks filinq for the signature on a beschikking; signs nothing itself.
 *
 * Moved unchanged out of DecisionLifecycleService (method-decomposition slice 8fp),
 * which delegates `onderteken()` here.
 *
 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DecisionSignatureRequest {

	/**
	 * A signing request filinq took and has not concluded.
	 *
	 * @var string
	 */
	public const REQUESTED = 'requested';

	/**
	 * Constructor.
	 *
	 * @param DecisionMoves      $stateMachine     The state-machine guard.
	 * @param DecisionDocumentRepository    $repository       Beschikking persistence.
	 * @param CoordinatorRequirement   $coordinator      The second seat a case type may insist on before signing.
	 * @param DocumentSigningRequester $signingRequester Asks filinq for the signature.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DecisionMoves $stateMachine,
		private readonly DecisionDocumentRepository $repository,
		private readonly CoordinatorRequirement $coordinator,
		private readonly DocumentSigningRequester $signingRequester,
	) {
	}//end __construct()

	/**
	 * Ask filinq to have the beschikking signed. [T08]
	 *
	 * Nothing is signed here. Filinq takes the request, the signer signs in
	 * filinq's flow, and filinq concludes the request: SigningConclusionRecorder then
	 * moves the decision to signed, or marks the request not concluded. Until
	 * then the decision keeps its status and carries `signing.state = requested`.
	 * Filinq ends every request it took, at the latest after its expiry
	 * (`signing_request_expiry_days`, 30 by default), so no decision waits on it
	 * without end.
	 *
	 * @param string $decisionId  The beschikking UUID.
	 * @param string $tspProvider The provider the caller named; recorded, filinq chooses its own.
	 * @param string $signatory   The signer's Nextcloud UID.
	 *
	 * @return array<string, mixed> The beschikking, waiting on the signature.
	 *
	 * @throws RuntimeException invalid_transition; signing_in_progress while a request is open;
	 *                          signing_unavailable when filinq is absent or did not take the request.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function request(string $decisionId, string $tspProvider, string $signatory): array {
		$decision = $this->repository->requireDecision(decisionId: $decisionId);
		$this->assertRequestable(decisionId: $decisionId, decision: $decision);

		$answer = $this->askForSignature(decision: $decision, ids: ['decisionId' => $decisionId, 'signatory' => $signatory]);
		$decision['signing'] = $this->requestedState(answer: $answer, signer: ['tspProvider' => $tspProvider, 'signatory' => $signatory]);

		return $this->repository->save(decision: $decision);
	}//end request()

	/**
	 * Refuse a decision that cannot be sent for signing now.
	 *
	 * @param string               $decisionId The decision.
	 * @param array<string, mixed> $decision   The stored decision.
	 *
	 * @return void
	 *
	 * @throws RuntimeException invalid_transition; signing_in_progress while a request is open.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 */
	private function assertRequestable(string $decisionId, array $decision): void {
		if ($this->stateMachine->allowsMove(decisionId: $decisionId, nextStatus: 'signed') === false) {
			throw new RuntimeException('invalid_transition');
		}

		if ((string)($decision['signing']['state'] ?? '') === self::REQUESTED) {
			throw new RuntimeException('signing_in_progress');
		}

		// BEFORE THE SIGNATURE IS ASKED FOR, not after. A signature is minted at
		// a provider and countersigned onto the file; refusing afterwards would
		// leave a signed document behind a refused act, which is worse than
		// either outcome on its own.
		$this->coordinator->requireSeatFilled(caseId: (string)($decision['caseId'] ?? ''));
	}//end assertRequestable()

	/**
	 * Ask filinq to put the decision's document up for signing.
	 *
	 * @param array<string, mixed>                    $decision The stored decision.
	 * @param array{decisionId: string, signatory: string} $ids     The decision and the user who signs.
	 *
	 * @return array<string, mixed> filinq's answer, always a taken request.
	 *
	 * @throws RuntimeException signing_unavailable when filinq is absent or did not take the request.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 */
	private function askForSignature(array $decision, array $ids): array {
		['decisionId' => $decisionId, 'signatory' => $signatory] = $ids;
		$answer = $this->signingRequester->request(
			subjectId: $decisionId,
			subjectLabel: (string)($decision['reference'] ?? $decisionId),
			fileId: (string)(($decision['compositeContent']['fileId'] ?? '')),
			signerUserIds: [$signatory],
		);
		if ($answer['requested'] === false) {
			throw new RuntimeException('signing_unavailable');
		}

		return $answer;
	}//end askForSignature()

	/**
	 * The signing state a taken request leaves on the decision.
	 *
	 * @param array<string, mixed>                          $answer filinq's answer.
	 * @param array{tspProvider: string, signatory: string} $signer The trust service provider and the user who signs.
	 *
	 * @return array<string, string> The signing state.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 */
	private function requestedState(array $answer, array $signer): array {
		['tspProvider' => $tspProvider, 'signatory' => $signatory] = $signer;
		return [
			'state' => self::REQUESTED,
			'requestId' => $answer['requestId'],
			'requestedAt' => (new DateTimeImmutable())->format('c'),
			'level' => $answer['level'],
			'tspProvider' => $tspProvider,
			'signatory' => $signatory,
		];
	}//end requestedState()
}//end class
