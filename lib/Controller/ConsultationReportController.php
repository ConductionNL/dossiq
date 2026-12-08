<?php

/**
 * Dossiq consultation report controller.
 *
 *  - GET /api/consultations/due-soon
 *  - GET /api/consultations/bottlenecks
 *
 * The two Adviseringsbeheer reports. The due-soon list holds only requests on
 * cases the caller may read; the bottleneck report is for coordinators.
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
 * @spec openspec/specs/consultation-management/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\AdviceRequestBoardInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationReportsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The due-soon list and the bottleneck report.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */
class ConsultationReportController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                  $appName     The app name.
	 * @param IRequest                $request     The request.
	 * @param ConsultationReportsInterface     $reports     The two reports.
	 * @param ConsultationAccessGuardInterface $accessGuard Who may read which request.
	 * @param IUserSession|null                $userSession The reader, for the advice request board.
	 * @param AdviceRequestBoardInterface|null $board       The Dashboard's advice request figures.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ConsultationReportsInterface $reports,
		private readonly ConsultationAccessGuardInterface $accessGuard,
		private readonly ?IUserSession $userSession = null,
		private readonly ?AdviceRequestBoardInterface $board = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The waiting consultations due within the warning offset.
	 *
	 * @return JSONResponse `{results, warningOffsetDays}`
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advice-requests-due-within-the-warning-offset-are-listed
	 */
	public function dueSoon(): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		return new JSONResponse($this->reports->getDueSoonConsultations(mayRead: $this->accessGuard->readableFilter()));
	}//end dueSoon()

	/**
	 * Per advisory body, the late share over 30 days against the bottleneck threshold.
	 *
	 * @return JSONResponse `{threshold, windowDays, bodies}`
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	public function bottlenecks(): JSONResponse {
		$authError = $this->accessGuard->requireCoordinator();
		if ($authError !== null) {
			return $authError;
		}

		return new JSONResponse($this->reports->getBottlenecks());
	}//end bottlenecks()

	/**
	 * The Dashboard's open advice requests: those of the reader's teams on cases they may read, and per advisory body the figures for a coordinator.
	 *
	 * @return JSONResponse `{teams, open, overdue, nearest, coordinator, bodies}`
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	public function board(): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$user = $this->userSession?->getUser();
		if ($user === null || $this->board === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(
			$this->board->board(
				user: $user,
				mayRead: $this->accessGuard->readableFilter(),
				coordinator: ($this->accessGuard->requireCoordinator() === null)
			)
		);
	}//end board()
}//end class
