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

	/**
	 * The department advice inbox: one page of the open advice requests addressed to the reader's teams, on cases they may read.
	 *
	 * Takes `_search`, `status`, `_order[field]=asc|desc`, `_page` and `_limit`, as a CnIndexPage `collectionUrl` sends them.
	 *
	 * @return JSONResponse `{results, total, page, pages, teams}`
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public function inbox(): JSONResponse {
		$authError = $this->accessGuard->requireUser();
		if ($authError !== null) {
			return $authError;
		}

		$user = $this->userSession?->getUser();
		if ($user === null || $this->board === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse($this->board->inbox(user: $user, mayRead: $this->accessGuard->readableFilter(), query: $this->inboxQuery()));
	}//end inbox()

	/**
	 * The inbox query from the request: search, status, order, page and limit.
	 *
	 * @return array<string, string|int> The query.
	 */
	private function inboxQuery(): array {
		[$field, $dir] = $this->orderOf();
		return [
			'search'         => (string)$this->request->getParam('_search', ''),
			'status'         => (string)$this->request->getParam('status', ''),
			'orderField'     => $field,
			'orderDirection' => $dir,
			'page'           => (int)$this->request->getParam('_page', 1),
			'limit'          => (int)$this->request->getParam('_limit', 20),
		];
	}//end inboxQuery()

	/**
	 * The field and direction of `_order[field]=asc|desc`; no field and ascending when absent.
	 *
	 * @return array{0: string, 1: string} The field and the direction.
	 */
	private function orderOf(): array {
		$order = $this->request->getParam('_order');
		if (is_array($order) === false || $order === []) {
			return ['', 'asc'];
		}

		$field = (string)array_key_first($order);
		return [$field, (string)$order[$field]];
	}//end orderOf()
}//end class
