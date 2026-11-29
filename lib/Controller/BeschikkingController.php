<?php

/**
 * Dossiq Beschikking Controller.
 *
 * REST surface for the beschikking lifecycle:
 *
 *  - POST  /api/beschikkingen                     (compose, status -> ontwerp)
 *  - GET   /api/beschikkingen/{id}                (read)
 *  - PATCH /api/beschikkingen/{id}                (field edit; immutable once ondertekend)
 *  - PATCH /api/beschikkingen/{id}/akkoord        (mandaat approval)
 *  - PATCH /api/beschikkingen/{id}/onderteken     (TSP signing)
 *  - PATCH /api/beschikkingen/{id}/verzend        (Berichtenbox delivery)
 *  - GET   /api/beschikkingen/{id}/audit-pakket   (verifiable ZIP export)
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

use OCA\Dossiq\Controller\Support\ComposeRequestBody;
use OCA\Dossiq\Controller\Support\JsonRequestBody;
use OCA\Dossiq\Controller\Support\RequiresSignedInUid;
use OCA\Dossiq\Controller\Support\TranslatesRefusals;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\BeschikkingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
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
 * Controller for beschikking lifecycle endpoints.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
 */
class BeschikkingController extends Controller {
	use RequiresSignedInUid;
	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The HTTP request.
	 * @param BeschikkingServiceInterface $decisionService The beschikking service.
	 * @param IUserSession $userSession The current session.
	 * @param LoggerInterface $logger The logger.
	 * @param CaseAccessGuardInterface $accessGuard Per-case access: read for the chain, mutation for issuing a successor.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly BeschikkingServiceInterface $decisionService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly CaseAccessGuardInterface $accessGuard,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The beschikkingen of a case in issue order, each saying whether it is in
	 * force, replaced (and by which number) or a draft (board DqZaakBesluiten
	 * "Beschikkingen van deze zaak").
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse `{results}`; 401 anonymous, 403 without read access to the case, 500 when the read fails.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	public function chain(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->accessGuard->hasCaseReadAccess(caseId: $id, user: $user) === false) {
			return new JSONResponse(['error' => 'You may not read this case'], Http::STATUS_FORBIDDEN);
		}

		try {
			return new JSONResponse(['results' => $this->decisionService->chainOf(caseId: $id)]);
		} catch (Throwable $failure) {
			$this->logger->error(
				'BeschikkingController: reading the chain failed',
				['exception' => $failure->getMessage(), 'caseId' => $id],
			);

			return new JSONResponse(['error' => 'Could not complete the request'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end chain()

	/**
	 * Compose a new beschikking from zaakdata. [T05]
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T05
	 * @spec openspec/changes/method-decomposition/tasks.md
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
	 * Compose a beschikking for a case and answer it, or the refusal or failure.
	 *
	 * @param string $caseId The case.
	 * @param array{templateId: string|null, merged: array} $compose The template, or null, and the fields to set on
	 *                                                              the beschikking.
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
	 * Read a beschikking. [T06]
	 *
	 * @param string $id The beschikking UUID.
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
				return new JSONResponse(['error' => 'Beschikking not found'], Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse($decision);
		} catch (\Throwable $e) {
			return $this->fail(op: 'show', e: $e);
		}
	}//end show()

	/**
	 * Field-edit a beschikking (ontwerp only for content fields). [T11]
	 *
	 * @param string $id The beschikking UUID.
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
	 * @param string $id The beschikking UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T07
	 */
	public function akkoord(string $id): JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$approvedBy = $uid;

		try {
			$result = $this->decisionService->akkoord($id, $approvedBy);
			return new JSONResponse($result);
		} catch (RefusedException $e) {
			return $this->refused(op: 'approved', e: $e);
		} catch (RuntimeException $e) {
			return $this->mapRuntime(op: 'approved', e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: 'approved', e: $e);
		}
	}//end akkoord()

	/**
	 * Ask filinq to sign the beschikking. [T08]
	 *
	 * @param string $id The beschikking UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T08
	 */
	public function onderteken(string $id): JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$body = (new JsonRequestBody())->read(request: $this->request);
		$tspProvider = (string)($body['tspProvider'] ?? '');
		if ($tspProvider === '') {
			return new JSONResponse(['error' => 'tspProvider is required'], Http::STATUS_BAD_REQUEST);
		}

		try {
			// 202: filinq took the request; the decision is signed when filinq concludes it.
			$result = $this->decisionService->onderteken($id, $tspProvider, $uid);
			return new JSONResponse($result, Http::STATUS_ACCEPTED);
		} catch (RefusedException $e) {
			// The coordinator seat, and anything else that refuses with a rule
			// rather than a sentinel. Caught BEFORE RuntimeException, which
			// RefusedException extends: the other order would answer every
			// refusal with mapRuntime()'s default 500.
			return $this->refused(op: 'onderteken', e: $e);
		} catch (RuntimeException $e) {
			return $this->mapRuntime(op: 'onderteken', e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: 'onderteken', e: $e);
		}
	}//end onderteken()

	/**
	 * Send the beschikking to the requester; refused when no transport took it. [T09]
	 *
	 * @param string $id The beschikking UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
	 */
	public function verzend(string $id): JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$result = $this->decisionService->verzend($id, $uid);
			return new JSONResponse($result);
		} catch (RefusedException $e) {
			// No transport took the beschikking: the refusal carries why, and
			// the decision is still signed. Caught before RuntimeException,
			// which RefusedException extends.
			return $this->refused(op: 'verzend', e: $e);
		} catch (RuntimeException $e) {
			return $this->mapRuntime(op: 'verzend', e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: 'verzend', e: $e);
		}
	}//end verzend()

	/**
	 * Export the verifiable audit-pakket ZIP. [T10]
	 *
	 * @param string $id The beschikking UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T10
	 */
	public function auditPakket(string $id): DataDownloadResponse|JSONResponse {
		$uid = $this->requireUser();
		if ($uid === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$zip = $this->decisionService->exportAuditPacket($id);
			$this->logger->info(
				'BeschikkingController: audit-pakket export',
				['decisionId' => $id, 'door' => $uid],
			);
			return new DataDownloadResponse(
				$zip,
				'audit-pakket-' . $id . '.zip',
				'application/zip',
			);
		} catch (RuntimeException $e) {
			return $this->mapRuntime(op: 'auditPakket', e: $e);
		} catch (\Throwable $e) {
			return $this->fail(op: 'auditPakket', e: $e);
		}
	}//end auditPakket()

	// ------------------------------------------------------------------
	// Internal helpers
	// ------------------------------------------------------------------

	/**
	 * Issue a successor to the beschikking `{id}`.
	 *
	 * Body: `decisionType` (`amendment` or `withdrawal`), and optionally
	 * `rationale`, `decision`, `addressee` and `templateId`.
	 *
	 * @param string $id The beschikking being corrected or withdrawn.
	 *
	 * @return JSONResponse 201 with the successor; 401, 403, 404, 409 or 422 otherwise.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/method-decomposition/tasks.md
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
	 * @param string $id The original beschikking id.
	 *
	 * @return JSONResponse
	 */
	private function successorFailure(Throwable $failure, string $id): JSONResponse {
		$this->logger->error(
			'BeschikkingController: successor failed',
			['exception' => $failure->getMessage(), 'beschikkingId' => $id],
		);

		return new JSONResponse(['error' => 'Could not complete the request'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end successorFailure()

	/**
	 * Refuse a successor to an anonymous caller, for a beschikking that does not exist, or whose case the user may not change.
	 *
	 * @param string $id The original beschikking id.
	 *
	 * @return JSONResponse|null The refusal, or null when the successor may be issued.
	 *
	 * @throws Throwable When the original or its case access cannot be read; successor() answers it as a 500.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function successorRefusal(string $id): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$original = $this->decisionService->find($id);
		if ($original === null) {
			return new JSONResponse(['error' => 'Beschikking not found'], Http::STATUS_NOT_FOUND);
		}

		$caseId = (string)($original['caseId'] ?? '');
		if ($caseId === '' || $this->accessGuard->hasCaseMutationAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'You may not change this case'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end successorRefusal()

	/**
	 * Issue the successor of a beschikking from the request body.
	 *
	 * @param string $id The original beschikking id.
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

		$message = $this->runtimeMessage(code: $code);

		$this->logger->info('BeschikkingController: ' . $op . ' rejected', ['code' => $code]);
		return new JSONResponse(['error' => $message], $status);
	}//end mapRuntime()

	/**
	 * The HTTP status a domain refusal code answers with.
	 *
	 * @param string $code The refusal code.
	 *
	 * @return int The status.
	 */
	private function runtimeStatus(string $code): int {
		return match ($code) {
			'not_found' => Http::STATUS_NOT_FOUND,
			'mandaat_insufficient' => Http::STATUS_FORBIDDEN,
			'immutable' => Http::STATUS_CONFLICT,
			'invalid_transition' => Http::STATUS_CONFLICT,
			'zaakId_required' => Http::STATUS_BAD_REQUEST,
			// Signing through filinq (signing-through-filinq).
			'signing_unavailable' => Http::STATUS_SERVICE_UNAVAILABLE,
			'signing_in_progress' => Http::STATUS_CONFLICT,
			default => Http::STATUS_INTERNAL_SERVER_ERROR,
		};
	}//end runtimeStatus()

	/**
	 * The message a domain refusal code answers with.
	 *
	 * @param string $code The refusal code.
	 *
	 * @return string The message.
	 */
	private function runtimeMessage(string $code): string {
		return match ($code) {
			'not_found' => 'Beschikking not found',
			'mandaat_insufficient' => 'Insufficient mandaat for this decision',
			'immutable' => 'Beschikking is immutable in its current status',
			'invalid_transition' => 'Transition not allowed from the current status',
			'zaakId_required' => 'zaakId is required',
			'signing_unavailable' => 'Signing is not available: filinq must be installed, and its signing provider must offer the configured signature level',
			'signing_in_progress' => 'A signing request for this beschikking is open; wait until filinq concludes it',
			default => 'Could not complete the request',
		};
	}//end runtimeMessage()

	/**
	 * Log an unexpected failure and return a generic 500.
	 *
	 * @param string $op The operation name.
	 * @param \Throwable $e The exception.
	 *
	 * @return JSONResponse
	 */
	private function fail(string $op, \Throwable $e): JSONResponse {
		$this->logger->error(
			'BeschikkingController: ' . $op . ' failed',
			['exception' => $e->getMessage()],
		);
		return new JSONResponse(['error' => 'Could not complete the request'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end fail()
}//end class
