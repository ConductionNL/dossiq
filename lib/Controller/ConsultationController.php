<?php

/**
 * Dossiq Consultation Controller
 *
 * REST API for inter-departmental consultation management. Provides CRUD,
 * lifecycle transitions and deadline extension for adviesaanvragen.
 *
 * The advisory body directory lives on {@see AdvisoryBodyController}. An
 * advisory body outside the organisation answers over an OpenRegister access
 * link, which is minted and collected on {@see ConsultationLinkController}.
 * Authentication, resolution and the authorization rules are delegated to
 * {@see ConsultationAccessGuard} (ADR-022) — this controller only maps a
 * guard outcome or a service result onto a response.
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
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use Closure;
use OCA\Dossiq\Controller\Support\AnswersOpenRegisterRefusals;
use OCA\Dossiq\Kernel\Contracts\ConsultationAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationServiceInterface;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Controller for consultation (adviesaanvraag) management.
 *
 * Every endpoint carries the NoAdminRequired annotation and applies the
 * ConsultationAccessGuard (OWASP A01:2021, ADR-005 Rule 3).
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
 */
class ConsultationController extends Controller {
	use AnswersOpenRegisterRefusals;

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request
	 * @param ConsultationServiceInterface $consultationService The consultation service
	 * @param ConsultationAccessGuardInterface $accessGuard The authorization/body-decoding guard
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ConsultationServiceInterface $consultationService,
		private readonly ConsultationAccessGuardInterface $accessGuard,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * List consultations for a case.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return JSONResponse List of consultations
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function index(string $caseId): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$consultations = $this->consultationService->getConsultationsForCase(caseId: $caseId);
		return new JSONResponse(['results' => $consultations]);
	}//end index()

	/**
	 * Get a single consultation by ID.
	 *
	 * @param string $id The consultation UUID
	 *
	 * @return JSONResponse The consultation data or 404
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function show(string $id): JSONResponse {
		$access = $this->accessGuard->authorize(consultationId: $id);
		if ($access->error !== null) {
			return $access->error;
		}

		return new JSONResponse($access->consultation);
	}//end show()

	/**
	 * Create a new consultation.
	 *
	 * @return JSONResponse Created consultation with HTTP 201
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function create(): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		try {
			$data = $this->accessGuard->requestBody();
			$data['applicant'] = $this->accessGuard->currentUid();

			$cycleError = $this->accessGuard->dependencyCycleError(data: $data);
			if ($cycleError !== null) {
				return $cycleError;
			}

			$result = $this->consultationService->createConsultation(data: $data);
			return new JSONResponse($result, Http::STATUS_CREATED);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			// OpenRegister refuses a caller without create rights on the schema: 403, not a 500 page.
			$refusal = $this->openRegisterRefusal(failure: $e);
			if ($refusal === null) {
				throw $e;
			}

			return $refusal;
		}//end try
	}//end create()

	/**
	 * Update consultation status.
	 *
	 * @param string $id The consultation UUID
	 *
	 * @return JSONResponse Updated consultation or error
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function updateStatus(string $id): JSONResponse {
		return $this->authorizedChange(id: $id, change: fn (array $data): array => $this->consultationService->updateStatus(
			consultationId: $id,
			newStatus: $data['status'] ?? '',
		));
	}//end updateStatus()

	/**
	 * Submit advice response.
	 *
	 * @param string $id The consultation UUID
	 *
	 * @return JSONResponse Updated consultation or error
	 *
	 * @NoAdminRequired
	 *
	 * A request never says it was answered outside: only the case link's
	 * collect does (advice-onto-task 4.5), so that key is dropped here.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-external-advice-answered-outside-closes-its-task-req-adv-task-07
	 */
	public function submitResponse(string $id): JSONResponse {
		return $this->authorizedChange(id: $id, change: fn (array $data): array => $this->consultationService->submitResponse(
			consultationId: $id,
			response: array_diff_key($data, ['answeredOutside' => true]),
		));
	}//end submitResponse()

	/**
	 * A case worker takes note of a negative advice ("Kennis genomen").
	 *
	 * @param string $id The consultation UUID
	 *
	 * @return JSONResponse Who and when, or the refusal
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function acknowledgeNegativeAdvice(string $id): JSONResponse {
		$access = $this->accessGuard->authorize(consultationId: $id);
		if ($access->error !== null) {
			return $access->error;
		}

		try {
			return new JSONResponse($this->consultationService->acknowledgeNegativeAdvice(consultationId: $id, userId: $access->uid));
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end acknowledgeNegativeAdvice()

	/**
	 * The negative advice on a case that still waits for a case worker to take note.
	 *
	 * `advisors` names the advisory bodies, empty when nothing waits, so the case
	 * page shows its notice only while a negative advice holds the case.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return JSONResponse The waiting count and the advisory bodies
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function negativeAdviceOnCase(string $caseId): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$pending  = $this->consultationService->pendingNegativeAdvice(caseId: $caseId);
		$advisors = array_values(array_unique(array_filter(array_column($pending, 'adviceAuthority'))));

		return new JSONResponse(['count' => count($pending), 'advisors' => implode(', ', $advisors)]);
	}//end negativeAdviceOnCase()

	/**
	 * A case worker takes note of every negative advice waiting on a case ("Kennis genomen").
	 *
	 * Each request goes through the same access check as acknowledging it on its own.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return JSONResponse Who and when for each request, or the refusal
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function acknowledgeNegativeAdviceOnCase(string $caseId): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$pending = $this->consultationService->pendingNegativeAdvice(caseId: $caseId);
		if ($pending === []) {
			return new JSONResponse(['error' => 'No negative advice awaits acknowledgement'], Http::STATUS_BAD_REQUEST);
		}

		$acknowledged = [];
		foreach ($pending as $request) {
			$answer = $this->acknowledgeNegativeAdvice(id: (string)$request['id']);
			if ($answer->getStatus() !== Http::STATUS_OK) {
				return $answer;
			}

			$acknowledged[] = $answer->getData();
		}

		return new JSONResponse(['results' => $acknowledged]);
	}//end acknowledgeNegativeAdviceOnCase()

	/**
	 * Delete a consultation.
	 *
	 * @param string $id The consultation UUID
	 *
	 * @return JSONResponse Empty 204 on success or error
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function delete(string $id): JSONResponse {
		$access = $this->accessGuard->authorize(consultationId: $id);
		if ($access->error !== null) {
			return $access->error;
		}

		try {
			$this->consultationService->deleteConsultation(consultationId: $id);
			return new JSONResponse([], Http::STATUS_NO_CONTENT);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end delete()

	/**
	 * Get overdue consultations.
	 *
	 * @return JSONResponse List of overdue consultations
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function overdue(): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$overdue = $this->consultationService->getOverdueConsultations(mayRead: $this->accessGuard->readableFilter());
		return new JSONResponse(['results' => $overdue]);
	}//end overdue()

	/**
	 * Request a deadline extension for a consultation.
	 *
	 * @param string $id The consultation UUID
	 *
	 * @return JSONResponse Updated consultation summary or error
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function requestExtension(string $id): JSONResponse {
		return $this->authorizedChange(id: $id, change: fn (array $data): array => $this->consultationService->requestExtension(
			consultationId: $id,
			justification: $data['justification'] ?? '',
		));
	}//end requestExtension()

	/**
	 * Approve a deadline extension for a consultation.
	 *
	 * @param string $id The consultation UUID
	 *
	 * @return JSONResponse Updated consultation summary or error
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	public function approveExtension(string $id): JSONResponse {
		return $this->authorizedChange(id: $id, change: fn (array $data): array => $this->consultationService->approveExtension(
			consultationId: $id,
			newDeadline: $data['newDeadline'] ?? '',
		));
	}//end approveExtension()

	/**
	 * Apply a change to a consultation the caller may act on, with the request body.
	 *
	 * @param string  $id     The consultation UUID.
	 * @param Closure $change The change, given the request body, answering the updated consultation.
	 *
	 * @return JSONResponse The updated consultation, the access refusal, a 400 with the failure,
	 *                      or a 409 when the stored lifecycle refuses the write.
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	private function authorizedChange(string $id, Closure $change): JSONResponse {
		$access = $this->accessGuard->authorize(consultationId: $id);
		if ($access->error !== null) {
			return $access->error;
		}

		try {
			return new JSONResponse($change($this->accessGuard->requestBody()));
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (HookStoppedException $stopped) {
			// The stored object's lifecycle refused the write: the request is
			// in a state that does not allow it, not a server fault.
			return new JSONResponse(['error' => $stopped->getMessage()], Http::STATUS_CONFLICT);
		}
	}//end authorizedChange()
}//end class
