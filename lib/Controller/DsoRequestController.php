<?php

/**
 * DSO Request Controller
 *
 * The DSO request a case came from, as the case page shows it: activities
 * with their rule qualification, the location and the applicant.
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
 * @spec openspec/specs/dso-omgevingsloket/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\DsoObjectRepositoryInterface;
use OCA\Dossiq\Service\Intake\IntakeRequestSummary;
use OCA\Dossiq\Service\Intake\IntakeSourceRecords;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Reads the DSO request behind a case, under the reader's own rights.
 *
 * The case is read with the caller's RBAC, so a case the caller may not read
 * answers 404 exactly like a case that does not exist; the request is read
 * the same way, so this route grants nothing the caller could not read
 * through OpenRegister itself.
 *
 * @spec openspec/specs/dso-omgevingsloket/spec.md
 */
class DsoRequestController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                       $appName     The app name.
	 * @param IRequest                     $request     The HTTP request.
	 * @param DsoObjectRepositoryInterface $repository  Reads the case.
	 * @param IntakeSourceRecords          $records     Reads the intake record.
	 * @param IUserSession                 $userSession The user session.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DsoObjectRepositoryInterface $repository,
		private readonly IntakeSourceRecords $records,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The DSO request the case came from.
	 *
	 * @param string $caseId The UUID of the case.
	 *
	 * @return JSONResponse The summary, or 404 when the case or its request cannot be read (a missing
	 *                      record, or an intake schema that is not configured).
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/dso-omgevingsloket/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $caseId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$case = $this->repository->findZaak(caseId: $caseId);
		if ($case === null) {
			return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
		}

		$reference = trim((string)($case['permitApplicationRef'] ?? ''));
		if ($reference === '') {
			return new JSONResponse(['error' => 'This case did not come in through the DSO'], Http::STATUS_NOT_FOUND);
		}

		try {
			$record = $this->records->requirePermitApplication(permitApplicationId: $reference);
		} catch (\Exception) {
			return new JSONResponse(['error' => 'DSO request not found', 'reference' => $reference], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['reference' => $reference] + (new IntakeRequestSummary())->summarize(record: $record));
	}//end show()
}//end class
