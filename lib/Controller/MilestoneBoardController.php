<?php

/**
 * Dossiq milestone board controller
 *
 * `GET /api/milestones/board`: the milestone figures over the open cases the
 * reader may read, for the Dashboard's "Milestone progress" widget (dossiq#5291).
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
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\MilestoneBoardInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The milestone figures over the reader's open cases.
 *
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */
class MilestoneBoardController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                $request     The request.
	 * @param IUserSession            $userSession The reader.
	 * @param MilestoneBoardInterface $board       The milestone figures.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly MilestoneBoardInterface $board,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The milestone figures, read as the reader: a case they may not read is not counted.
	 *
	 * @return JSONResponse The figures; 401 without a reader.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse($this->board->board());
	}//end index()
}//end class
