<?php

/**
 * Dossiq Case Object Types Controller
 *
 * GET /api/case-objects/types: the object types the Link object form on a
 * case offers.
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
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\LinkableObjectTypesInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The object types a handler picks from when linking an object to a case.
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/admin-settings/spec.md
 */
class CaseObjectTypesController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request The request.
	 * @param LinkableObjectTypesInterface $types   The object type options.
	 * @param LoggerInterface              $logger  Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly LinkableObjectTypesInterface $types,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The object types, as `{value, label}` options.
	 *
	 * A failed read answers 503, so the form falls back to a text field
	 * instead of offering an empty list.
	 *
	 * @return JSONResponse `{results: array, total: int}`, or 503 with `error`.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/admin-settings/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		try {
			$rows = $this->types->list();
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not read the object types a case can link',
				['exception' => $e->getMessage()]
			);
			return new JSONResponse(
				data: ['results' => [], 'total' => 0, 'error' => 'The object types could not be read'],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return new JSONResponse(['results' => $rows, 'total' => count($rows)]);
	}//end index()
}//end class
