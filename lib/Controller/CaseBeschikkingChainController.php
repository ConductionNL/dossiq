<?php

/**
 * Dossiq Case Beschikking Chain Controller
 *
 * The beschikkingen of a case in issue order, each saying whether it is in
 * force, replaced (and by which number) or a draft, for the case page's card
 * "Beschikkingen van deze zaak" (board DqZaakBesluiten).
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

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Service\Beschikking\BeschikkingChain;
use OCA\Dossiq\Service\Beschikking\BeschikkingRepository;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a case's beschikkingen as a chain.
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */
class CaseBeschikkingChainController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string                   $appName     The app name.
	 * @param IRequest                 $request     The request.
	 * @param BeschikkingRepository    $repository  Reads the case's beschikkingen.
	 * @param IUserSession             $userSession The current user.
	 * @param CaseAccessGuardInterface $accessGuard Per-case authorization (fails closed).
	 * @param LoggerInterface          $logger      The logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly BeschikkingRepository $repository,
		private readonly IUserSession $userSession,
		private readonly CaseAccessGuardInterface $accessGuard,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The case's beschikkingen in issue order.
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse `{results}`; 401 anonymous, 403 without read access to the case, 500 when the read fails.
	 *
	 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->accessGuard->hasCaseReadAccess(caseId: $id, user: $user) === false) {
			return new JSONResponse(['error' => 'You may not read this case'], Http::STATUS_FORBIDDEN);
		}

		try {
			$rows = (new BeschikkingChain())->rowsOf(rows: $this->repository->findByCase(caseId: $id));
		} catch (Throwable $failure) {
			$this->logger->error(
				'CaseBeschikkingChainController: reading the chain failed',
				['exception' => $failure->getMessage(), 'caseId' => $id],
			);

			return new JSONResponse(['error' => 'Could not complete the request'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['results' => $rows]);
	}//end index()
}//end class
