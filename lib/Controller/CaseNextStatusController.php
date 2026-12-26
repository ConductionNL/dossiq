<?php

/**
 * The status a case moves to next (DqTask "Wat deze taak tegenhoudt").
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @spec openspec/changes/archive/2026-11-25-task-holds-up-next-status/specs/task-page/spec.md#requirement-a-task-says-which-step-its-case-waits-to-move-to
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseNextStatusInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * `GET /api/cases/{caseId}/next-status`: `{name, number}`, `{}` at the last status, 404 for a case the user may not read.
 *
 * @spec openspec/changes/archive/2026-11-25-task-holds-up-next-status/specs/task-page/spec.md#requirement-a-task-says-which-step-its-case-waits-to-move-to
 */
class CaseNextStatusController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string         $appName    The app name.
	 * @param IRequest       $request    The request.
	 * @param CaseNextStatusInterface  $nextStatus  Reads the next status.
	 * @param ReadableObjectsInterface $readable    Whether the caller may read the case.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseNextStatusInterface $nextStatus,
		private readonly ReadableObjectsInterface $readable,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The case's next status.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-25-task-holds-up-next-status/specs/task-page/spec.md#requirement-a-task-says-which-step-its-case-waits-to-move-to
	 */
	#[NoAdminRequired]
	public function show(string $caseId): JSONResponse {
		if ($this->readable->hasCaller() === false) {
			return new JSONResponse(['error' => 'Sign in to read this case.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$next = $this->nextOf(caseId: $caseId);
		} catch (Throwable) {
			return new JSONResponse(['error' => 'The case could not be read. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		if ($next === null) {
			return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse((object)$next);
	}//end show()

	/**
	 * The next status of a case the caller may read, or null when there is no such case.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<string, mixed>|null The next status.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function nextOf(string $caseId): ?array {
		if ($this->readable->findsAsCaller(schema: 'case', id: $caseId) === false) {
			return null;
		}

		return $this->nextStatus->forCase(caseId: trim($caseId));
	}//end nextOf()
}//end class
