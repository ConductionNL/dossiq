<?php

/**
 * Dossiq Case Decision Letter Chain Controller
 *
 * Answers the case page's card "Beschikkingen van deze zaak" (board
 * DqCaseDecisions): every beschikking of the case in issue order.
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
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionLetterChainReader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * GET /api/cases/{id}/decision-letters.
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */
class CaseDecisionLetterChainController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string                 $appName The app name.
	 * @param IRequest               $request The request.
	 * @param DecisionLetterChainReader $chain   Reads the case's beschikkingen for the signed-in user.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DecisionLetterChainReader $chain,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The case's beschikkingen in issue order.
	 *
	 * A read that fails is not answered here: the framework logs it and
	 * answers 500, so the card says it could not load rather than showing a
	 * case without beschikkingen.
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse `{results}`; the refusal's sentence with 401 or 403.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		try {
			$results = $this->chain->forCase(caseId: $id);
		} catch (RefusedException $refusal) {
			return new JSONResponse(['error' => $refusal->getSentence()], $refusal->getStatus());
		}

		return new JSONResponse(['results' => $results]);
	}//end index()
}//end class
