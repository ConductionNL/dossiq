<?php

/**
 * Dossiq assessed case controller (the Woo request case type is its configuration)
 *
 * REST API for WOO-specific case operations: per-document disclosure
 * assessment, deadline extension, and besluit assembly.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\AssessmentActs;
use OCA\Dossiq\Controller\Support\CaseChangeGate;
use OCA\Dossiq\Controller\Support\DecisionAssembly;
use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\Dossiq\Controller\Support\RedactionAssistActs;
use OCA\Dossiq\Controller\Support\TermExtensionActs;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Controller for WOO document assessment, deadline extension, besluit, and publication.
 *
 * The acts are AssessmentActs, TermExtensionActs, DecisionAssembly,
 * PublicationActs and RedactionAssistActs; this class answers the routes, the
 * signed-in check and the per-case mutation guard (CaseChangeGate).
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class AssessedCaseController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string                   $appName         The app name.
	 * @param IRequest                 $request         The request.
	 * @param IUserSession             $userSession     Current user session.
	 * @param CaseChangeGate           $changeGate      Refuses a caller who may not change the case.
	 * @param AssessmentActs           $assessments     The bulk write of the document assessments.
	 * @param TermExtensionActs        $termExtension   The term extension and its notice.
	 * @param DecisionAssembly         $decisions       The decision assembly.
	 * @param PublicationActs          $publications    Publish and withdraw, for the case's handler.
	 * @param RedactionAssistActs      $redactions      The assisted redaction proposal and its review.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly CaseChangeGate $changeGate,
		private readonly AssessmentActs $assessments,
		private readonly TermExtensionActs $termExtension,
		private readonly DecisionAssembly $decisions,
		private readonly PublicationActs $publications,
		private readonly RedactionAssistActs $redactions,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Bulk-upsert document assessments for a WOO case.
	 *
	 * @param string $id The case UUID
	 *
	 * @return JSONResponse Saved assessments and outstanding document count
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
	 * @spec openspec/specs/woo-refusal-grounds/spec.md#requirement-dossiq-validates-assessments-against-the-list-req-wrg-005
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function bulkAssess(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->changeGate->refusal(caseId: $id, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->assessments->bulkUpsert(caseId: $id, assessments: $this->jsonParam(name: 'assessments'));
	}//end bulkAssess()

	/**
	 * Extend the WOO deadline for a case.
	 *
	 * @param string $id The case UUID
	 *
	 * @return JSONResponse Updated deadline info
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-4
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function extendDeadline(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->changeGate->refusal(caseId: $id, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->termExtension->extend(caseId: $id, reason: $this->request->getParam('reason', ''));
	}//end extendDeadline()

	/**
	 * Assemble the formal WOO besluit for a case.
	 *
	 * @param string $id The case UUID
	 *
	 * @return JSONResponse Created decision with assessment summary
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function createDecision(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->changeGate->refusal(caseId: $id, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		$decisionData = $this->jsonParam(name: 'decision');

		// A chosen letter must be a document of this case, checked before anything is written.
		$letter = trim((string)$this->request->getParam('letter', ''));
		return $this->decisions->assemble(id: $id, choice: ['decisionData' => $decisionData, 'letter' => $letter]);
	}//end createDecision()

	/**
	 * A request parameter that may arrive as JSON text, decoded; unreadable text reads as an empty list.
	 *
	 * @param string $name The parameter.
	 *
	 * @return mixed The value, `[]` when absent.
	 */
	private function jsonParam(string $name): mixed {
		$value = $this->request->getParam($name, []);
		if (is_string($value) === true) {
			$value = json_decode($value, true) ?? [];
		}

		return $value;
	}//end jsonParam()

	/**
	 * Publish an assembled WOO decision to OpenCatalogi.
	 *
	 * A non-handler is refused with 403 and a case not at the publication step with 422, both in Dutch.
	 *
	 * @param string $id The case UUID
	 *
	 * @return JSONResponse `{available, reason?, publicationId?, publicationUrl?}`
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function publishDecision(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$response = $this->publications->requireHandlerToPublish(
			caseId: $id,
			user: $user,
			decisionId: (string)$this->request->getParam('decisionId', ''),
		);
		// One release with the declared case action as its successor (object-actions-declared-and-run 5.3).
		$response->addHeader('Deprecation', 'true');
		$response->addHeader('X-Dossiq-Successor', 'x-openregister-action.publish');

		return $response;
	}//end publishDecision()

	/**
	 * Withdraw (depublish) a previously published WOO decision.
	 *
	 * A non-handler is refused with 403 and a case with nothing published with 422, both in Dutch.
	 *
	 * @param string $id The case UUID
	 *
	 * @return JSONResponse `{available, reason?}`
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function withdrawPublication(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$response = $this->publications->requireHandlerToWithdraw(
			caseId: $id,
			user: $user,
			decisionId: (string)$this->request->getParam('decisionId', ''),
		);
		// One release with the declared case action as its successor (object-actions-declared-and-run 5.3).
		$response->addHeader('Deprecation', 'true');
		$response->addHeader('X-Dossiq-Successor', 'x-openregister-action.withdraw-publication');

		return $response;
	}//end withdrawPublication()

	/**
	 * Request an LLM-assisted redaction-span proposal for a document
	 * (woo-llm-anonymisation). ASSISTS the existing `WOORedactionService` —
	 * never replaces it, never publishes, never marks anything
	 * "anonymised". Always returns a proposal (rules-only when Hermiq is
	 * unavailable or fails) awaiting human review.
	 *
	 * @param string $id The case UUID
	 * @param string $documentRef The document UUID
	 *
	 * @return JSONResponse The proposal `{spans, source, llmAvailable, llmError?, status}`
	 *
	 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-2-4
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function proposeRedaction(string $id, string $documentRef): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->changeGate->refusal(caseId: $id, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->redactions->propose(
			document: ['caseId' => $id, 'documentRef' => $documentRef],
			user: $user,
			text: (string)$this->request->getParam('text', ''),
		);
	}//end proposeRedaction()

	/**
	 * Record a human reviewer's approve/reject decision on a pending
	 * redaction proposal. On approve, hands the reviewed spans to the
	 * EXISTING, unchanged `WOORedactionService` pipeline as guidance — the
	 * redaction execution itself is entirely unaffected by this feature.
	 *
	 * @param string $id The case UUID
	 * @param string $documentRef The document UUID
	 *
	 * @return JSONResponse The updated proposal record
	 *
	 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-2-4
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function reviewRedactionProposal(string $id, string $documentRef): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->changeGate->refusal(caseId: $id, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->redactions->review(
			document: ['caseId' => $id, 'documentRef' => $documentRef],
			user: $user,
			review: ['decision' => (string)$this->request->getParam('decision', ''), 'spans' => $this->editedSpans()],
		);
	}//end reviewRedactionProposal()

	/**
	 * The spans a reviewer edited, or null when the request carries no list of them.
	 *
	 * @return array<int|string, mixed>|null
	 */
	private function editedSpans(): ?array {
		$spans = $this->request->getParam('spans', null);
		if (is_array($spans) === false) {
			return null;
		}

		return $spans;
	}//end editedSpans()
}//end class
