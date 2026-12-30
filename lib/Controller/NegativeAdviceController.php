<?php

/**
 * Dossiq Negative Advice Controller
 *
 * A case worker takes note of a negative advice ("Kennis genomen"), on one
 * consultation or on every request waiting on a case. Authentication and the
 * authorization rules are delegated to {@see ConsultationAccessGuard}
 * (ADR-022); this controller only maps a guard outcome or a service result
 * onto a response.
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
 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\ConsultationAccessGuardInterface;
use OCA\Dossiq\Service\Consultation\NegativeAdviceAcknowledgement;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for taking note of a negative advice.
 *
 * Every endpoint carries the NoAdminRequired annotation and applies the
 * ConsultationAccessGuard (OWASP A01:2021, ADR-005 Rule 3).
 *
 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
 */
class NegativeAdviceController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request
	 * @param NegativeAdviceAcknowledgement $negativeAdvice Records the acknowledgement and lists what waits
	 * @param ConsultationAccessGuardInterface $accessGuard The authorization guard
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly NegativeAdviceAcknowledgement $negativeAdvice,
		private readonly ConsultationAccessGuardInterface $accessGuard,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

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
	public function acknowledge(string $id): JSONResponse {
		$access = $this->accessGuard->authorize(consultationId: $id);
		if ($access->error !== null) {
			return $access->error;
		}

		try {
			return new JSONResponse($this->negativeAdvice->acknowledge(consultationId: $id, userId: $access->uid));
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end acknowledge()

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
	public function onCase(string $caseId): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$pending  = $this->permitted(caseId: $caseId);
		$advisors = array_values(array_unique(array_filter(array_column($pending, 'adviceAuthority'))));

		return new JSONResponse(['count' => count($pending), 'advisors' => implode(', ', $advisors)]);
	}//end onCase()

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
	public function acknowledgeOnCase(string $caseId): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$pending = $this->permitted(caseId: $caseId);
		if ($pending === []) {
			return new JSONResponse(['error' => 'No negative advice awaits acknowledgement'], Http::STATUS_BAD_REQUEST);
		}

		return $this->acknowledgeAll(pending: $pending);
	}//end acknowledgeOnCase()

	/**
	 * The waiting requests on the case that the caller may act on; the others are as good as absent.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return array<int, array<string, mixed>> The permitted waiting requests
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	private function permitted(string $caseId): array {
		$pending = $this->negativeAdvice->pending(caseId: $caseId);
		$reachable = fn (array $request): bool => $this->accessGuard->authorize(consultationId: (string)$request['id'])->error === null;

		return array_values(array_filter($pending, $reachable));
	}//end permitted()

	/**
	 * Acknowledge each waiting request in turn, stopping at the first refusal.
	 *
	 * @param array<int, array<string, mixed>> $pending The waiting requests.
	 *
	 * @return JSONResponse Who and when for each request, or the first refusal
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	private function acknowledgeAll(array $pending): JSONResponse {
		$acknowledged = [];
		foreach ($pending as $request) {
			$answer = $this->acknowledge(id: (string)$request['id']);
			if ($answer->getStatus() !== Http::STATUS_OK) {
				return $answer;
			}

			$acknowledged[] = $answer->getData();
		}

		return new JSONResponse(['results' => $acknowledged]);
	}//end acknowledgeAll()
}//end class
