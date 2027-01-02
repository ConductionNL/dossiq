<?php

/**
 * Dossiq RedactionAssistActs
 *
 * Proposes redaction spans for a document and records the reviewer's verdict on a proposal.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\AnonymisationAssistServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ProposalDecision;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * The assisted redaction proposal and its review.
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class RedactionAssistActs {

	/**
	 * Constructor.
	 *
	 * @param AnonymisationAssistServiceInterface $anonymisationAssist Assisted redaction-span proposal service.
	 * @param LoggerInterface                        $logger              Logger.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly AnonymisationAssistServiceInterface $anonymisationAssist,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Propose the redaction spans for the posted text, answering a refusal or failure as JSON.
	 *
	 * @param array{caseId: string, documentRef: string} $document The case id and the document reference.
	 * @param IUser                                      $user     The reviewer.
	 * @param string                                     $text     The posted text.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function propose(array $document, IUser $user, string $text): JSONResponse {
		return $this->assistAnswer(
			call: fn (): array => $this->anonymisationAssist->proposeSpans(
				caseId: $document['caseId'],
				documentRef: $document['documentRef'],
				text: $text,
				userId: $user->getUID()
			),
			onFailure: fn (\RuntimeException $e): JSONResponse => $this->proposalFailed(document: $document, error: $e->getMessage())
		);
	}//end propose()

	/**
	 * Accept, edit or reject a proposal as the reviewer; a refusal answers its rule and status, a failure 400.
	 *
	 * @param array{caseId: string, documentRef: string} $document The case and the document.
	 * @param IUser                                      $user     The reviewer.
	 * @param array{decision: string, spans: array|null} $review   The decision, and the edited spans if any.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function review(array $document, IUser $user, array $review): JSONResponse {
		return $this->assistAnswer(
			call: fn (): array => $this->anonymisationAssist->reviewProposal(
				decision: new ProposalDecision(
					caseId: $document['caseId'],
					documentRef: $document['documentRef'],
					decision: $review['decision'],
					editedSpans: $review['spans'],
				),
				reviewerId: $user->getUID(),
			),
			onFailure: fn (\RuntimeException $e): JSONResponse => new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST)
		);
	}//end review()

	/**
	 * Answer an anonymisation assist call: its result, a refusal with its rule and status,
	 * a 400 for bad input, or what the failure handler makes of any other failure.
	 *
	 * @param callable(): array                         $call      The assist call.
	 * @param callable(\RuntimeException): JSONResponse $onFailure The answer to a failed call.
	 *
	 * @return JSONResponse
	 */
	private function assistAnswer(callable $call, callable $onFailure): JSONResponse {
		try {
			return new JSONResponse($call());
		} catch (RefusedException $e) {
			// Another reviewer's assessment (REQ-CRA-003): the rule and its status, not a 400.
			return new JSONResponse(['error' => $e->getRule(), 'message' => $e->getSentence()], $e->getStatus());
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\RuntimeException $e) {
			return $onFailure($e);
		}
	}//end assistAnswer()

	/**
	 * Log a failed redaction proposal and answer it as a bad request.
	 *
	 * @param array{caseId: string, documentRef: string} $document The case id and the document reference.
	 * @param string                                     $error    What went wrong.
	 *
	 * @return JSONResponse
	 */
	private function proposalFailed(array $document, string $error): JSONResponse {
		$this->logger->warning(
			'WOO redaction proposal failed: ' . $error,
			['app' => 'dossiq','caseId' => $document['caseId'], 'documentRef' => $document['documentRef']],
		);
		return new JSONResponse(['error' => $error], Http::STATUS_BAD_REQUEST);
	}//end proposalFailed()
}//end class
