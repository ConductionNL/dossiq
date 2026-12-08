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
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The milestone figures over the reader's open cases.
 *
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */
class MilestoneBoardController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                $request The request.
	 * @param MilestoneBoardInterface $board   The milestone figures.
	 */
	public function __construct(
		IRequest $request,
		private readonly MilestoneBoardInterface $board,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The milestone figures, read as the reader: a case they may not read is not counted.
	 *
	 * Not a public page: Nextcloud answers a caller without a session before
	 * this runs.
	 *
	 * @return JSONResponse The figures.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		return new JSONResponse($this->board->board());
	}//end index()
}//end class
