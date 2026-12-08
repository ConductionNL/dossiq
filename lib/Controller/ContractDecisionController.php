<?php

/**
 * Dossiq Contract Decision Controller.
 *
 * A contract asks decidiq for its renewal or termination (#6041).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\TranslatesRefusals;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Contract\ContractDecisionRequester;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Asks decidiq for a contract's renewal or termination.
 *
 * `#[NoAdminRequired]` with the per-object guard in the requester: the caller must be allowed to
 * update the contract (OpenRegister's RBAC on supplierContract), so a reader cannot put another
 * department's contract under "Decision needed".
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */
class ContractDecisionController extends Controller {

	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param string                    $appName     The app name.
	 * @param IRequest                  $request     The request.
	 * @param ContractDecisionRequester $requester   Raises the decision and marks the contract.
	 * @param IUserSession              $userSession Who asks.
	 * @param LoggerInterface           $logger      The logger.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ContractDecisionRequester $requester,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Ask decidiq to decide on renewing or terminating this contract.
	 *
	 * @param string $id   The contract.
	 * @param string $kind `renewal` or `termination`.
	 *
	 * @return JSONResponse The contract and the decision, or the refusal with its status.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
	 */
	#[NoAdminRequired]
	public function request(string $id, string $kind = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not-signed-in'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$answer = $this->requester->request(contractId: $id, kind: $kind, userId: $user->getUID());
		} catch (RefusedException $e) {
			return $this->refused(op: 'request', e: $e);
		}

		$this->logger->info(
			'Dossiq ContractDecisionController: a contract asked decidiq for a decision',
			['contract' => $id, 'kind' => $kind, 'decisionRef' => $answer['decisionRef']]
		);

		return new JSONResponse($answer, Http::STATUS_CREATED);
	}//end request()
}//end class
