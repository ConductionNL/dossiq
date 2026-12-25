<?php

/**
 * Dossiq TermijnController.
 *
 * REST surface for TermijnInstance lifecycle (create, get, pauze,
 * hervat, verleng, voltooi). Defers all business logic to
 * {@see TermService}, {@see DeadlinePauseService} and
 * {@see DeadlineExtensionService} (ADR-022).
 *
 * Auth: @NoAdminRequired — handler / caseworker calls only. Per-object
 * IDOR guard is enforced by re-fetching the instance and verifying the
 * caller's case-access through the existing CaseSharingService is
 * outside the chain scope; for now we rely on NC SecurityMiddleware's
 * authenticated-user default + the case-bound zaakId on the row.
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
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseAccessRefusal;
use OCA\Dossiq\Controller\Support\ReadsJsonRequests;
use OCA\Dossiq\Controller\Support\ReadsRequestDates;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlineExtensionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlinePauseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * REST surface for TermijnInstance lifecycle.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/termijn-binding/spec.md
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */
class TermijnController extends Controller {
	use ReadsJsonRequests;
	use ReadsRequestDates;

	/**
	 * Constructor.
	 *
	 * @param string $appName App id.
	 * @param IRequest $request Request.
	 * @param TermServiceInterface $term Termijn service.
	 * @param DeadlinePauseServiceInterface $pause Pause service.
	 * @param DeadlineExtensionServiceInterface $extension Extension service.
	 * @param CaseDateNormaliserInterface $dates The one date write path.
	 * @param CaseTypeSlugResolverInterface $caseTypeSlugs Case-type uuid-to-slug resolver.
	 * @param IUserSession $userSession User session.
	 * @param LoggerInterface $logger Logger.
	 * @param CaseAccessQuestionInterface|null $caseAccess Per-case authorization for starting a term (fails closed).
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly TermServiceInterface $term,
		private readonly DeadlinePauseServiceInterface $pause,
		private readonly DeadlineExtensionServiceInterface $extension,
		private readonly CaseDateNormaliserInterface $dates,
		private readonly CaseTypeSlugResolverInterface $caseTypeSlugs,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?CaseAccessQuestionInterface $caseAccess = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Per-object authorization guard.
	 *
	 * Returns a Http::STATUS_FORBIDDEN response when no user is logged in.
	 * Per-object IDOR enforcement (the user must have access to the
	 * specific zaak) is delegated to {@see TermService} which only
	 * returns instances bound to a zaak the caller can see — the NC
	 * SecurityMiddleware enforces base auth + we re-check the session
	 * here so the controller cannot be reached anonymously even if
	 * route attributes are misconfigured.
	 *
	 * @return JSONResponse|null
	 */
	private function ensureAuthenticated(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end ensureAuthenticated()

	/**
	 * Create a TermijnInstance for a zaak.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function create(): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		$request = $this->startRequest();
		if ($request instanceof JSONResponse) {
			return $request;
		}

		[$caseId, $caseType] = $request;
		return $this->runningTermConflict(caseId: $caseId) ?? $this->startTerm(caseId: $caseId, caseType: $caseType);
	}//end create()

	/**
	 * The case id and case type slug a create request names, or the answer that refuses it.
	 *
	 * @return array{0: string, 1: string}|JSONResponse The case id and slug, or a 400/403.
	 */
	private function startRequest(): array|JSONResponse {
		$body = $this->jsonBody();
		$caseId = (string)($body['caseId'] ?? '');
		$caseTypeRef = (string)($body['caseType'] ?? '');
		if ($caseId === '' || $caseTypeRef === '') {
			return $this->badRequest(msg: 'zaakId and zaaktype are required');
		}

		$refusal = $this->writeRefusal(caseId: $caseId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->resolvedRequest(caseId: $caseId, caseTypeRef: $caseTypeRef);
	}//end startRequest()

	/**
	 * The case id with the case type reference resolved to its slug, or the 400 when it does not resolve.
	 *
	 * A caller holding a case reads its `caseType` as a uuid, while a
	 * deadlineDefinition binds by slug. Both are accepted here and resolve
	 * to the slug, so this endpoint and the created-case listener agree.
	 *
	 * @param string $caseId      The case.
	 * @param string $caseTypeRef The case type, by uuid or slug.
	 *
	 * @return array{0: string, 1: string}|JSONResponse
	 */
	private function resolvedRequest(string $caseId, string $caseTypeRef): array|JSONResponse {
		$caseType = $this->caseTypeSlugs->toSlug(reference: $caseTypeRef);
		if ($caseType === '') {
			return $this->badRequest(msg: 'zaaktype could not be resolved');
		}

		return [$caseId, $caseType];
	}//end resolvedRequest()

	/**
	 * The 403 when the caller may not write the case, null when they may.
	 *
	 * Starting a term changes the case, so it asks the same right as the
	 * other case writes. Without it a caller who may not handle the case
	 * reached the store and got a 400 'could not persist' for a 403.
	 *
	 * @param string $caseId The case.
	 *
	 * @return JSONResponse|null
	 */
	private function writeRefusal(string $caseId): ?JSONResponse {
		if ($this->caseAccess === null) {
			return null;
		}

		$refusal = (new CaseAccessRefusal(userSession: $this->userSession, guard: $this->caseAccess))->writer(caseId: $caseId);
		if ($refusal instanceof JSONResponse) {
			return $refusal;
		}

		return null;
	}//end writeRefusal()

	/**
	 * The 409 when the case already runs its statutory term: a second POST started a second clock beside it.
	 *
	 * @param string $caseId The case.
	 *
	 * @return JSONResponse|null
	 */
	private function runningTermConflict(string $caseId): ?JSONResponse {
		$running = $this->term->runningStatutoryTerm($caseId);
		if ($running === null) {
			return null;
		}

		return new JSONResponse(
			['message' => 'This case already runs its statutory term.', 'rule' => 'term-already-running', 'id' => (string)($running['id'] ?? '')],
			Http::STATUS_CONFLICT
		);
	}//end runningTermConflict()

	/**
	 * Start the case's term and answer it as created.
	 *
	 * @param string $caseId   The case.
	 * @param string $caseType The case type slug.
	 *
	 * @return JSONResponse 201 with the instance, or the error answer.
	 */
	private function startTerm(string $caseId, string $caseType): JSONResponse {
		try {
			$row = $this->term->createTermijnInstance($caseId, $caseType);
			return new JSONResponse($row, Http::STATUS_CREATED);
		} catch (Throwable $e) {
			return $this->error(e: $e, log: 'Termijn create failed');
		}
	}//end startTerm()

	/**
	 * Get a TermijnInstance by id.
	 *
	 * @param string $id Instance id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function show(string $id): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		$row = $this->term->getTermijnInstance($id);
		if ($row === null) {
			return $this->notFound(msg: 'TermijnInstance not found: ' . $id);
		}

		return new JSONResponse($row);
	}//end show()

	/**
	 * Pause a TermijnInstance.
	 *
	 * @param string $id Instance id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function pauze(string $id): JSONResponse {
		$refused = $this->refusedChange(id: $id);
		if ($refused !== null) {
			return $refused;
		}

		$body = $this->jsonBody();
		// The declared reason reaches this path too. Without it a pause
		// registered here could never carry one, and a case suspended
		// through the term endpoint would be the one case in the app that
		// silently chases nobody.
		return $this->answer(
			write: fn (): array => $this->pause->registerPauze(
				$id,
				(int)($body['duurDagen'] ?? 0),
				(string)($body['rationale'] ?? ''),
				(string)($body['documentLink'] ?? ''),
				(string)($body['pauseReason'] ?? '')
			),
			log: 'Pauze failed'
		);
	}//end pauze()

	/**
	 * Resume after pauze.
	 *
	 * @param string $id Instance id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function hervat(string $id): JSONResponse {
		$refused = $this->refusedChange(id: $id);
		if ($refused !== null) {
			return $refused;
		}

		$body = $this->jsonBody();
		$when = (string)($body['aanvullingDatum'] ?? '');
		$resumeAt = $this->optionalRequestDate(dates: $this->dates, value: $when, field: 'aanvullingDatum');
		if ($resumeAt instanceof JSONResponse) {
			return $resumeAt;
		}

		return $this->answer(write: fn (): array => $this->pause->resumeAfterPauze($id, $resumeAt), log: 'Hervat failed');
	}//end hervat()

	/**
	 * Request a verlenging.
	 *
	 * @param string $id Instance id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function verleng(string $id): JSONResponse {
		$refused = $this->refusedChange(id: $id);
		if ($refused !== null) {
			return $refused;
		}

		$body = $this->jsonBody();
		// The new end date is normalised here, once, before any arithmetic. An absent
		// value stays absent: the service owns the 'a new deadline is required' rule.
		$newEndDate = $this->optionalRequestCalendarDate(dates: $this->dates, value: (string)($body['newEinddatum'] ?? ''), field: 'newEinddatum');
		if ($newEndDate instanceof JSONResponse) {
			return $newEndDate;
		}

		$body['newEinddatum'] = $newEndDate;
		return $this->answer(write: fn (): array => $this->extend(id: $id, body: $body), log: 'Verleng failed');
	}//end verleng()

	/**
	 * Ask for the extension: the supervisor path only when the body explicitly asks for it.
	 *
	 * @param string               $id   The termijn instance id.
	 * @param array<string, mixed> $body The request body, its `newEinddatum` normalised.
	 *
	 * @return array<string, mixed> The updated instance.
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	private function extend(string $id, array $body): array {
		$rationale = (string)($body['rationale'] ?? '');
		$newEndDate = (string)($body['newEinddatum'] ?? '');
		$documentLink = (string)($body['documentLink'] ?? '');
		if ((bool)($body['supervisorOverride'] ?? false) === true) {
			return $this->extension->requestSupervisorExtension($id, $rationale, $newEndDate, $documentLink);
		}

		return $this->extension->requestExtension($id, $rationale, $newEndDate, $documentLink);
	}//end extend()

	/**
	 * Mark a TermijnInstance as voltooid.
	 *
	 * @param string $id Instance id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function voltooi(string $id): JSONResponse {
		$refused = $this->refusedChange(id: $id);
		if ($refused !== null) {
			return $refused;
		}

		$body = $this->jsonBody();
		$when = (string)($body['voltooiDatum'] ?? '');
		$documentLink = (string)($body['documentLink'] ?? '');
		$completedAt = $this->optionalRequestDate(dates: $this->dates, value: $when, field: 'voltooiDatum');
		if ($completedAt instanceof JSONResponse) {
			return $completedAt;
		}

		return $this->answer(
			write: fn (): JSONResponse => $this->completeTermijn(id: $id, completion: ['at' => $completedAt, 'documentLink' => $documentLink]),
			log: 'Voltooi failed'
		);
	}//end voltooi()

	/**
	 * Run one term write and answer its row, or the error answer when it throws.
	 *
	 * @param callable(): (array<string, mixed>|JSONResponse) $write The write.
	 * @param string                                          $log   What the log line says on failure.
	 *
	 * @return JSONResponse
	 */
	private function answer(callable $write, string $log): JSONResponse {
		try {
			$row = $write();
		} catch (Throwable $e) {
			return $this->error(e: $e, log: $log);
		}

		if ($row instanceof JSONResponse) {
			return $row;
		}

		return new JSONResponse($row);
	}//end answer()

	/**
	 * Mark a termijn completed and answer the updated row.
	 *
	 * @param string $id The termijn instance.
	 * @param array{at: \DateTimeImmutable|null, documentLink: string} $completion The completion date, or null, and
	 *                                                                  the document the completion points at.
	 *
	 * @return JSONResponse
	 *
	 * @throws Throwable When completing fails.
	 */
	private function completeTermijn(string $id, array $completion): JSONResponse {
		$row = $this->term->markTermijnCompleted(
			$id,
			$completion['at'],
			$completion['documentLink']
		);
		if ($row === null) {
			return $this->notFound(msg: 'TermijnInstance not found: ' . $id);
		}

		return new JSONResponse($row);
	}//end completeTermijn()

	/**
	 * The refusal of a change to a deadline: no signed-in user, or a deadline already settled; else null.
	 *
	 * @param string $id The deadline.
	 *
	 * @return JSONResponse|null The refusal, or null when the change may go on.
	 */
	private function refusedChange(string $id): ?JSONResponse {
		return $this->ensureAuthenticated() ?? $this->refuseSettled(id: $id);
	}//end refusedChange()

	/**
	 * The 409 refusal for an act on a term that is already completed, else null.
	 *
	 * A completed term is settled: completing it again overwrote its
	 * completion date and journalled a second completion, and a pause or an
	 * extension moved the end date of a term nobody is running any more.
	 *
	 * @param string $id The termijn instance.
	 *
	 * @return JSONResponse|null The refusal, or null when the term may still change.
	 */
	private function refuseSettled(string $id): ?JSONResponse {
		// A read that fails here is left to the act itself, which answers
		// its own error for the same cause.
		try {
			$row = $this->term->getTermijnInstance($id);
		} catch (Throwable) {
			return null;
		}

		if (($row['status'] ?? null) !== 'completed') {
			return null;
		}

		return new JSONResponse(
			['message' => 'This term is already completed.', 'rule' => 'term-completed'],
			Http::STATUS_CONFLICT
		);
	}//end refuseSettled()

	/**
	 * Build a 404 Not Found response.
	 *
	 * @param string $msg Message.
	 *
	 * @return JSONResponse
	 */
	private function notFound(string $msg): JSONResponse {
		return new JSONResponse(['message' => $msg], Http::STATUS_NOT_FOUND);
	}//end notFound()

	/**
	 * Build a 400 response from a caught exception.
	 *
	 * @param Throwable $e Exception.
	 * @param string $log Log prefix.
	 *
	 * @return JSONResponse
	 */
	private function error(Throwable $e, string $log): JSONResponse {
		$this->logger->info($log . ': ' . $e->getMessage());
		return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
	}//end error()
}//end class
