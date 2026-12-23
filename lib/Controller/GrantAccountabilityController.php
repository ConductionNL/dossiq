<?php

/**
 * Dossiq GrantAccountabilityController.
 *
 * `GET /api/cases/{caseId}/grant-accountability`: a grant case's obligations,
 * interim reports, settlement and recovery, and which steps can be taken
 * next. `POST .../interim-reports`, `.../interim-reports/assessment` and
 * `.../settlement` take those steps. The case page draws its obligations and
 * accountability cards from the read, and its header actions post the acts.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\Money\GrantAccountabilityActions;
use OCA\Dossiq\Service\Money\GrantAccountabilityOverview;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;

/**
 * A grant case's accountability, for a reader of the case; its acts, for a handler of it.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
 */
class GrantAccountabilityController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                      $appName     The app name.
	 * @param IRequest                    $request     The request.
	 * @param GrantAccountabilityOverview $overview    Reads the grant chain.
	 * @param GrantAccountabilityActions  $actions     Takes the steps.
	 * @param IUserSession                $userSession The user session.
	 * @param CaseAccessGuard             $caseAccess  Per-case authorization guard.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly GrantAccountabilityOverview $overview,
		private readonly GrantAccountabilityActions $actions,
		private readonly IUserSession $userSession,
		private readonly CaseAccessGuard $caseAccess,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The case's obligations, accountability steps and the steps open to the reader.
	 *
	 * A case the user may not read answers 403 before anything is read. The
	 * `can*` flags are false for a reader who may not change the case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	#[NoAdminRequired]
	public function forCase(string $caseId): JSONResponse {
		$caseId = trim($caseId);
		$user   = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->hasCaseReadAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not read this case.'], Http::STATUS_FORBIDDEN);
		}

		try {
			$answer = $this->overview->forCase(caseId: $caseId, today: new DateTimeImmutable('today'));
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The grant could not be read. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		if ($this->caseAccess->hasCaseMutationAccess(caseId: $caseId, user: $user) === false) {
			$answer['canRecordInterimReport'] = false;
			$answer['canAssessInterimReport'] = false;
			$answer['canSettle']              = false;
		}

		return new JSONResponse($answer);
	}//end forCase()

	/**
	 * Record an interim report the grant holder handed in.
	 *
	 * Body: `periodEnd` (Y-m-d) and an optional `progress`.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse The stored report, 201.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	#[NoAdminRequired]
	public function recordInterimReport(string $caseId): JSONResponse {
		$caseId  = trim($caseId);
		$refusal = $this->mutationRefusal(caseId: $caseId, user: $this->userSession->getUser());
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->run(
			act: fn (): array => $this->actions->recordInterimReport(
				caseId: $caseId,
				periodEnd: (string)$this->request->getParam('periodEnd', ''),
				progress: (string)$this->request->getParam('progress', ''),
			),
			status: Http::STATUS_CREATED,
		);
	}//end recordInterimReport()

	/**
	 * Assess the interim report that waits for it.
	 *
	 * Body: `outcome` (`approved` or `corrections`), `explanation`, an optional `approvedAmount`.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse The assessed report.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	#[NoAdminRequired]
	public function assessInterimReport(string $caseId): JSONResponse {
		$caseId  = trim($caseId);
		$refusal = $this->mutationRefusal(caseId: $caseId, user: $this->userSession->getUser());
		if ($refusal !== null) {
			return $refusal;
		}

		$amount = $this->request->getParam('approvedAmount', null);

		return $this->run(
			act: fn (): array => $this->actions->assessInterimReport(
				caseId: $caseId,
				outcome: (string)$this->request->getParam('outcome', ''),
				explanation: (string)$this->request->getParam('explanation', ''),
				approvedAmount: $this->amountOrNull(value: $amount),
			),
			status: Http::STATUS_OK,
		);
	}//end assessInterimReport()

	/**
	 * Settle the grant on its actual costs.
	 *
	 * Body: `actualCost`. Advances paid above the settled amount propose a recovery.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse The settlement and any proposed recovery.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-a-handler-runs-a-grant-from-its-case-page-req-sub-case-01
	 */
	#[NoAdminRequired]
	public function settle(string $caseId): JSONResponse {
		$caseId  = trim($caseId);
		$refusal = $this->mutationRefusal(caseId: $caseId, user: $this->userSession->getUser());
		if ($refusal !== null) {
			return $refusal;
		}

		$actual = $this->amountOrNull(value: $this->request->getParam('actualCost', null));
		if ($actual === null) {
			return new JSONResponse(['message' => 'Give the actual costs the grant was accounted for.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->run(
			act: fn (): array => $this->actions->settle(caseId: $caseId, actualCost: $actual, today: new DateTimeImmutable('today')),
			status: Http::STATUS_OK,
		);
	}//end settle()

	/**
	 * The refusal for a user who may not change the case, or null when they may.
	 *
	 * @param string     $caseId The case UUID.
	 * @param IUser|null $user   The signed-in user.
	 *
	 * @return JSONResponse|null
	 */
	private function mutationRefusal(string $caseId, ?IUser $user): ?JSONResponse {
		if ($user === null || $this->caseAccess->hasCaseMutationAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not change this case.'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end mutationRefusal()

	/**
	 * Run one act and answer its result, or its refusal.
	 *
	 * @param callable(): array<string, mixed> $act    The act.
	 * @param int                              $status The status of a success.
	 *
	 * @return JSONResponse
	 */
	private function run(callable $act, int $status): JSONResponse {
		try {
			return new JSONResponse($act(), $status);
		} catch (InvalidArgumentException $refused) {
			return new JSONResponse(['message' => $refused->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DomainException $refused) {
			return new JSONResponse(['message' => $refused->getMessage()], Http::STATUS_CONFLICT);
		} catch (OCSBadRequestException) {
			return new JSONResponse(['message' => 'The grant could not be saved. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end run()

	/**
	 * A money amount from the request, or null when absent or not a number.
	 *
	 * @param mixed $value The request value.
	 *
	 * @return float|null
	 */
	private function amountOrNull(mixed $value): ?float {
		if ($value === null || $value === '' || is_numeric($value) === false) {
			return null;
		}

		return (float)$value;
	}//end amountOrNull()
}//end class
