<?php

/**
 * Dossiq Case Relation (peer / relevanteAndereZaken) Controller
 *
 * Thin REST surface in front of {@see CaseRelationService}. Used by the case
 * detail view's "Gerelateerde zaken" section to list, create and remove typed
 * peer relations.
 *
 * Every endpoint is `#[NoAdminRequired]` and authenticated; per-object
 * authorization is enforced because {@see CaseRelationService} resolves both
 * cases through OpenRegister's ObjectService, which applies OR RBAC for the
 * session user — an unreadable case fails closed with `access_denied`. There
 * is therefore no IDOR: a user can only act on cases they can already read.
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
 * @spec openspec/specs/related-case-linking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFlowActionsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationDetailsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RelatedCaseStarterInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use RuntimeException;

/**
 * REST controller for typed peer case relations.
 *
 * @spec openspec/specs/related-case-linking/spec.md
 */
class CaseRelationController extends Controller {

	/**
	 * Map service guard reasons to HTTP status codes.
	 *
	 * @var array<string, int>
	 */
	private const REASON_STATUS = [
		'invalid_aard_relatie' => Http::STATUS_BAD_REQUEST,
		'missing_case_id' => Http::STATUS_BAD_REQUEST,
		'self_relation' => Http::STATUS_BAD_REQUEST,
		'duplicate' => Http::STATUS_CONFLICT,
		'hierarchy_overlap' => Http::STATUS_CONFLICT,
		'subject_taken' => Http::STATUS_CONFLICT,
		'subject_cycle' => Http::STATUS_CONFLICT,
		'access_denied' => Http::STATUS_FORBIDDEN,
		'case_type_required' => Http::STATUS_BAD_REQUEST,
		'case_type_not_found' => Http::STATUS_NOT_FOUND,
		'case_not_found' => Http::STATUS_NOT_FOUND,
		'storage_unavailable' => Http::STATUS_SERVICE_UNAVAILABLE,
		'start_failed' => Http::STATUS_INTERNAL_SERVER_ERROR,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Inbound request.
	 * @param CaseRelationServiceInterface $caseRelationService Backend service.
	 * @param IUserSession $userSession Current user session.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed).
	 * @param CaseRelationDetailsInterface $caseRelationDetails Number, case type, status and handler per related case.
	 * @param CaseFlowActionsInterface $flowActions The case's planned follow-ups, listed with `?planned=1`.
	 * @param RelatedCaseStarterInterface $starter Starts a related case (an escalation).
	 */
	public function __construct(
		IRequest $request,
		private readonly CaseRelationServiceInterface $caseRelationService,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly CaseRelationDetailsInterface $caseRelationDetails,
		private readonly CaseFlowActionsInterface $flowActions,
		private readonly RelatedCaseStarterInterface $starter,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List the typed peer relations of a case.
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsRead()`.
	 *
	 * This docblock used to read *"the service resolves the case through OR
	 * RBAC; an unreadable case yields an empty list"*. That was false. The
	 * refusal in `CaseRelationService` is correctly shaped but INERT: it keys
	 * off `find()` returning null, and OpenRegister's `PermissionHandler`
	 * returns `true` for a schema with no `authorization` block
	 * (`enforce_default_closed` defaults false) — and none of dossiq's 85
	 * schemas declares one. `find()` therefore never returned null for an
	 * existing case, so `access_denied` was unreachable. See
	 * ConductionNL/.github#372.
	 *
	 * @param string $caseId Case UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function list(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
			return $this->accessDenied();
		}

		$rows = $this->caseRelationDetails->describe(
			rows: $this->caseRelationService->listRelations(caseId: $caseId),
			canRead: fn (string $relatedId): bool => $this->caseAccessGuard->allowsRead(caseId: $relatedId, user: $user),
		);

		return new JSONResponse(['results' => $this->withPlanned(rows: $rows, caseId: $caseId)]);
	}//end list()

	/**
	 * The rows, plus the planned follow-ups when the request asks for them.
	 *
	 * @param array  $rows   The described relation rows.
	 * @param string $caseId Case UUID, already guarded.
	 *
	 * @return array The rows to answer with.
	 */
	private function withPlanned(array $rows, string $caseId): array {
		if ((string)$this->request->getParam('planned', '') !== '1') {
			return $rows;
		}

		return array_merge($rows, $this->caseRelationDetails->plannedRows(planned: $this->plannedOf(caseId: $caseId)));
	}//end withPlanned()

	/**
	 * The case's planned follow-ups, or none when flows cannot be read.
	 *
	 * @param string $caseId Case UUID, already guarded.
	 *
	 * @return array<int, array<string, mixed>> The planned rows.
	 */
	private function plannedOf(string $caseId): array {
		try {
			$planned = $this->flowActions->planned(caseId: $caseId);
		} catch (\Throwable $e) {
			return [];
		}

		return (array)($planned['results'] ?? []);
	}//end plannedOf()

	/**
	 * Create a typed peer relation between two cases.
	 *
	 * Expects JSON body `{ targetId, aardRelatie, toelichting? }`.
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsRead()` on BOTH the
	 * origin case (`$caseId`) and the target case, which is what this docblock
	 * always claimed the service did. It did not — see `list()` above for why
	 * the service-level refusal was inert.
	 *
	 * @param string $caseId Origin case UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function create(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->createRefusal(caseId: $caseId, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->addRelation(caseId: $caseId);
	}//end create()

	/**
	 * Start a case of another case type from this one, linked as its follow-up (an escalation).
	 *
	 * Starting a case from this one changes it (it gains a relation), so the caller
	 * must be allowed to change it; that is checked before anything is written.
	 *
	 * @param string $caseId The case it starts from.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse The new case with `linked` (201), or the refusal.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public function start(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user) === false) {
			return $this->accessDenied();
		}

		return $this->started(caseId: $caseId);
	}//end start()

	/**
	 * Start the follow-up case from the request's case type and title, answering 201 or the refusal.
	 *
	 * @param string $caseId The case it starts from.
	 *
	 * @return JSONResponse The new case with `linked` (201), or the refusal.
	 */
	private function started(string $caseId): JSONResponse {
		try {
			$created = $this->starter->start(
				caseId: $caseId,
				caseType: (string)$this->request->getParam('caseType', ''),
				title: (string)$this->request->getParam('title', ''),
			);
		} catch (RuntimeException $e) {
			$reason = $e->getMessage();

			return new JSONResponse(['ok' => false, 'reason' => $reason], (self::REASON_STATUS[$reason] ?? Http::STATUS_BAD_REQUEST));
		}

		return new JSONResponse($created, Http::STATUS_CREATED);
	}//end started()

	/**
	 * Refuse a relation without a target or nature (400), or between cases the caller cannot both read (403).
	 *
	 * @param string $caseId The case the relation starts from.
	 * @param IUser  $user   The caller.
	 *
	 * @return JSONResponse|null The refusal, or null when the relation may be added.
	 */
	private function createRefusal(string $caseId, IUser $user): ?JSONResponse {
		$targetId = (string)$this->request->getParam('targetId', '');
		$natureRelationship = (string)$this->request->getParam('aardRelatie', '');
		if ($targetId === '' || $natureRelationship === '') {
			return new JSONResponse(
				['ok' => false, 'reason' => 'missing_case_id', 'message' => 'targetId and aardRelatie are required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		if ($this->bothCasesReadable(caseId: $caseId, targetId: $targetId, user: $user) === false) {
			return $this->accessDenied();
		}

		return null;
	}//end createRefusal()

	/**
	 * Add the relation the request names, and answer 201, or the status its refusal maps to.
	 *
	 * @param string $caseId The case the relation starts from.
	 *
	 * @return JSONResponse
	 */
	private function addRelation(string $caseId): JSONResponse {
		$result = $this->caseRelationService->addRelation(
			caseId: $caseId,
			targetId: (string)$this->request->getParam('targetId', ''),
			natureRelationship: (string)$this->request->getParam('aardRelatie', ''),
			notes: $this->notesParam(),
		);

		return $this->relationAnswer(result: $result, okStatus: Http::STATUS_CREATED);
	}//end addRelation()

	/**
	 * The answer for a relation service result: its refusal status, or the status of the success.
	 *
	 * @param array<string, mixed> $result   The service result, with `ok` and, on a refusal, a `reason`.
	 * @param int                  $okStatus The HTTP status of a success.
	 *
	 * @return JSONResponse
	 */
	private function relationAnswer(array $result, int $okStatus): JSONResponse {
		if ($result['ok'] === false) {
			return new JSONResponse($result, (self::REASON_STATUS[$result['reason'] ?? ''] ?? Http::STATUS_BAD_REQUEST));
		}

		return new JSONResponse($result, $okStatus);
	}//end relationAnswer()

	/**
	 * The relation's notes as a string, or null when none were sent.
	 *
	 * @return string|null
	 */
	private function notesParam(): ?string {
		$notes = $this->request->getParam('notes', null);
		if ($notes === null) {
			return null;
		}

		return (string)$notes;
	}//end notesParam()

	/**
	 * Remove a typed peer relation between two cases (two-sided).
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsRead()` on both cases.
	 *
	 * @param string $caseId Origin case UUID.
	 * @param string $targetId Target case UUID.
	 * @param string $natureRelationship Relation type to remove.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function destroy(string $caseId, string $targetId, string $natureRelationship): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return $this->removeReadable(
			user: $user,
			relation: ['caseId' => $caseId, 'targetId' => $targetId, 'natureRelationship' => $natureRelationship]
		);
	}//end destroy()

	/**
	 * Remove the relation when the user may read both cases.
	 *
	 * @param IUser                                                              $user     The signed-in user.
	 * @param array{caseId: string, targetId: string, natureRelationship: string} $relation The origin case, the target
	 *                                                                                     case and the relation type.
	 *
	 * @return JSONResponse
	 */
	private function removeReadable(IUser $user, array $relation): JSONResponse {
		['caseId' => $caseId, 'targetId' => $targetId] = $relation;
		if ($this->bothCasesReadable(caseId: $caseId, targetId: $targetId, user: $user) === false) {
			return $this->accessDenied();
		}

		$result = $this->caseRelationService->removeRelation(
			caseId: $caseId,
			targetId: $targetId,
			natureRelationship: $relation['natureRelationship'],
		);

		return $this->relationAnswer(result: $result, okStatus: Http::STATUS_OK);
	}//end removeReadable()

	/**
	 * Whether the caller may read both ends of a relation.
	 *
	 * A relation is two-sided: writing or removing it touches both cases, so
	 * holding access to only one end is not enough. Both checks are evaluated
	 * against the same fail-closed guard.
	 *
	 * @param string $caseId Origin case UUID.
	 * @param string $targetId Target case UUID.
	 * @param IUser $user The authenticated user.
	 *
	 * @return bool True when both cases are readable by this user.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function bothCasesReadable(string $caseId, string $targetId, IUser $user): bool {
		if ($this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
			return false;
		}

		return $this->caseAccessGuard->allowsRead(caseId: $targetId, user: $user);
	}//end bothCasesReadable()

	/**
	 * The 403 for a caller who may not read a case of the relation.
	 *
	 * @return JSONResponse
	 */
	private function accessDenied(): JSONResponse {
		return new JSONResponse(
			['ok' => false, 'reason' => 'access_denied'],
			Http::STATUS_FORBIDDEN
		);
	}//end accessDenied()
}//end class
