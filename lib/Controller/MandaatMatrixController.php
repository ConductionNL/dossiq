<?php

/**
 * Dossiq MandaatMatrixController.
 *
 * REST surface for the mandaat-matrix backend: authorization checks,
 * import, escalation approve/reject/list, audit-trail retrieval.
 * Defers all business logic to the services in lib/Service/Mandaat*
 * (ADR-022). Per-object IDOR guards live in the services themselves
 * (e.g. {@see MandateDecisions::approve} re-checks that the caller
 * holds the mandate).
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
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-09-tests-and-docs/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\ReadsJsonRequests;
use OCA\Dossiq\Controller\Support\TranslatesRefusals;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\MandaatCheckServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatGebruikServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatImportServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Mandate\CaseMandates;
use OCA\Dossiq\Service\Mandate\MandateDecisions;
use OCA\Dossiq\Service\Mandate\MandateEscalation;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * REST surface for the mandaat-matrix backend.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */
class MandaatMatrixController extends Controller {
	use ReadsJsonRequests;
	use SearchesObjects;
	use TranslatesRefusals;

	/**
	 * Case-property keys that carry identity. They are stripped from
	 * client-supplied input and repopulated server-side — a caller must never be
	 * able to supply (or withhold) the identity its own authorization is
	 * decided on.
	 *
	 * @var array<int, string>
	 */
	private const CLIENT_SUPPLIED_IDENTITY_KEYS = [
		'userBsn',
		'applicantBsn',
		'userBsnHash',
		'applicantBsnHash',
	];

	/**
	 * Constructor.
	 *
	 * @param string $appName App id.
	 * @param IRequest $request Request.
	 * @param IUserSession $userSession User session (for current user id).
	 * @param MandaatCheckServiceInterface $check Check service.
	 * @param MandaatGebruikServiceInterface $gebruik Audit log service.
	 * @param MandaatImportServiceInterface $import Import service.
	 * @param SettingsServiceInterface $settings Settings (OpenRegister access).
	 * @param LoggerInterface $logger Logger.
	 * @param MandateDecisions $decisions Approves or rejects a mandate-decision user task.
	 * @param CaseMandates|null $held A case's mandate questions for decidiq: held mandates, escalation.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly MandaatCheckServiceInterface $check,
		private readonly MandaatGebruikServiceInterface $gebruik,
		private readonly MandaatImportServiceInterface $import,
		private readonly SettingsServiceInterface $settings,
		private readonly LoggerInterface $logger,
		private readonly MandateDecisions $decisions,
		private readonly ?CaseMandates $held = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Per-object authorization guard.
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
	 * Authorization probe — UI can call this before submitting a decision.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-02-authorization-engine/tasks.md
	 */
	public function probe(): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		$body = $this->jsonBody();
		$decisionType = (string)($body['decisionType'] ?? '');
		$caseId = (string)($body['caseId'] ?? '');
		$caseProps = (array)($body['caseProperties'] ?? []);
		if ($decisionType === '' || $caseId === '') {
			return $this->badRequest(msg: 'decisionType and caseId are required');
		}

		// $caseProps arrives from the REQUEST BODY. Identity read from the
		// requester is not identity: previously the belangenconflict check gated
		// on `caseProperties.userBsn`, so a caller could force "no conflict" just
		// by omitting it. Strip every identity key the client may have sent and
		// re-derive the applicant identity server-side from the case object.
		$caseProps = $this->stripClientSuppliedIdentity(caseProperties: $caseProps);
		$caseProps = array_merge($caseProps, $this->resolveApplicantIdentity(caseId: $caseId));

		$userId = $this->currentUserId();
		try {
			$r = $this->check->isAuthorized(
				request: ['userId' => $userId, 'decisionType' => $decisionType, 'caseId' => $caseId, 'caseProperties' => $caseProps]
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'probe', e: $e);
		}

		return new JSONResponse($r);
	}//end probe()

	/**
	 * Remove client-supplied identity keys from case properties.
	 *
	 * @param array<string, mixed> $caseProperties Client-supplied case properties.
	 *
	 * @return array<string, mixed> The properties without any identity keys.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function stripClientSuppliedIdentity(array $caseProperties): array {
		foreach (self::CLIENT_SUPPLIED_IDENTITY_KEYS as $key) {
			unset($caseProperties[$key]);
		}

		return $caseProperties;
	}//end stripClientSuppliedIdentity()

	/**
	 * Resolve the applicant's identity server-side from the case object.
	 *
	 * The case's `initiatorSourceId` holds the initiator's identifying number in
	 * its source system; it is a BSN only when `initiatorType` is `person` (for
	 * `company` it is a KvK number and for `contact` a contact URI — neither is
	 * a natural person, so neither can produce a belangenconflict).
	 *
	 * Returns an empty array when the case or the initiator cannot be resolved.
	 * That is not a fail-open: `ConflictOfInterestService` treats an absent
	 * applicant identity as "nobody to conflict with", while an unresolvable
	 * CASE WORKER identity still blocks.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, string> `['applicantBsn' => ...]` or `[]`.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function resolveApplicantIdentity(string $caseId): array {
		$case = $this->initiatingCase(caseId: $caseId);
		$applicantBsn = (string)($case['initiatorSourceId'] ?? '');
		if ((string)($case['initiatorType'] ?? '') !== 'person' || $applicantBsn === '') {
			return [];
		}

		return ['applicantBsn' => $applicantBsn];
	}//end resolveApplicantIdentity()

	/**
	 * The case object, or an empty array when it cannot be resolved.
	 *
	 * A failing lookup is logged and answered with an empty array, as is a
	 * missing object service, register or case schema.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function initiatingCase(string $caseId): array {
		$where = $this->caseLocation();
		if ($where === null) {
			return [];
		}

		try {
			return $this->findObjectAsArray(
				objectService: $where['objectService'],
				register: $where['register'],
				schema: $where['schema'],
				id: $caseId
			) ?? [];
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq MandaatMatrixController: could not resolve applicant identity: ' . $e->getMessage()
			);
			return [];
		}
	}//end initiatingCase()

	/**
	 * Where case objects live, or null when the app is not configured for them.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function caseLocation(): ?array {
		$objectService = $this->settings->getObjectService();
		$register = $this->settings->getConfigValue('register');
		$caseSchema = $this->settings->getConfigValue('case_schema');
		if ($objectService === null || empty($register) === true || empty($caseSchema) === true) {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $caseSchema];
	}//end caseLocation()

	/**
	 * Import a CSV of mandaten under a new MandateringsBesluit.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
	 */
	public function importPreview(): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		$body = $this->jsonBody();

		// The request body keys are a PUBLISHED CONTRACT, not internal names:
		// an existing caller posts besluitNummer/besluitNaam today. The new
		// English keys are preferred, the Dutch ones still accepted, so this
		// rename cannot break a client that has not been updated yet. Drop the
		// fallback only once no caller sends the old keys.
		$decisionNumber = (string)($body['decisionNumber'] ?? $body['besluitNummer'] ?? '');
		$decisionName = (string)($body['decisionName'] ?? $body['besluitNaam'] ?? '');
		$decideskUuid = (string)($body['decideskUuid'] ?? '');
		$csv = (string)($body['csv'] ?? '');
		if ($decisionNumber === '' || $decisionName === '' || $csv === '') {
			return $this->badRequest(msg: 'decisionNumber, decisionName and csv are required');
		}

		try {
			$r = $this->import->importFromCsv($decisionNumber, $decisionName, $decideskUuid, $csv);
			return new JSONResponse($r, Http::STATUS_CREATED);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end importPreview()

	/**
	 * Approve a previously-imported (concept) besluit.
	 *
	 * @param string $importId Besluit id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-04-decidesk-import/tasks.md
	 */
	public function importApprove(string $importId): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		try {
			$r = $this->import->approveImport($importId);
			return new JSONResponse($r);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end importApprove()

	/**
	 * Open a new escalation for a mandate-denied decision.
	 *
	 * The escalation is an OpenRegister user task on the case, its candidates
	 * the holders decidiq names for the case type's act
	 * ({@see CaseMandates::escalate()}); a refusal answers with its own status.
	 *
	 * The auth posture mirrors escalateReject() deliberately: authenticated
	 * caseworker, per-object authorization delegated to the service (ADR-022).
	 *
	 * `initiatorId` is NEVER read from the request body. It is the identity the
	 * escalation is recorded against, and identity supplied by the requester is
	 * not identity — it is derived from the session, the same stance probe()
	 * takes when it strips CLIENT_SUPPLIED_IDENTITY_KEYS.
	 *
	 * The body is read via IRequest::getParam() rather than the file-local
	 * jsonBody() helper: Nextcloud merges a JSON request body into the request
	 * parameters, and unlike a raw php://input read that seam is observable
	 * from a test, so this endpoint can actually be covered.
	 *
	 * @return JSONResponse The created escalation, 201.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-03-escalation-engine/tasks.md
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function escalateCreate(): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		$caseId = (string)$this->request->getParam('caseId', '');
		$decisionType = (string)$this->request->getParam('decisionType', '');
		$escalationReason = (string)$this->request->getParam('escalationReason', '');
		if ($caseId === '' || $decisionType === '' || $escalationReason === '') {
			return $this->badRequest(msg: 'zaakId, decisionType and escalatieReden are required');
		}

		try {
			$r = ($this->held ?? throw $this->registerAbsent())->escalate(
				escalation: new MandateEscalation(caseId: $caseId, decisionType: $decisionType, reason: $escalationReason),
				initiatorId: $this->currentUserId()
			);
			return new JSONResponse($r, Http::STATUS_CREATED);
		} catch (RefusedException $e) {
			return $this->refused(op: 'escalateCreate', e: $e);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end escalateCreate()

	/**
	 * Approve an escalated decision on its mandate-decision user task.
	 *
	 * The id is the user task CaseMandates::escalate() opened. MandateDecisions
	 * decides as the session user, never a body field.
	 *
	 * @param string $id The mandate-decision task id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
	 */
	public function escalateApprove(string $id): JSONResponse {
		// No ensureAuthenticated(): Nextcloud refuses an anonymous call before
		// this runs, and MandateDecisions decides as the session user, whose
		// empty uid holds no mandate.
		try {
			return new JSONResponse($this->decisions->approve(taskId: $id));
		} catch (RefusedException $e) {
			return $this->refused(op: 'escalateApprove', e: $e);
		}
	}//end escalateApprove()

	/**
	 * Reject an escalated decision on its mandate-decision user task.
	 *
	 * @param string $id The mandate-decision task id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
	 */
	public function escalateReject(string $id): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		$body = $this->jsonBody();
		$reason = (string)($body['reason'] ?? '');
		if ($reason === '') {
			return $this->badRequest(msg: 'reason is required');
		}

		try {
			return new JSONResponse($this->decisions->reject(taskId: $id, reason: $reason));
		} catch (RefusedException $e) {
			return $this->refused(op: 'escalateReject', e: $e);
		}
	}//end escalateReject()

	/**
	 * Get the decision audit trail for a case.
	 *
	 * @param string $caseId Case id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-05-case-decision-integration/tasks.md
	 */
	public function auditTrail(string $caseId): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		return new JSONResponse($this->gebruik->getDecisionAuditTrail($caseId));
	}//end auditTrail()

	/**
	 * The mandates the current user holds in decidiq, narrowed to the case's act
	 * when a `decisionType` is named ({@see CaseMandates::heldFor()}).
	 *
	 * @param string $caseId Case id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-08-user-ui/tasks.md
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function applicable(string $caseId): JSONResponse {
		$denied = $this->ensureAuthenticated();
		if ($denied !== null) {
			return $denied;
		}

		$userId = $this->currentUserId();
		$decisionType = (string)$this->request->getParam('decisionType', '');
		try {
			$rows = ($this->held ?? throw $this->registerAbsent())->heldFor(userId: $userId, caseId: $caseId, decisionType: $decisionType);
		} catch (RefusedException $e) {
			return $this->refused(op: 'applicable', e: $e);
		} catch (Throwable $e) {
			$this->logger->warning(
				'MandaatMatrixController.applicable failed',
				['caseId' => $caseId, 'error' => $e->getMessage()],
			);
			$rows = [];
		}

		return new JSONResponse($rows);
	}//end applicable()

	/**
	 * The refusal for an instance where the case's mandate questions cannot be asked.
	 *
	 * @return RefusedException
	 */
	private function registerAbsent(): RefusedException {
		return new RefusedException(
			rule: 'mandate-register-unreadable',
			sentence: 'The mandate register could not be asked right now.',
			status: RefusedException::STATUS_INDETERMINATE,
		);
	}//end registerAbsent()

	/**
	 * Resolve the current user id, or empty string when unauthenticated.
	 *
	 * @return string
	 */
	private function currentUserId(): string {
		return (string)$this->userSession->getUser()?->getUID();
	}//end currentUserId()
}//end class
