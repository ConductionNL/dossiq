<?php

/**
 * Dossiq my complaints controller
 *
 * `GET /api/complaints/mine`: the reader's open complaints for the "My
 * complaints" dashboard tile (dossiq#5292).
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
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\MyComplaintsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDateTimeZone;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The reader's open complaints.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */
class MyComplaintsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest              $request      The request.
	 * @param IUserSession          $userSession  The reader.
	 * @param MyComplaintsInterface $myComplaints The reader's open complaints.
	 * @param IDateTimeZone         $timeZone     The reader's time zone, which decides what "today" is.
	 * @param LoggerInterface       $logger       Where a failed read is noted.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly MyComplaintsInterface $myComplaints,
		private readonly IDateTimeZone $timeZone,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The reader's open complaints: the counts and the rows, read as the reader.
	 *
	 * @return JSONResponse The tile's data; 401 without a reader, 500 when the cases cannot be read.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$today = new DateTimeImmutable('today', $this->timeZone->getTimeZone());
		try {
			return new JSONResponse($this->myComplaints->forReader(userId: $user->getUID(), today: $today));
		} catch (Throwable $e) {
			$this->logger->error('Dossiq my complaints: the complaint cases could not be read', ['error' => $e->getMessage()]);

			return new JSONResponse(['message' => 'The complaints could not be read'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end index()
}//end class
