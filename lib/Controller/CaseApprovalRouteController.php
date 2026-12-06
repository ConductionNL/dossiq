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
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseApprovalRouteInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use InvalidArgumentException;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * `GET /api/cases/{caseId}/approval-route`: `{routed, yourTurn, steps}`;
 * `POST .../approval-route/actions` records the reader's sign or return. 404 for a case the user may not read, 503 when the route cannot be read.
 *
 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */
class CaseApprovalRouteController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                     $appName  The app name.
	 * @param IRequest                   $request  The request.
	 * @param CaseApprovalRouteInterface $route    Reads the route from decidiq.
	 * @param ReadableObjectsInterface   $readable Whether the caller may read the case.
	 * @param LoggerInterface            $logger   Says why decidiq could not be reached.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseApprovalRouteInterface $route,
		private readonly ReadableObjectsInterface $readable,
		private readonly LoggerInterface $logger,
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
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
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

	/**
	 * The reader signs or returns their own open step of the case's route (board DqNota header).
	 *
	 * Body: `act` (`sign` or `return`) and `comment` (the remark; required for `return`).
	 * 201 with decidiq's recorded action; 400 when the act is refused, with the reason;
	 * 404 for a case the user may not read; 503 when decidiq cannot be reached.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-signer-on-turn-acts-from-the-notes-header
	 */
	#[NoAdminRequired]
	public function record(string $caseId): JSONResponse {
		if ($this->readable->hasCaller() === false) {
			return new JSONResponse(['error' => 'Sign in to read this case.'], Http::STATUS_UNAUTHORIZED);
		}

		$act = trim((string)$this->request->getParam('act', ''));
		$comment = (string)$this->request->getParam('comment', '');
		try {
			if ($this->readable->findsAsCaller(schema: 'case', id: $caseId) === false) {
				return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
			}

			$recorded = $this->route->record(caseId: trim($caseId), act: $act, comment: $comment);
		} catch (InvalidArgumentException | RuntimeException $refused) {
			return new JSONResponse(['error' => $refused->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $failure) {
			$this->logger->warning('dossiq: a sign-off route act could not be recorded', ['app' => 'dossiq', 'case' => $caseId, 'exception' => $failure]);

			return new JSONResponse(['error' => 'The sign-off route could not be reached. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($recorded, Http::STATUS_CREATED);
	}//end record()
}//end class
