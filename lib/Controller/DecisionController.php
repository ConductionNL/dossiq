<?php

/**
 * Dossiq Decision Controller.
 *
 * REST surface for the decision lifecycle:
 *
 *  - POST  /api/decisions                     (compose, status -> draft)
 *  - GET   /api/decisions/{id}                (read)
 *  - PATCH /api/decisions/{id}                (field edit; immutable once signed)
 *  - PATCH /api/decisions/{id}/approve        (mandate approval)
 *  - PATCH /api/decisions/{id}/sign           (TSP signing)
 *  - PATCH /api/decisions/{id}/send           (Berichtenbox delivery)
 *  - GET   /api/decisions/{id}/audit-package  (verifiable ZIP export)
 *
 * All endpoints require an authenticated user (#[NoAdminRequired]). Internal
 * exception messages are never returned to the client; static messages and
 * mapped HTTP statuses are used instead.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\AnswersDecisionRefusals;
use OCA\Dossiq\Controller\Support\AnswersUnexpectedFailures;
use OCA\Dossiq\Controller\Support\ComposeRequestBody;
use OCA\Dossiq\Controller\Support\JsonRequestBody;
use OCA\Dossiq\Controller\Support\RequiresSignedInUid;
use OCA\Dossiq\Controller\Support\TranslatesRefusals;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\DecisionLifecycleServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Controller for decision lifecycle endpoints.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
 */
class DecisionController extends Controller {
	use AnswersDecisionRefusals;
	use AnswersUnexpectedFailures;
	use RequiresSignedInUid;
	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The HTTP request.
	 * @param DecisionLifecycleServiceInterface $decisionService The decision service.
	 * @param IUserSession $userSession The current session.
	 * @param LoggerInterface $logger The logger.
	 * @param CaseAccessQuestionInterface $accessGuard Per-case mutation access, for issuing a successor.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DecisionLifecycleServiceInterface $decisionService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly CaseAccessQuestionInterface $accessGuard,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Compose a new decision from zaakdata. [T05]
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function create(): JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$body = (new JsonRequestBody())->read(request: $this->request);
		$caseId = (string)($body['caseId'] ?? '');
		$compose = new ComposeRequestBody(body: $body);
		$templateId = $compose->templateId();

		if ($caseId === '') {
			return new JSONResponse(['error' => 'zaakId is required'], Http::STATUS_BAD_REQUEST);
		}

		$merged = $compose->fields();

		return $this->composeDecision(caseId: $caseId, compose: ['templateId' => $templateId, 'merged' => $merged]);
	}//end create()

	/**
	 * Compose a decision for a case and answer it, or the refusal or failure.
	 *
	 * @param string $caseId The case.
	 * @param array{templateId: string|null, merged: array} $compose The template, or null, and the fields to set on
	 *                                                              the decision.
	 *
	 * @return JSONResponse
	 */
	private function composeDecision(string $caseId, array $compose): JSONResponse {
		try {
			$result = $this->decisionService->compose($caseId, $compose['templateId'], $compose['merged']);
			return new JSONResponse($result, Http::STATUS_CREATED);
		} catch (RefusedException $e) {
			// No number could be reserved (decision 167): a 503 the client may
			// retry, not the 500 the catch-all below would answer.
			return $this->refused(op: 'compose', e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: 'compose', e: $e);
		}
	}//end composeDecision()

	/**
	 * Read a decision. [T06]
	 *
	 * @param string $id The decision UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T06
	 */
	public function show(string $id): JSONResponse {
		if ($this->requireUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$decision = $this->decisionService->find($id);
			if ($decision === null) {
				return new JSONResponse(['error' => 'Decision not found'], Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse($decision);
		} catch (\Throwable $e) {
			return $this->fail(op: 'show', e: $e);
		}
	}//end show()

	/**
	 * Field-edit a decision (draft only for content fields). [T11]
	 *
	 * @param string $id The decision UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T11
	 */
	public function update(string $id): JSONResponse {
		if ($this->requireUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$updates = (new JsonRequestBody())->read(request: $this->request);
		// The number and both chain pointers are written by compose() and
		// issueSuccessor() only (REQ-BES-012), never by a field edit.
		unset($updates['id'], $updates['currentStatus'], $updates['reference'], $updates['supersedes'], $updates['supersededBy']);

		try {
			$result = $this->decisionService->updateFields($id, $updates);
			return new JSONResponse($result);
		} catch (RuntimeException $e) {
			return $this->mapRuntime(op: 'update', e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: 'update', e: $e);
		}
	}//end update()

	/**
	 * Grant mandaat-approval. [T07]
	 *
	 * @param string $id The decision UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T07
	 */
	public function approve(string $id): JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return $this->unauthenticated();
		}

		return $this->guarded(
			op: 'approved',
			action: fn (): JSONResponse => new JSONResponse($this->decisionService->akkoord($id, $uid)),
		);
	}//end approve()

	/**
	 * Ask filinq to sign the decision. [T08]
	 *
	 * @param string $id The decision UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T08
	 */
	public function sign(string $id): JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return $this->unauthenticated();
		}

		$tspProvider = $this->tspProvider();
		if ($tspProvider === '') {
			return new JSONResponse(['error' => 'tspProvider is required'], Http::STATUS_BAD_REQUEST);
		}

		$signer = ['tspProvider' => $tspProvider, 'uid' => $uid];
		return $this->guarded(op: 'sign', action: fn (): JSONResponse => $this->signatureRequest(id: $id, signer: $signer));
	}//end sign()

	/**
	 * Send the decision to the requester; refused when no transport took it. [T09]
	 *
	 * @param string $id The decision UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
	 */
	public function send(string $id): JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return $this->unauthenticated();
		}

		// A refusal means no transport took the decision: it carries why, and the decision stays signed.
		return $this->guarded(
			op: 'send',
			action: fn (): JSONResponse => new JSONResponse($this->decisionService->verzend($id, $uid)),
		);
	}//end send()

	/**
	 * Export the verifiable audit-package ZIP. [T10]
	 *
	 * @param string $id The decision UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T10
	 */
	public function auditPackage(string $id): DataDownloadResponse|JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return $this->unauthenticated();
		}

		try {
			return $this->packageDownload(id: $id, uid: $uid);
		} catch (RuntimeException $e) {
			return $this->mapRuntime(op: 'auditPackage', e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: 'auditPackage', e: $e);
		}
	}//end auditPackage()

	// ------------------------------------------------------------------
	// Internal helpers
	// ------------------------------------------------------------------

	/**
	 * The 401 answer of an action that needs a signed-in user.
	 *
	 * @return JSONResponse
	 */
	private function unauthenticated(): JSONResponse {
		return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
	}//end unauthenticated()

	/**
	 * Ask the service to sign the decision; 202 because filinq took the request and the
	 * decision is signed when filinq concludes it.
	 *
	 * @param string                                  $id     The decision UUID.
	 * @param array{tspProvider: string, uid: string} $signer The signing provider and the signatory.
	 *
	 * @return JSONResponse
	 */
	private function signatureRequest(string $id, array $signer): JSONResponse {
		return new JSONResponse(
			$this->decisionService->onderteken($id, $signer['tspProvider'], $signer['uid']),
			Http::STATUS_ACCEPTED,
		);
	}//end signatureRequest()

	/**
	 * The signing provider named in the request body, or '' when none is.
	 *
	 * @return string
	 */
	private function tspProvider(): string {
		$body = (new JsonRequestBody())->read(request: $this->request);
		return (string)($body['tspProvider'] ?? '');
	}//end tspProvider()

	/**
	 * Run one lifecycle action and answer its result, or the refusal or failure.
	 *
	 * RefusedException is caught before RuntimeException, which it extends: the
	 * other order would answer every refusal with mapRuntime()'s default 500.
	 *
	 * @param string   $op     The action's name, for the log.
	 * @param callable $action Answers the action's JSONResponse.
	 *
	 * @return JSONResponse
	 */
	private function guarded(string $op, callable $action): JSONResponse {
		try {
			return $action();
		} catch (RefusedException $e) {
			return $this->refused(op: $op, e: $e);
		} catch (RuntimeException $e) {
			return $this->mapRuntime(op: $op, e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: $op, e: $e);
		}
	}//end guarded()

	/**
	 * The audit package of a decision as a ZIP download.
	 *
	 * @param string $id  The decision UUID.
	 * @param string $uid The exporting user.
	 *
	 * @return DataDownloadResponse
	 */
	private function packageDownload(string $id, string $uid): DataDownloadResponse {
		$zip = $this->decisionService->exportAuditPacket($id);
		$this->logger->info('DecisionController: audit package export', ['decisionId' => $id, 'door' => $uid]);
		return new DataDownloadResponse($zip, 'audit-package-' . $id . '.zip', 'application/zip');
	}//end packageDownload()

	/**
	 * Issue a successor to the decision `{id}`.
	 *
	 * Body: `decisionType` (`amendment` or `withdrawal`), and optionally
	 * `rationale`, `decision`, `addressee` and `templateId`.
	 *
	 * @param string $id The decision being corrected or withdrawn.
	 *
	 * @return JSONResponse 201 with the successor; 401, 403, 404, 409 or 422 otherwise.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/decision-generation/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function successor(string $id): JSONResponse {
		try {
			// The refusal reads the original, so a read that fails is answered
			// here like any other failed successor, not left to the framework.
			$answer = $this->successorRefusal(id: $id);
			if ($answer !== null) {
				return $answer;
			}

			return $this->issueSuccessorOf(id: $id, body: $this->request->getParams());
		} catch (RefusedException $refusal) {
			return $this->refused(op: 'successor', e: $refusal);
		} catch (Throwable $failure) {
			return $this->successorFailure(failure: $failure, id: $id);
		}
	}//end successor()

	/**
	 * Log a failed successor and answer 500.
	 *
	 * @param Throwable $failure The failure.
	 * @param string $id The original decision id.
	 *
	 * @return JSONResponse
	 */
	private function successorFailure(Throwable $failure, string $id): JSONResponse {
		$this->logger->error(
			'DecisionController: successor failed',
			['exception' => $failure->getMessage(), 'decisionId' => $id],
		);

		return new JSONResponse(['error' => 'Could not complete the request'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end successorFailure()

	/**
	 * Refuse a successor to an anonymous caller, for a decision that does not exist, or whose case the user may not change.
	 *
	 * @param string $id The original decision id.
	 *
	 * @return JSONResponse|null The refusal, or null when the successor may be issued.
	 *
	 * @throws Throwable When the original or its case access cannot be read; successor() answers it as a 500.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function successorRefusal(string $id): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$original = $this->decisionService->find($id);
		if ($original === null) {
			return new JSONResponse(['error' => 'Decision not found'], Http::STATUS_NOT_FOUND);
		}

		$caseId = (string)($original['caseId'] ?? '');
		if ($caseId === '' || $this->accessGuard->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'You may not change this case'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end successorRefusal()

	/**
	 * Issue the successor of a decision from the request body.
	 *
	 * @param string $id The original decision id.
	 * @param array $body The request parameters.
	 *
	 * @return JSONResponse The created successor.
	 *
	 * @throws RefusedException When the successor is refused.
	 * @throws Throwable When issuing fails.
	 */
	private function issueSuccessorOf(string $id, array $body): JSONResponse {
		$reader = new JsonRequestBody();
		$successor = $this->decisionService->issueSuccessor(
			originalId: $id,
			kind: (string)($body['decisionType'] ?? ''),
			// The successor's content as the handler sent it, and nothing
			// else: the number, the pointers and the status are never read
			// from the body. A blank template keeps the original's.
			overrides: $reader->only(body: $body, fields: ['rationale', 'decision', 'addressee']),
			templateId: $reader->textOrNull(body: $body, field: 'templateId'),
		);

		return new JSONResponse($successor, Http::STATUS_CREATED);
	}//end issueSuccessorOf()

	/**
	 * Map a domain RuntimeException to a JSONResponse with an appropriate status.
	 *
	 * @param string $op The operation name (for logging).
	 * @param RuntimeException $e The exception.
	 *
	 * @return JSONResponse
	 */
	private function mapRuntime(string $op, RuntimeException $e): JSONResponse {
		$code = $e->getMessage();
		$status = $this->runtimeStatus(code: $code);

		$message = $this->refusalMessage(refusal: $e);

		$this->logger->info('DecisionController: ' . $op . ' rejected', ['code' => $code]);
		return new JSONResponse(['error' => $message], $status);
	}//end mapRuntime()

	/**
	 * Answer an OpenRegister refusal as such; log any other failure and return a generic 500.
	 *
	 * @param string $op The operation name.
	 * @param \Throwable $e The exception.
	 *
	 * @return JSONResponse
	 */
	private function fail(string $op, \Throwable $e): JSONResponse {
		// OpenRegister refusing the caller (403) or the record (400) is an answer, not a failure.
		return $this->unexpectedFailure(context: 'DecisionController: ' . $op, failure: $e, logger: $this->logger);
	}//end fail()
}//end class
