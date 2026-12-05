<?php

/**
 * The sign-off route a case travels (board DqNota Parafen).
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
 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseApprovalRouteInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * `GET /api/cases/{caseId}/approval-route`: `{routed, steps}`, 404 for a case the user may not read, 503 when the route cannot be read.
 *
 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */
class CaseApprovalRouteController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                     $appName  The app name.
	 * @param IRequest                   $request  The request.
	 * @param CaseApprovalRouteInterface $route    Reads the route from decidiq.
	 * @param ReadableObjectsInterface   $readable Whether the caller may read the case.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseApprovalRouteInterface $route,
		private readonly ReadableObjectsInterface $readable,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The case's sign-off route.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	#[NoAdminRequired]
	public function show(string $caseId): JSONResponse {
		if ($this->readable->hasCaller() === false) {
			return new JSONResponse(['error' => 'Sign in to read this case.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			if ($this->readable->findsAsCaller(schema: 'case', id: $caseId) === false) {
				return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
			}

			$route = $this->route->forCase(caseId: trim($caseId));
		} catch (Throwable) {
			return new JSONResponse(['error' => 'The sign-off route could not be read. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($route);
	}//end show()
}//end class
