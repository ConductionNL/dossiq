<?php

/**
 * The exact KvK lookup of the party picker.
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
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CompanyNumberLookupInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * POST `{ term }`: the companies with that KvK number, from the register or the live registry.
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
 */
class CompanyLookupController extends Controller {

	/**
	 * How many KvK lookups one user may make per hour; each may ask the paid registry.
	 */
	public const LOOKUP_LIMIT_PER_HOUR = 120;

	/**
	 * Constructor.
	 *
	 * @param string                       $appName The app name.
	 * @param IRequest                     $request The request.
	 * @param CompanyNumberLookupInterface $lookup  The lookup.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CompanyNumberLookupInterface $lookup,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The companies with the posted KvK number, and a notice when the registry was not asked.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: self::LOOKUP_LIMIT_PER_HOUR, period: 3600)]
	public function lookup(): JSONResponse {
		try {
			$answer = $this->lookup->find(kvkNumber: (string)$this->request->getParam('term', ''));
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The lookup could not be completed. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($answer + ['total' => count($answer['results'])]);
	}//end lookup()
}//end class
