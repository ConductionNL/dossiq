<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Controller
 * @package   OCA\Dossiq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use Closure;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\DecisionAdviceServiceInterface;
use OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceRefusal;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Advice from the decision table a case type names, asked and decided on the case.
 *
 * Both actions write to the case's record, so both are guarded as a mutation
 * of the case, before anything is evaluated or stored.
 *
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
 *
 * @psalm-suppress UnusedClass
 */
class DecisionAdviceController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string $appName App name.
	 * @param IRequest $request Request.
	 * @param DecisionAdviceServiceInterface $advice Asks the table and records the choice.
	 * @param IUserSession $userSession The session.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed).
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DecisionAdviceServiceInterface $advice,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * What the advice dialog asks on a case: the case type's decision table, the
	 * inputs it declares with the values its rules use, and the outcomes a
	 * handler can choose. `available: false` when the case type names no table,
	 * which hides the case page's action.
	 *
	 * @param string $caseId The case.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md
	 */
	#[NoAdminRequired]
	public function form(string $caseId): JSONResponse {
		return $this->asSignedInUser(
			action: function (IUser $user) use ($caseId): JSONResponse {
				$caseId = trim($caseId);
				if ($caseId === '') {
					return $this->error(message: 'caseId is verplicht', status: Http::STATUS_BAD_REQUEST);
				}

				if ($this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
					return $this->notAuthorized();
				}

				return new JSONResponse($this->advice->form(caseId: $caseId));
			}
		);
	}//end form()

	/**
	 * Ask the case type's decision table for advice on a case.
	 *
	 * Body: `caseId` (string) and `inputs` (object, one value per input the table declares).
	 *
	 * @return JSONResponse The stored advice, or the refusal.
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	#[NoAdminRequired]
	public function recommend(): JSONResponse {
		return $this->asSignedInUser(
			action: function (IUser $user): JSONResponse {
				$caseId = trim((string)$this->request->getParam('caseId', ''));
				$inputs = $this->request->getParam('inputs', []);
				if ($caseId === '' || is_array($inputs) === false) {
					return $this->error(message: 'caseId en inputs zijn verplicht', status: Http::STATUS_BAD_REQUEST);
				}

				if ($this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user) === false) {
					return $this->notAuthorized();
				}

				return new JSONResponse($this->advice->recommend(caseId: $caseId, inputs: $inputs, userId: $user->getUID()));
			}
		);
	}//end recommend()

	/**
	 * Accept the advice, or choose another outcome with a reason.
	 *
	 * Body: `adviceId` (string), `outcome` (string) and, for a deviation, `reason` (string).
	 *
	 * @return JSONResponse The advice with the choice, or the refusal.
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-a-handler-asks-the-case-types-decision-table-for-advice-on-the-case-req-lhs-case-01
	 */
	#[NoAdminRequired]
	public function override(): JSONResponse {
		return $this->asSignedInUser(
			action: function (IUser $user): JSONResponse {
				$adviceId = trim((string)$this->request->getParam('adviceId', ''));
				if ($adviceId === '') {
					return $this->error(message: 'adviceId is verplicht', status: Http::STATUS_BAD_REQUEST);
				}

				$stored = $this->advice->find(adviceId: $adviceId);
				if ($this->caseAccessGuard->allowsHandle(caseId: (string)$stored['case'], user: $user) === false) {
					return $this->notAuthorized();
				}

				return new JSONResponse(
					$this->advice->decide(
						advice: $stored,
						outcome: (string)$this->request->getParam('outcome', ''),
						reason: (string)$this->request->getParam('reason', ''),
						userId: $user->getUID(),
					)
				);
			}
		);
	}//end override()

	/**
	 * Run an action for the signed-in user: 401 without one, and a refusal of the
	 * advice service answered with its own message and status.
	 *
	 * @param Closure $action Takes the IUser and returns the JSONResponse.
	 *
	 * @return JSONResponse The action's response, or the refusal.
	 */
	private function asSignedInUser(Closure $action): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->error(message: 'Authenticatie vereist', status: Http::STATUS_UNAUTHORIZED);
		}

		try {
			return $action($user);
		} catch (DecisionAdviceRefusal $e) {
			return $this->error(message: $e->getMessage(), status: $e->getStatus());
		}
	}//end asSignedInUser()

	/**
	 * The 403 answer of a case the user may not read or handle.
	 *
	 * @return JSONResponse The response.
	 */
	private function notAuthorized(): JSONResponse {
		return $this->error(message: 'Not authorized', status: Http::STATUS_FORBIDDEN);
	}//end notAuthorized()

	/**
	 * A refusal with its message.
	 *
	 * @param string $message The message.
	 * @param int $status The status.
	 *
	 * @return JSONResponse The response.
	 */
	private function error(string $message, int $status): JSONResponse {
		return new JSONResponse(['error' => $message], $status);
	}//end error()
}//end class
