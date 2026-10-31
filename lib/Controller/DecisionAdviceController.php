<?php

/**
 * Dossiq DecisionAdviceController.
 *
 * Advice from the decision table a case's type names:
 *  - `GET  /api/cases/{caseId}/decision-advice`: the inputs the table asks for and the outcomes it can give;
 *  - `POST /api/cases/{caseId}/decision-advice/recommend`: the table's recommendation for the posted inputs;
 *  - `POST /api/cases/{caseId}/decision-advice`: the handler's choice, stored and linked to the case.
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
 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use DomainException;
use InvalidArgumentException;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\DecisionAdvice\DecisionTableAdviceService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Case-scoped advice from a decision table.
 *
 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */
class DecisionAdviceController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                     $appName     The app name.
	 * @param IRequest                   $request     The request.
	 * @param DecisionTableAdviceService $advice      The advice service.
	 * @param IUserSession               $userSession The session.
	 * @param CaseAccessGuard            $caseAccess  Per-case authorization.
	 * @param LoggerInterface            $logger      The logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DecisionTableAdviceService $advice,
		private readonly IUserSession $userSession,
		private readonly CaseAccessGuard $caseAccess,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The inputs the case's decision table asks for and the outcomes it can give.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse 200 with the description, 403 without read access, 409 when the case type names no table.
	 *
	 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	#[NoAdminRequired]
	public function describe(string $caseId): JSONResponse {
		$caseId = trim($caseId);
		$user = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->hasCaseReadAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not read this case.'], Http::STATUS_FORBIDDEN);
		}

		return $this->answer(operation: fn (): array => $this->advice->describe(caseId: $caseId));
	}//end describe()

	/**
	 * The table's recommendation for the posted inputs. Nothing is stored.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse 200 with the recommendation, 400 for missing or unknown inputs, 403, 409.
	 *
	 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	#[NoAdminRequired]
	public function recommend(string $caseId): JSONResponse {
		$caseId = trim($caseId);
		$user = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->hasCaseReadAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not read this case.'], Http::STATUS_FORBIDDEN);
		}

		$inputs = $this->inputs();

		return $this->answer(operation: fn (): array => $this->advice->recommend(caseId: $caseId, inputs: $inputs));
	}//end recommend()

	/**
	 * Store the handler's choice: the recommendation, or another outcome with a reason.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse 201 with the stored record, 400 for an override without a reason, 403, 409.
	 *
	 * @spec openspec/changes/enforcement-intervention-from-the-case/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	#[NoAdminRequired]
	public function decide(string $caseId): JSONResponse {
		$caseId = trim($caseId);
		$user = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->hasCaseMutationAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not change this case.'], Http::STATUS_FORBIDDEN);
		}

		$inputs = $this->inputs();
		$outcome = (string)$this->request->getParam('outcome', '');
		$reason = (string)$this->request->getParam('reason', '');

		return $this->answer(
			operation: fn (): array => $this->advice->decide(
				caseId: $caseId,
				inputs: $inputs,
				outcome: $outcome,
				reason: $reason,
				decidedBy: $user->getUID(),
			),
			status: Http::STATUS_CREATED,
		);
	}//end decide()

	/**
	 * The posted inputs, keyed by input name.
	 *
	 * @return array<string, mixed> The inputs.
	 */
	private function inputs(): array {
		$inputs = $this->request->getParam('inputs', []);
		if (is_array($inputs) === false) {
			return [];
		}

		return $inputs;
	}//end inputs()

	/**
	 * Run an operation and map its refusals onto HTTP statuses.
	 *
	 * @param callable(): array<string, mixed> $operation The operation.
	 * @param int                              $status    The status of a success.
	 *
	 * @return JSONResponse The response.
	 */
	private function answer(callable $operation, int $status = Http::STATUS_OK): JSONResponse {
		try {
			return new JSONResponse($operation(), $status);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DomainException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq decision advice failed: ' . $e->getMessage(), ['exception' => $e]);
			return new JSONResponse(['message' => 'The decision table could not give advice. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end answer()
}//end class
