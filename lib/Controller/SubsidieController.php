<?php

/**
 * Dossiq Subsidie Controller.
 *
 * REST endpoints for the subsidieverlening-keten under `/api/subsidies`. All
 * authenticated endpoints require a logged-in user (`@NoAdminRequired`); the
 * underlying services are IDOR-safe (reads/writes scoped server-side, ids
 * validated). Signing and publishing a beschikking, approving an interim
 * report and finalising a vaststelling need the caller to handle the case the
 * aanvraag belongs to: the assignee, or a role the case type's rights grant
 * handling (#829, Ruben 8 Dec 2026). OpenRegister answers that question; a
 * record whose case cannot be found is refused. The terugvordering publication path is manager-gated. The
 * subsidieregister export is a public feed (Wet open overheid art. 3.3) that
 * returns only anonymised, already-published data.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use Closure;
use OCA\Dossiq\Controller\Support\KeepsReadableCaseRows;
use OCA\Dossiq\Controller\Support\RequiresSignedInUid;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\GrantServiceInterface;
use OCA\Dossiq\Kernel\Contracts\OwningCaseResolverInterface;
use OCA\Dossiq\Kernel\Contracts\TussenrapportageServiceInterface;
use OCA\Dossiq\Kernel\Contracts\VaststellingServiceInterface;
use OCA\Dossiq\Service\Grant\GrantDecisionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Controller exposing the subsidy lifecycle endpoints.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
 */
class SubsidieController extends Controller {
	use KeepsReadableCaseRows;
	use RequiresSignedInUid;

	/**
	 * The row field that holds the case uuid in an aanvraag listing.
	 *
	 * @var string
	 */
	private const READABLE_CASE_KEY = 'case';

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param GrantServiceInterface $subsidyService Core subsidy service.
	 * @param GrantDecisionService $decisionService Grant-decision service.
	 * @param TussenrapportageServiceInterface $tussenrapportage Interim-report service.
	 * @param VaststellingServiceInterface $determinationService Settlement service.
	 * @param IUserSession $userSession The user session.
	 * @param CaseAccessQuestionInterface|null $caseAccess Asks OpenRegister whether the caller may handle a case.
	 * @param OwningCaseResolverInterface|null $owningCase Finds the case a subsidy record belongs to.
	 */
	public function __construct(
		IRequest $request,
		private readonly GrantServiceInterface $subsidyService,
		private readonly GrantDecisionService $decisionService,
		private readonly TussenrapportageServiceInterface $tussenrapportage,
		private readonly VaststellingServiceInterface $determinationService,
		private readonly IUserSession $userSession,
		private readonly ?CaseAccessQuestionInterface $caseAccess = null,
		private readonly ?OwningCaseResolverInterface $owningCase = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List subsidieaanvragen with optional filters, those of cases the caller may read.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Takes no object id: rowsWithReadableCase() leaves out every aanvraag whose case the
	 *   caller may not read (CaseAccessGuard::allowsRead()), and any aanvraag without a case.
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->unauthorized();
		}

		try {
			$results = $this->subsidyService->listAanvragen($this->aanvraagFilters());
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['results' => $this->rowsWithReadableCase(reader: $user, rows: $results)]);
	}//end index()

	/**
	 * The listing filters of the request: status, regeling and handler.
	 *
	 * @return array{status: mixed, subsidyScheme: mixed, handler: mixed}
	 */
	private function aanvraagFilters(): array {
		return [
			'status' => $this->request->getParam('status', ''),
			'subsidyScheme' => $this->request->getParam('regeling', ''),
			'handler' => $this->request->getParam('handler', ''),
		];
	}//end aanvraagFilters()

	/**
	 * Create a subsidieaanvraag.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function create(): JSONResponse {
		$userId = $this->requireUser();
		if ($userId === null) {
			return $this->unauthorized();
		}

		$body = $this->bodyParams();
		// The behandelaar is the acting user unless explicitly assigned.
		if (((string)($body['handler'] ?? '')) === '') {
			$body['handler'] = $userId;
		}

		$term = (int)($body['termijnWeken'] ?? GrantServiceInterface::DEFAULT_AANVRAAG_TERMIJN_WEKEN);
		unset($body['termijnWeken']);

		try {
			$request = $this->subsidyService->createAanvraag($body, $term);
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($request, Http::STATUS_CREATED);
	}//end create()

	/**
	 * Transition a subsidieaanvraag to a new status.
	 *
	 * @param string $id The aanvraag id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function transition(string $id): JSONResponse {
		if ($this->requireUser() === null) {
			return $this->unauthorized();
		}

		$toStatus = (string)$this->request->getParam('status', '');

		try {
			$request = $this->subsidyService->transitionAanvraag($id, $toStatus);
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($request);
	}//end transition()

	/**
	 * Draft a beschikking for an aanvraag.
	 *
	 * @param string $id The aanvraag id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function createBeschikking(string $id): JSONResponse {
		if ($this->requireUser() === null) {
			return $this->unauthorized();
		}

		$body = $this->bodyParams();
		$sequence = (int)($body['sequence'] ?? 1);
		unset($body['sequence']);

		try {
			$decision = $this->decisionService->createDraft($id, $body, $sequence);
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($decision, Http::STATUS_CREATED);
	}//end createBeschikking()

	/**
	 * Publish a beschikking (legal effect; starts the bezwaartermijn).
	 *
	 * @param string $decisionId The beschikking id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function publishBeschikking(string $decisionId): JSONResponse {
		return $this->actOnDecision(decisionId: $decisionId, act: fn (string $id): array => $this->decisionService->publish($id));
	}//end publishBeschikking()

	/**
	 * Sign a beschikking (signer derived from the session).
	 *
	 * @param string $decisionId The beschikking id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function signBeschikking(string $decisionId): JSONResponse {
		return $this->actOnDecision(decisionId: $decisionId, act: fn (string $id): array => $this->decisionService->sign($id));
	}//end signBeschikking()

	/**
	 * Schedule an interim report on a grant execution, in status "expected".
	 *
	 * Only a caller who handles the case of the execution may schedule a report
	 * on it, as for approving one; the parent id comes from the route and the
	 * properties from the body.
	 *
	 * `status` and `amendementTeller` are set by the service, not the body.
	 *
	 * @param string $uitvoeringId The subsidieuitvoering id.
	 *
	 * @return JSONResponse The created tussenrapportage, 201.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function createTussenrapportage(string $uitvoeringId): JSONResponse {
		$userId = $this->requireUser();
		if ($userId === null) {
			return $this->unauthorized();
		}

		if ($this->mayHandle(userId: $userId, caseId: $this->caseOfExecution(id: $uitvoeringId)) === false) {
			return $this->forbidden();
		}

		try {
			$report = $this->tussenrapportage->createExpected(uitvoeringId: $uitvoeringId, payload: $this->bodyParams());
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($report, Http::STATUS_CREATED);
	}//end createTussenrapportage()

	/**
	 * Approve an interim report.
	 *
	 * @param string $reportId The tussenrapportage id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function approveTussenrapportage(string $reportId): JSONResponse {
		$userId = $this->requireUser();
		if ($userId === null) {
			return $this->unauthorized();
		}

		if ($this->mayHandle(userId: $userId, caseId: $this->caseOfInterimReport(id: $reportId)) === false) {
			return $this->forbidden();
		}

		[$opinion, $amount] = $this->approvalParams();
		try {
			return new JSONResponse($this->tussenrapportage->approveReport(reportId: $reportId, beoordelingsoordeel: $opinion, approvedAmount: $amount));
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end approveTussenrapportage()

	/**
	 * The opinion and the approved amount the request gives, each null when absent.
	 *
	 * @return array{0: string|null, 1: float|null} The opinion and the amount.
	 */
	private function approvalParams(): array {
		$opinion = $this->request->getParam('beoordelingsoordeel', null);
		$amount = $this->request->getParam('approvedAmount', null);
		if ($opinion !== null) {
			$opinion = (string)$opinion;
		}

		if ($amount !== null) {
			$amount = (float)$amount;
		}

		return [$opinion, $amount];
	}//end approvalParams()

	/**
	 * Finalise a settlement (auto-triggers terugvordering when overpaid).
	 *
	 * @param string $determinationId The vaststelling id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/tasks.md#TASK-SUB-06
	 */
	public function finalizeVaststelling(string $determinationId): JSONResponse {
		$userId = $this->requireUser();
		if ($userId === null) {
			return $this->unauthorized();
		}

		if ($this->mayHandle(userId: $userId, caseId: $this->caseOfDetermination(id: $determinationId)) === false) {
			return $this->forbidden();
		}

		$granted = (float)$this->request->getParam('grantedAmount', 0);
		$actual = (float)$this->request->getParam('werkelijkeKosten', 0);
		$advances = (float)$this->request->getParam('totaalVoorschotten', 0);

		try {
			$result = $this->determinationService->finalize($determinationId, $granted, $actual, $advances);
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($result);
	}//end finalizeVaststelling()

	/**
	 * Whether the caller may handle the case, as OpenRegister answers it (#829).
	 *
	 * Fails closed: no case, or no one to ask, refuses.
	 *
	 * @param string      $userId The caller's uid.
	 * @param string|null $caseId The case the record belongs to, or null.
	 *
	 * @return bool
	 */
	private function mayHandle(string $userId, ?string $caseId): bool {
		if ($caseId === null || $this->caseAccess === null) {
			return false;
		}

		return $this->caseAccess->allowsUserToHandle(caseId: $caseId, userId: $userId);
	}//end mayHandle()

	/**
	 * The case of a beschikking: beschikking -> aanvraag -> case.
	 *
	 * @param string $id The beschikking id.
	 *
	 * @return string|null
	 */
	private function caseOfDecision(string $id): ?string {
		return $this->owningCase?->resolveAlong(
			objectId: $id,
			hops: [['schema' => 'subsidie_beschikking_schema', 'link' => 'subsidieaanvraag']],
			schemaKey: 'subsidie_aanvraag_schema',
		);
	}//end caseOfDecision()

	/**
	 * The case of a grant execution: uitvoering -> aanvraag -> case.
	 *
	 * @param string $id The subsidieuitvoering id.
	 *
	 * @return string|null
	 */
	private function caseOfExecution(string $id): ?string {
		return $this->owningCase?->resolveAlong(
			objectId: $id,
			hops: [['schema' => 'subsidie_uitvoering_schema', 'link' => 'subsidieaanvraag']],
			schemaKey: 'subsidie_aanvraag_schema',
		);
	}//end caseOfExecution()

	/**
	 * The case of an interim report: report -> uitvoering -> aanvraag -> case.
	 *
	 * @param string $id The tussenrapportage id.
	 *
	 * @return string|null
	 */
	private function caseOfInterimReport(string $id): ?string {
		return $this->owningCase?->resolveAlong(
			objectId: $id,
			hops: [
				['schema' => 'tussenrapportage_schema', 'link' => 'subsidieuitvoering'],
				['schema' => 'subsidie_uitvoering_schema', 'link' => 'subsidieaanvraag'],
			],
			schemaKey: 'subsidie_aanvraag_schema',
		);
	}//end caseOfInterimReport()

	/**
	 * The case of a vaststelling: vaststelling -> uitvoering -> aanvraag -> case.
	 *
	 * @param string $id The vaststelling id.
	 *
	 * @return string|null
	 */
	private function caseOfDetermination(string $id): ?string {
		return $this->owningCase?->resolveAlong(
			objectId: $id,
			hops: [
				['schema' => 'subsidie_vaststelling_schema', 'link' => 'subsidieuitvoering'],
				['schema' => 'subsidie_uitvoering_schema', 'link' => 'subsidieaanvraag'],
			],
			schemaKey: 'subsidie_aanvraag_schema',
		);
	}//end caseOfDetermination()

	/**
	 * Run a grant-decision action for a caller who handles the decision's case:
	 * 401 without a user, 403 without the case, 400 with the service's message.
	 *
	 * @param string  $decisionId The beschikking id.
	 * @param Closure $act        Takes the decision id and returns the decision.
	 *
	 * @return JSONResponse The decision, or the refusal.
	 */
	private function actOnDecision(string $decisionId, Closure $act): JSONResponse {
		$userId = $this->requireUser();
		if ($userId === null) {
			return $this->unauthorized();
		}

		if ($this->mayHandle(userId: $userId, caseId: $this->caseOfDecision(id: $decisionId)) === false) {
			return $this->forbidden();
		}

		try {
			$decision = $act($decisionId);
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($decision);
	}//end actOnDecision()

	/**
	 * The 403 a caller who may not handle the case gets.
	 *
	 * @return JSONResponse
	 */
	private function forbidden(): JSONResponse {
		return new JSONResponse(
			['error' => 'Geen toestemming: je behandelt de zaak van deze subsidie niet.'],
			Http::STATUS_FORBIDDEN
		);
	}//end forbidden()

	/**
	 * Read the JSON / form body parameters, excluding routing params.
	 *
	 * @return array<string, mixed> The body parameters.
	 */
	private function bodyParams(): array {
		$params = $this->request->getParams();
		unset(
			$params['id'],
			$params['decisionId'],
			$params['reportId'],
			$params['uitvoeringId'],
			$params['vaststellingId'],
			$params['_route']
		);
		return $params;
	}//end bodyParams()

	/**
	 * Build a 401 Unauthorized response.
	 *
	 * @return JSONResponse
	 */
	private function unauthorized(): JSONResponse {
		return new JSONResponse(['error' => 'Authenticatie vereist'], Http::STATUS_UNAUTHORIZED);
	}//end unauthorized()
}//end class
